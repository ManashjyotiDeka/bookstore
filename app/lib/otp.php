<?php
defined('APP_ROOT') || exit;

const OTP_TTL_SEC = 600;      // code valid for 10 minutes
const OTP_RESEND_SEC = 60;    // min gap between two codes for one number
const OTP_MAX_TRIES = 5;      // wrong guesses before a code is burned

function otp_hash(string $phone, string $code): string
{
    return hash_hmac('sha256', $phone . '|' . $code, (string) config('app.secret'));
}

/**
 * Generate + send a one-time code.
 * @return array{ok:bool,error?:string}
 */
function otp_send(string $phone): array
{
    $ip = client_ip();
    $last = q_one('SELECT created_at FROM customer_otps WHERE phone = ? ORDER BY id DESC LIMIT 1', [$phone]);
    if ($last && time() - strtotime($last['created_at']) < OTP_RESEND_SEC) {
        $wait = OTP_RESEND_SEC - (time() - strtotime($last['created_at']));
        return ['ok' => false, 'error' => "Please wait $wait seconds before requesting another code."];
    }
    if (!rate_hit("otp-phone:$phone", 5, 3600) || !rate_hit("otp-ip:$ip", 15, 3600)) {
        log_access('guest', null, $phone, 'otp_limited', false, 'Too many OTP requests');
        return ['ok' => false, 'error' => 'Too many codes requested. Please try again in an hour.'];
    }

    $code = (string) random_int(100000, 999999);
    if (!sms_send_otp($phone, $code)) {
        log_access('guest', null, $phone, 'otp_send_failed', false);
        return ['ok' => false, 'error' => 'We could not send the SMS right now. Please check the number and try again.'];
    }
    q('UPDATE customer_otps SET is_used = 1 WHERE phone = ? AND is_used = 0', [$phone]);
    q('INSERT INTO customer_otps (phone, otp_hash, expires_at, ip) VALUES (?, ?, NOW() + INTERVAL ? SECOND, ?)',
      [$phone, otp_hash($phone, $code), OTP_TTL_SEC, $ip]);
    log_access('guest', null, $phone, 'otp_sent', true);
    return ['ok' => true];
}

/** Check a code. Burns the code after OTP_MAX_TRIES wrong guesses. */
function otp_verify(string $phone, string $code): bool
{
    $code = preg_replace('/\D/', '', $code) ?? '';
    $row = q_one('SELECT id, otp_hash, attempts FROM customer_otps
                   WHERE phone = ? AND is_used = 0 AND otp_hash IS NOT NULL AND expires_at >= NOW()
                   ORDER BY id DESC LIMIT 1', [$phone]);
    if (!$row || strlen($code) !== 6) {
        log_access('guest', null, $phone, 'otp_failed', false, $row ? 'Malformed code' : 'No active code');
        return false;
    }
    if (!hash_equals($row['otp_hash'], otp_hash($phone, $code))) {
        $tries = (int) $row['attempts'] + 1;
        q('UPDATE customer_otps SET attempts = ?, is_used = IF(? >= ?, 1, is_used) WHERE id = ?',
          [$tries, $tries, OTP_MAX_TRIES, (int) $row['id']]);
        log_access('guest', null, $phone, 'otp_failed', false, "Wrong code (attempt $tries)");
        return false;
    }
    q('UPDATE customer_otps SET is_used = 1 WHERE id = ?', [(int) $row['id']]);
    log_access('guest', null, $phone, 'otp_verified', true);
    return true;
}

function sms_send_otp(string $phone, string $code): bool
{
    $driver = (string) config('sms.driver', 'basundhara');

    if ($driver === 'log') {
        // Testing only — never use on a live site.
        @file_put_contents(storage_path('logs/otp.log'), date('c') . " $phone $code\n", FILE_APPEND | LOCK_EX);
        return true;
    }

    if (!function_exists('curl_init')) {
        error_log('SMS: cURL extension missing');
        return false;
    }
    $verify = (bool) config('sms.verify_ssl', true);
    $ch = curl_init((string) config('sms.endpoint'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode([
            'key'       => (string) config('sms.template', 'mobileno_verify'),
            'variables' => $code,
            'mobilenos' => $phone,
        ]),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $err !== '' || $status >= 400) {
        error_log("SMS gateway error: HTTP $status $err");
        return false;
    }
    return true;
}

/**
 * Sign a customer in after a verified OTP: find or create the customer,
 * link earlier guest orders, start the session.
 */
function customer_sign_in(string $phone, array $profile = []): ?array
{
    $c = q_one('SELECT * FROM customers WHERE phone = ?', [$phone]);
    if (!$c) {
        q('INSERT INTO customers (phone, name, email, default_address) VALUES (?,?,?,?)', [
            $phone, ($profile['name'] ?? '') ?: null, ($profile['email'] ?? '') ?: null, ($profile['address'] ?? '') ?: null,
        ]);
        $c = q_one('SELECT * FROM customers WHERE phone = ?', [$phone]);
        $GLOBALS['__new_customer'] = true;
    }
    if ((int) $c['is_blocked']) {
        log_access('customer', (int) $c['id'], $phone, 'blocked_login', false);
        return null;
    }
    q('UPDATE orders SET customer_id = ? WHERE delivery_phone = ? AND customer_id IS NULL', [(int) $c['id'], $phone]);
    q('UPDATE customers SET last_login_at = NOW() WHERE id = ?', [(int) $c['id']]);
    auth_login('customer', ['id' => (int) $c['id'], 'phone' => $phone, 'name' => (string) ($c['name'] ?? '')]);
    log_access('customer', (int) $c['id'], $phone, 'login_success', true, 'OTP');
    if (!empty($GLOBALS['__new_customer'])) {
        log_activity('customer.register', 'New customer registered (' . mask_phone($phone) . ')', 'customer', (int) $c['id']);
    }
    return $c;
}
