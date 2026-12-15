<?php
defined('APP_ROOT') || exit;

/* ======================================================================
 *  Config, paths, URLs
 * ==================================================================== */

function config(string $key, $default = null)
{
    $value = $GLOBALS['__CONFIG'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function storage_path(string $rel = ''): string
{
    return APP_ROOT . '/app/storage/' . ltrim($rel, '/');
}

/** URL path prefix of the install, e.g. '' or '/bookstore'. */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $cfg = trim((string) config('app.base_path', ''));
    if ($cfg !== '') {
        return $base = '/' . trim($cfg, '/');
    }
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
    $docRoot = str_replace('\\', '/', $docRoot);
    $appRoot = str_replace('\\', '/', $appRoot);
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $rel = trim(substr($appRoot, strlen($docRoot)), '/');
        return $base = $rel === '' ? '' : '/' . $rel;
    }
    return $base = '';
}

/** Build an internal URL: url('admin/products.php', ['page' => 2]) */
function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    $query = array_filter($query, fn($v) => $v !== null && $v !== '');
    return $query ? $u . '?' . http_build_query($query) : $u;
}

/** Versioned asset URL so browsers pick up CSS/JS changes. */
function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

/** Current URL with some query params replaced (null removes). */
function current_url_with(array $overrides): string
{
    $q = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($q[$k]);
        } else {
            $q[$k] = $v;
        }
    }
    $path = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
    return $path . ($q ? '?' . http_build_query($q) : '');
}

function redirect(string $to, int $code = 303): void
{
    // Only internal redirects are allowed through this helper.
    if (!preg_match('~^/(?!/)~', $to)) {
        $to = url($to);
    }
    header('Location: ' . $to, true, $code);
    exit;
}

/**
 * Sanitise a user-supplied "return to" target. Only same-site absolute
 * paths are allowed, so it can't be abused as an open redirect.
 */
function safe_next(?string $next, string $fallback): string
{
    $next = (string) $next;
    if ($next !== '' && preg_match('~^/(?![/\\\\])[^\s]*$~', $next) && strpos($next, base_path() . '/') === 0) {
        return $next;
    }
    return url($fallback);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function is_json_request(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function abort(int $code, string $message = ''): void
{
    http_response_code($code);
    if (is_json_request()) {
        json_out(['ok' => false, 'error' => $message ?: 'Request failed'], $code);
    }
    $titles = [400 => 'Bad request', 403 => 'Access denied', 404 => 'Not found', 405 => 'Method not allowed',
               413 => 'Upload too large', 419 => 'Page expired', 429 => 'Too many requests'];
    $title = $titles[$code] ?? 'Error';
    $msg = $message ?: $title;
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . e($title) . '</title><link rel="stylesheet" href="' . e(asset('css/app.css')) . '"></head>'
       . '<body class="error-page"><main class="error-card"><p class="error-code">' . $code . '</p><h1>' . e($title) . '</h1><p>'
       . e($msg) . '</p><a class="btn btn-primary" href="' . e(url('public/index.php')) . '">Go to home page</a></main></body></html>';
    exit;
}

/* ======================================================================
 *  Output helpers
 * ==================================================================== */

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Indian-style currency: ₹1,25,000.00 */
function money($amount): string
{
    $amount = round((float) $amount, 2);
    $neg = $amount < 0;
    $amount = abs($amount);
    $int = (string) floor($amount);
    $dec = str_pad((string) round(($amount - floor($amount)) * 100), 2, '0', STR_PAD_LEFT);
    if ($dec === '100') { $int = (string) ((int) $int + 1); $dec = '00'; }
    if (strlen($int) > 3) {
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int = $rest . ',' . $last3;
    }
    return ($neg ? '-' : '') . '₹' . $int . ($dec === '00' ? '' : '.' . $dec);
}

function excerpt(?string $text, int $len = 140): string
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
    if (mb_strlen($text) <= $len) {
        return $text;
    }
    $cut = mb_substr($text, 0, $len);
    $sp = mb_strrpos($cut, ' ');
    if ($sp !== false && $sp > $len * 0.6) {
        $cut = mb_substr($cut, 0, $sp);
    }
    return rtrim($cut, " ,.;:-") . '…';
}

function fmt_date(?string $dt, string $format = 'd M Y'): string
{
    if (!$dt) return '—';
    $ts = strtotime($dt);
    return $ts ? date($format, $ts) : '—';
}

function fmt_datetime(?string $dt): string
{
    return fmt_date($dt, 'd M Y, h:i A');
}

function time_ago(?string $dt): string
{
    if (!$dt) return '—';
    $diff = time() - (int) strtotime($dt);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' h ago';
    if ($diff < 86400 * 7) return floor($diff / 86400) . ' d ago';
    return fmt_date($dt);
}

function order_no(int $id): string
{
    return '#' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
}

/** Short device description from a user agent string. */
function ua_summary(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') return '—';
    $os = 'Other';
    foreach (['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows',
              'Mac OS X' => 'macOS', 'Linux' => 'Linux', 'CrOS' => 'ChromeOS'] as $needle => $name) {
        if (stripos($ua, $needle) !== false) { $os = $name; break; }
    }
    $br = 'Browser';
    foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Chrome/' => 'Chrome',
              'Firefox/' => 'Firefox', 'Safari/' => 'Safari', 'curl' => 'curl', 'bot' => 'Bot'] as $needle => $name) {
        if (stripos($ua, $needle) !== false) { $br = $name; break; }
    }
    return $br . ' · ' . $os;
}

