<?php
defined('APP_ROOT') || exit;

/* ======================================================================
 *  HTTP security headers
 * ==================================================================== */

function send_security_headers(string $area): void
{
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    // No inline <script> or style="" anywhere in the app, so CSP can be strict.
    // Product images may come from any https/http URL the admin pastes.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; "
         . "img-src 'self' data: blob: https: http:; font-src 'self'; connect-src 'self'; "
         . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    if ($area !== 'public') {
        // Admin pages must never be cached by shared proxies / back button after logout.
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
    }
}

/* ======================================================================
 *  Sessions
 * ==================================================================== */

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    if (PHP_VERSION_ID < 80400) { // deprecated (and already strong) from PHP 8.4
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
    }
    ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 7));

    session_name('BBSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (base_path() ?: '') . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Bind the session to the browser family to make stolen cookies less useful.
    $fp = hash('sha256', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200));
    if (!isset($_SESSION['__fp'])) {
        $_SESSION['__fp'] = $fp;
        $_SESSION['__created'] = time();
    } elseif (!hash_equals($_SESSION['__fp'], $fp)) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['__fp'] = $fp;
        $_SESSION['__created'] = time();
    }
    // Rotate the id every 30 minutes to limit fixation windows.
    if (time() - ($_SESSION['__rotated'] ?? 0) > 1800) {
        session_regenerate_id(true);
        $_SESSION['__rotated'] = time();
    }
}

/* ======================================================================
 *  CSRF
 * ==================================================================== */

function csrf_token(): string
{
    if (empty($_SESSION['__csrf'])) {
        $_SESSION['__csrf'] = random_token(32);
    }
    return $_SESSION['__csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Runs automatically for every POST (see boot()). */
function guard_post_request(): void
{
    // A POST larger than post_max_size arrives with empty $_POST/$_FILES.
    $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len > 0 && empty($_POST) && empty($_FILES)) {
        abort(413, 'The upload is larger than the server allows (' . ini_get('post_max_size')
            . '). Try fewer or smaller images.');
    }

    // Same-origin check (defence in depth alongside the token).
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && $origin !== 'null') {
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $originHost = $host . ($port ? ':' . $port : '');
        if (strcasecmp($originHost, (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
            log_access(current_actor_type(), current_actor_id(), null, 'csrf_blocked', false, 'Cross-origin POST from ' . $origin);
            abort(403, 'Cross-site request blocked.');
        }
    }

    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || empty($_SESSION['__csrf']) || !hash_equals($_SESSION['__csrf'], $sent)) {
        log_access(current_actor_type(), current_actor_id(), null, 'csrf_failed', false, 'Invalid or missing CSRF token');
        abort(419, 'Your session expired or the form was open too long. Please go back, refresh the page and try again.');
    }
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
        header('Allow: ' . $method);
        abort(405);
    }
}

/* ======================================================================
 *  Client info
 * ==================================================================== */

function client_ip(): string
{
    $hdr = (string) config('security.client_ip_header', '');
    if ($hdr !== '' && !empty($_SERVER[$hdr])) {
        $ip = trim(explode(',', (string) $_SERVER[$hdr])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function user_agent(): string
{
    return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

/* ======================================================================
 *  Rate limiting (fixed window, stored in DB so it works on shared hosts)
 * ==================================================================== */

/**
 * Count one hit for $key. Returns true while the caller is within $max hits
 * per $windowSec, false once the limit is exceeded.
 */
function rate_hit(string $key, int $max, int $windowSec): bool
{
    $k = hash('sha256', $key);
    $now = time();
    q("INSERT INTO rate_limits (rl_key, hits, reset_at) VALUES (?, 1, ?)
       ON DUPLICATE KEY UPDATE
         hits = IF(reset_at <= ?, 1, hits + 1),
         reset_at = IF(reset_at <= ?, ?, reset_at)",
      [$k, $now + $windowSec, $now, $now, $now + $windowSec]);
    $hits = (int) q_val('SELECT hits FROM rate_limits WHERE rl_key = ?', [$k]);
    return $hits <= $max;
}

/** True if $key is currently over $max (without counting a hit). */
function rate_blocked(string $key, int $max): bool
{
    $row = q_one('SELECT hits, reset_at FROM rate_limits WHERE rl_key = ?', [hash('sha256', $key)]);
    return $row && (int) $row['reset_at'] > time() && (int) $row['hits'] >= $max;
}

function rate_retry_after(string $key): int
{
    $r = (int) q_val('SELECT reset_at FROM rate_limits WHERE rl_key = ?', [hash('sha256', $key)]);
    return max(0, $r - time());
}

function rate_clear(string $key): void
{
    q('DELETE FROM rate_limits WHERE rl_key = ?', [hash('sha256', $key)]);
}

/* ======================================================================
 *  Passwords
 * ==================================================================== */

/** Returns an error message, or '' if the password is acceptable. */
function password_problem(string $pw, string $username = ''): string
{
    if (mb_strlen($pw) < 8) return 'Password must be at least 8 characters.';
    if (mb_strlen($pw) > 128) return 'Password is too long.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Use both letters and numbers.';
    if ($username !== '' && stripos($pw, $username) !== false) return 'Password must not contain the username.';
    $common = ['password1', '12345678', 'qwerty123', 'admin123', 'abc12345', 'welcome1', 'password123'];
    if (in_array(strtolower($pw), $common, true)) return 'That password is too common.';
    return '';
}

function generate_password(int $len = 12): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $pw = '';
        for ($i = 0; $i < $len; $i++) {
            $pw .= $chars[random_int(0, strlen($chars) - 1)];
        }
    } while (!preg_match('/\d/', $pw) || !preg_match('/[A-Za-z]/', $pw));
    return $pw;
}
