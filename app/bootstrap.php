<?php
/**
 * Every web page starts with:
 *     require __DIR__ . '/../app/bootstrap.php';
 *     boot('admin');          // or 'store_admin' / 'public'
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_START', microtime(true));

$__cfgFile = APP_ROOT . '/app/config.php';
if (!is_file($__cfgFile)) {
    http_response_code(500);
    exit('Setup needed: copy app/config.sample.php to app/config.php and edit it.');
}
$GLOBALS['__CONFIG'] = require $__cfgFile;
unset($__cfgFile);

require APP_ROOT . '/app/lib/helpers.php';
require APP_ROOT . '/app/lib/db.php';
require APP_ROOT . '/app/lib/security.php';
require APP_ROOT . '/app/lib/auth.php';
require APP_ROOT . '/app/lib/logger.php';
require APP_ROOT . '/app/lib/images.php';
require APP_ROOT . '/app/lib/otp.php';
require APP_ROOT . '/app/lib/catalog.php';
require APP_ROOT . '/app/views/icons.php';
require APP_ROOT . '/app/views/log_tables.php';
require APP_ROOT . '/app/views/book_card.php';

date_default_timezone_set((string) config('app.timezone', 'Asia/Kolkata'));
mb_internal_encoding('UTF-8');

/* ---------- error handling: never leak internals in production ---------- */
$__isDev = config('app.env') === 'development';
error_reporting(E_ALL);
ini_set('display_errors', $__isDev ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', storage_path('logs/php-error.log'));
unset($__isDev);

set_exception_handler(function (Throwable $e): void {
    error_log('[' . date('c') . '] ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (config('app.env') === 'development') {
        echo '<pre>' . e((string) $e) . '</pre>';
    } elseif (is_json_request()) {
        echo json_encode(['ok' => false, 'error' => 'Server error. Please try again.']);
    } else {
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>Error</title><body style="font-family:system-ui;padding:2rem;max-width:32rem;margin:auto">'
           . '<h1>Something went wrong</h1><p>Please go back and try again. If it keeps happening, contact the site owner.</p>';
    }
});

/**
 * Prepare the request: headers, HTTPS, session, CSRF and page tracking.
 *
 * @param string $area  'admin' | 'store_admin' | 'public'
 * @param array  $opts  ['track' => bool, 'session' => bool]
 */
function boot(string $area, array $opts = []): void
{
    $GLOBALS['__AREA'] = $area;

    if (config('app.force_https') && !is_https() && PHP_SAPI !== 'cli') {
        header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }

    send_security_headers($area);
    if ($opts['session'] ?? true) {
        start_secure_session();
    }

    // Every state-changing request must carry a valid CSRF token.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        guard_post_request();
    }

    if (($opts['track'] ?? true) && config('logs.track_page_views', true)) {
        register_shutdown_function('log_page_view');
    }
    if (random_int(1, 200) === 1) {
        register_shutdown_function('purge_old_logs');
    }
}
