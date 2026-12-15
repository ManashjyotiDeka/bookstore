<?php
defined('APP_ROOT') || exit;

/**
 * Business / data-change events: "product.create", "order.status", …
 * Actor is taken from the current area's signed-in user.
 */
function log_activity(string $action, string $description, ?string $entityType = null, ?int $entityId = null,
                      array $meta = [], ?int $storeId = null): void
{
    try {
        q('INSERT INTO activity_logs (actor_type, actor_id, actor_name, store_id, action, entity_type, entity_id,
                                      description, meta, ip, user_agent)
           VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
            current_actor_type(), current_actor_id(), current_actor_name() ? mb_substr(current_actor_name(), 0, 150) : null,
            $storeId ?? current_store_id(), $action, $entityType, $entityId, mb_substr($description, 0, 500),
            $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, client_ip(), user_agent(),
        ]);
    } catch (Throwable $e) {
        error_log('activity log failed: ' . $e->getMessage());
    }
}

/** Authentication & access events: logins, failures, lockouts, CSRF, OTP … */
function log_access(string $actorType, ?int $actorId, ?string $identifier, string $event, bool $success, string $details = ''): void
{
    if (!in_array($actorType, ['admin', 'store_admin', 'customer', 'guest'], true)) {
        $actorType = 'guest';
    }
    try {
        q('INSERT INTO access_logs (actor_type, actor_id, identifier, event, success, details, ip, user_agent)
           VALUES (?,?,?,?,?,?,?,?)', [
            $actorType, $actorId, $identifier !== null ? mb_substr($identifier, 0, 150) : null, $event,
            $success ? 1 : 0, $details !== '' ? mb_substr($details, 0, 500) : null, client_ip(), user_agent(),
        ]);
    } catch (Throwable $e) {
        error_log('access log failed: ' . $e->getMessage());
    }
}

/** Shutdown hook: one row per page request. */
function log_page_view(): void
{
    try {
        $area = $GLOBALS['__AREA'] ?? 'public';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $query = (string) parse_url($uri, PHP_URL_QUERY);

        // Strip anything secret from the stored query string.
        if ($query !== '') {
            parse_str($query, $qs);
            foreach ($qs as $k => $v) {
                if (preg_match('/pass|otp|token|key|secret|csrf|^t$/i', (string) $k)) {
                    $qs[$k] = '***';
                }
            }
            $query = http_build_query($qs);
        }

        $actorType = current_actor_type();
        $visitor = substr(hash_hmac('sha256', session_id() ?: client_ip(), (string) config('app.secret')), 0, 16);

        q('INSERT INTO page_views (area, actor_type, actor_id, store_id, visitor, method, path, query, referrer,
                                   status, duration_ms, ip, user_agent)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $area, $actorType, current_actor_id(), current_store_id(), $visitor,
            substr($_SERVER['REQUEST_METHOD'] ?? 'GET', 0, 8),
            mb_substr($path, 0, 255), $query !== '' ? mb_substr($query, 0, 500) : null,
            !empty($_SERVER['HTTP_REFERER']) ? mb_substr((string) $_SERVER['HTTP_REFERER'], 0, 500) : null,
            (int) (http_response_code() ?: 200), (int) round((microtime(true) - APP_START) * 1000),
            client_ip(), user_agent(),
        ]);
    } catch (Throwable $e) {
        error_log('page view log failed: ' . $e->getMessage());
    }
}

/** Occasional housekeeping (runs on ~0.5% of requests). */
function purge_old_logs(): void
{
    try {
        $days = max(7, (int) config('logs.retention_days', 180));
        $actDays = max(30, (int) config('logs.activity_days', 730));
        q('DELETE FROM page_views WHERE created_at < (NOW() - INTERVAL ? DAY) LIMIT 5000', [$days]);
        q('DELETE FROM access_logs WHERE created_at < (NOW() - INTERVAL ? DAY) LIMIT 5000', [$days]);
        q('DELETE FROM activity_logs WHERE created_at < (NOW() - INTERVAL ? DAY) LIMIT 5000', [$actDays]);
        q('DELETE FROM rate_limits WHERE reset_at < ? LIMIT 5000', [time() - 3600]);
        q('DELETE FROM customer_otps WHERE created_at < (NOW() - INTERVAL 30 DAY) LIMIT 5000');
    } catch (Throwable $e) {
        error_log('purge failed: ' . $e->getMessage());
    }
}

/** Human labels for log event codes. */
function access_event_label(string $event): string
{
    return [
        'login_success' => 'Signed in', 'login_failed' => 'Failed sign-in', 'login_locked' => 'Locked out',
        'logout' => 'Signed out', 'session_expired' => 'Session expired', 'csrf_failed' => 'Invalid form token',
        'csrf_blocked' => 'Cross-site request blocked', 'otp_sent' => 'OTP sent', 'otp_send_failed' => 'OTP send failed',
        'otp_limited' => 'OTP rate-limited', 'otp_verified' => 'OTP verified', 'otp_failed' => 'Wrong OTP',
        'password_changed' => 'Password changed', 'password_change_failed' => 'Password change failed',
        'forbidden' => 'Access denied', 'blocked_login' => 'Blocked customer tried to sign in',
    ][$event] ?? ucwords(str_replace('_', ' ', $event));
}

function actor_label(string $type): string
{
    return ['admin' => 'Super admin', 'store_admin' => 'Store admin', 'customer' => 'Customer',
            'guest' => 'Visitor', 'system' => 'System'][$type] ?? $type;
}