/* ======================================================================
 *  Flash messages & old input
 * ==================================================================== */

function flash(string $type, string $message): void
{
    $_SESSION['__flash'][] = ['type' => $type, 'msg' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['__flash'] ?? [];
    unset($_SESSION['__flash']);
    return $f;
}

/* ======================================================================
 *  Input helpers — always read through these
 * ==================================================================== */

function in_str(array $src, string $key, int $max = 255): string
{
    $v = $src[$key] ?? '';
    if (!is_string($v)) return '';
    $v = trim(str_replace("\0", '', $v));
    // drop control chars except newline/tab
    $v = preg_replace('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr($v, 0, $max);
}

function in_int(array $src, string $key, int $default = 0, ?int $min = null, ?int $max = null): int
{
    $v = $src[$key] ?? null;
    if (is_string($v) && preg_match('/^-?\d{1,10}$/', trim($v))) {
        $v = (int) trim($v);
    } elseif (!is_int($v)) {
        return $default;
    }
    if ($min !== null && $v < $min) return $min;
    if ($max !== null && $v > $max) return $max;
    return $v;
}

function in_money(array $src, string $key): ?float
{
    $v = $src[$key] ?? '';
    if (!is_string($v)) return null;
    $v = str_replace([',', '₹', ' '], '', trim($v));
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $v)) return null;
    return (float) $v;
}

function in_enum(array $src, string $key, array $allowed, string $default): string
{
    $v = $src[$key] ?? '';
    return (is_string($v) && in_array($v, $allowed, true)) ? $v : $default;
}

function in_date(array $src, string $key): string
{
    $v = $src[$key] ?? '';
    return (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v)) ? $v : '';
}

/** Normalise an Indian mobile number to 10 digits, or '' if invalid. */
function normalize_phone(string $raw): string
{
    $d = preg_replace('/\D/', '', $raw) ?? '';
    if (strlen($d) === 12 && strpos($d, '91') === 0) $d = substr($d, 2);
    if (strlen($d) === 11 && $d[0] === '0') $d = substr($d, 1);
    return preg_match('/^[6-9]\d{9}$/', $d) ? $d : '';
}

function mask_phone(string $p): string
{
    return strlen($p) >= 10 ? substr($p, 0, 2) . '******' . substr($p, -2) : $p;
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

/* ======================================================================
 *  Pagination
 * ==================================================================== */

/**
 * @return array{page:int,per:int,total:int,pages:int,offset:int}
 */
function paginate(int $total, int $perPage = 20, string $param = 'page'): array
{
    $pages = max(1, (int) ceil($total / max(1, $perPage)));
    $page = in_int($_GET, $param, 1, 1, $pages);
    return ['page' => $page, 'per' => $perPage, 'total' => $total, 'pages' => $pages,
            'offset' => ($page - 1) * $perPage, 'param' => $param];
}

function pagination_links(array $p): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $page = $p['page'];
    $pages = $p['pages'];
    $param = $p['param'] ?? 'page';
    $link = fn(int $n) => e(current_url_with([$param => $n === 1 ? null : $n]));

    $nums = array_unique(array_filter([1, 2, $page - 1, $page, $page + 1, $pages - 1, $pages],
        fn($n) => $n >= 1 && $n <= $pages));
    sort($nums);

    $from = $p['offset'] + 1;
    $to = min($p['total'], $p['offset'] + $p['per']);

    $h = '<nav class="pager" aria-label="Pagination">';
    $h .= '<p class="pager-info">Showing <b>' . $from . '–' . $to . '</b> of <b>' . number_format($p['total']) . '</b></p><div class="pager-links">';
    $h .= $page > 1
        ? '<a class="pager-btn" href="' . $link($page - 1) . '" rel="prev" aria-label="Previous page">‹ <span class="hide-sm">Prev</span></a>'
        : '<span class="pager-btn is-disabled">‹ <span class="hide-sm">Prev</span></span>';
    $prev = 0;
    foreach ($nums as $n) {
        if ($n - $prev > 1) {
            $h .= '<span class="pager-gap">…</span>';
        }
        $h .= $n === $page
            ? '<span class="pager-num is-current" aria-current="page">' . $n . '</span>'
            : '<a class="pager-num" href="' . $link($n) . '">' . $n . '</a>';
        $prev = $n;
    }
    $h .= $page < $pages
        ? '<a class="pager-btn" href="' . $link($page + 1) . '" rel="next" aria-label="Next page"><span class="hide-sm">Next</span> ›</a>'
        : '<span class="pager-btn is-disabled"><span class="hide-sm">Next</span> ›</span>';
    return $h . '</div></nav>';
}

/** Order status → [label, css-modifier] */
function order_statuses(): array
{
    return [
        'pending'    => ['Pending', 'amber'],
        'processing' => ['Processing', 'blue'],
        'shipped'    => ['Shipped', 'violet'],
        'completed'  => ['Completed', 'green'],
        'cancelled'  => ['Cancelled', 'red'],
    ];
}

function status_badge(string $status): string
{
    $s = order_statuses()[$status] ?? [ucfirst($status), 'grey'];
    return '<span class="badge badge-' . $s[1] . '">' . e($s[0]) . '</span>';
}

/** php.ini size value ("8M") in bytes. */
function ini_bytes(string $key): int
{
    $v = trim((string) ini_get($key));
    $n = (int) $v;
    switch (strtoupper(substr($v, -1))) {
        case 'G': return $n * 1073741824;
        case 'M': return $n * 1048576;
        case 'K': return $n * 1024;
        default:  return $n;
    }
}
