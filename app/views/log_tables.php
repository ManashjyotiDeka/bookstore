<?php
/** Renderers for the three log types, reused on several pages. */
defined('APP_ROOT') || exit;

function actor_link(string $type, ?int $id, ?string $name, bool $links = true): string
{
    $label = $name !== null && $name !== '' ? $name : actor_label($type) . ($id ? ' #' . $id : '');
    if ($links && $id && ($GLOBALS['__AREA'] ?? '') === 'admin') {
        if ($type === 'customer') {
            return '<a href="' . e(url('admin/customer_view.php', ['id' => $id])) . '">' . e($label) . '</a>';
        }
        if ($type === 'store_admin') {
            return '<a href="' . e(url('admin/activity.php', ['actor_type' => 'store_admin', 'actor_id' => $id])) . '">' . e($label) . '</a>';
        }
    }
    return e($label);
}

function actor_badge(string $type): string
{
    $c = ['admin' => 'violet', 'store_admin' => 'blue', 'customer' => 'green', 'guest' => 'grey', 'system' => 'grey'][$type] ?? 'grey';
    return '<span class="badge badge-plain badge-' . $c . '">' . e(actor_label($type)) . '</span>';
}

function render_activity_table(array $rows, array $storeNames = [], bool $links = true): void
{
    if (!$rows) {
        echo '<div class="empty">' . icon('activity') . '<h3>No activity yet</h3><p>Actions like adding books or placing orders will appear here.</p></div>';
        return;
    }
    $full = $links; // store admins get a reduced view (no IPs, no store column)
    echo '<table class="rtable"><thead><tr><th>When</th><th>Who</th><th>What</th>' . ($full ? '<th>Store</th><th>IP</th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $what = e($r['description'] ?: $r['action']);
        if ($r['entity_type'] === 'order' && $r['entity_id'] && ($GLOBALS['__AREA'] ?? '') !== 'public') {
            $base = ($GLOBALS['__AREA'] ?? '') === 'admin' ? 'admin/order_view.php' : 'store-admin/order_view.php';
            $what = '<a href="' . e(url($base, ['id' => $r['entity_id']])) . '">' . $what . '</a>';
        } elseif ($r['entity_type'] === 'edition' && $r['entity_id'] && $r['action'] !== 'master.delete') {
            $base = ($GLOBALS['__AREA'] ?? '') === 'admin' ? 'admin/book_form.php' : 'store-admin/book_form.php';
            $what = '<a href="' . e(url($base, ['edition' => $r['entity_id']])) . '">' . $what . '</a>';
        }
        $meta = '';
        if (!empty($r['meta'])) {
            $m = json_decode((string) $r['meta'], true);
            if (!empty($m['changes'])) {
                $bits = [];
                foreach ($m['changes'] as $f => [$a, $b]) {
                    $bits[] = e($f) . ': ' . e((string) $a) . ' → ' . e((string) $b);
                }
                $meta = '<div class="small muted">' . implode(' · ', $bits) . '</div>';
            }
        }
        echo '<tr>'
            . '<td data-label="When"><span class="nowrap" title="' . e(fmt_datetime($r['created_at'])) . '">' . e(time_ago($r['created_at'])) . '</span></td>'
            . '<td data-label="Who"><div>' . actor_link($r['actor_type'], $r['actor_id'] !== null ? (int) $r['actor_id'] : null, $r['actor_name'], $links) . '</div>' . actor_badge($r['actor_type']) . '</td>'
            . '<td data-label="What"><div class="break">' . $what . '</div><span class="small muted mono">' . e($r['action']) . '</span>' . $meta . '</td>'
            . ($full ? '<td data-label="Store">' . e($storeNames[(int) $r['store_id']] ?? ($r['store_id'] ? '#' . $r['store_id'] : '—')) . '</td>'
            . '<td data-label="IP"><span class="mono">' . e($r['ip']) . '</span></td>' : '')
            . '</tr>';
    }
    echo '</tbody></table>';
}

function render_access_table(array $rows): void
{
    if (!$rows) {
        echo '<div class="empty">' . icon('shield') . '<h3>No access events</h3><p>Sign-ins, failed attempts and OTP checks appear here.</p></div>';
        return;
    }
    echo '<table class="rtable"><thead><tr><th>When</th><th>Event</th><th>Account</th><th>Details</th><th>IP / device</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $badge = (int) $r['success'] ? 'green' : (in_array($r['event'], ['logout', 'session_expired', 'otp_sent'], true) ? 'grey' : 'red');
        echo '<tr>'
            . '<td data-label="When"><span class="nowrap" title="' . e(fmt_datetime($r['created_at'])) . '">' . e(time_ago($r['created_at'])) . '</span></td>'
            . '<td data-label="Event"><span class="badge badge-' . $badge . '">' . e(access_event_label($r['event'])) . '</span></td>'
            . '<td data-label="Account"><div>' . actor_link($r['actor_type'], $r['actor_id'] !== null ? (int) $r['actor_id'] : null, $r['identifier']) . '</div>' . actor_badge($r['actor_type']) . '</td>'
            . '<td data-label="Details"><span class="small">' . e($r['details'] ?? '—') . '</span></td>'
            . '<td data-label="IP / device"><a class="mono" href="' . e(url('admin/access_logs.php', ['ip' => $r['ip']])) . '">' . e($r['ip']) . '</a><div class="small muted">' . e(ua_summary($r['user_agent'])) . '</div></td>'
            . '</tr>';
    }
    echo '</tbody></table>';
}

function render_pageview_table(array $rows): void
{
    if (!$rows) {
        echo '<div class="empty">' . icon('eye') . '<h3>No page visits recorded</h3></div>';
        return;
    }
    echo '<table class="rtable"><thead><tr><th>When</th><th>Page</th><th>Visitor</th><th>Status</th><th>IP / device</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $st = (int) $r['status'];
        $sc = $st >= 500 ? 'red' : ($st >= 400 ? 'amber' : ($st >= 300 ? 'blue' : 'green'));
        $page = $r['path'] . ($r['query'] ? '?' . $r['query'] : '');
        echo '<tr>'
            . '<td data-label="When"><span class="nowrap" title="' . e(fmt_datetime($r['created_at'])) . '">' . e(time_ago($r['created_at'])) . '</span></td>'
            . '<td data-label="Page"><div class="mono break">' . ($r['method'] !== 'GET' ? '<b>' . e($r['method']) . '</b> ' : '') . e($page) . '</div>'
            . ($r['referrer'] ? '<div class="small muted break">from ' . e(excerpt($r['referrer'], 70)) . '</div>' : '') . '</td>'
            . '<td data-label="Visitor"><div>' . actor_link($r['actor_type'], $r['actor_id'] !== null ? (int) $r['actor_id'] : null, null) . '</div>'
            . '<a class="small mono muted" href="' . e(url('admin/page_views.php', ['visitor' => $r['visitor']])) . '" title="All pages in this visit">visit ' . e(substr($r['visitor'], 0, 6)) . '</a></td>'
            . '<td data-label="Status"><span class="badge badge-plain badge-' . $sc . '">' . $st . '</span> <span class="small muted">' . (int) $r['duration_ms'] . ' ms</span></td>'
            . '<td data-label="IP / device"><span class="mono">' . e($r['ip']) . '</span><div class="small muted">' . e(ua_summary($r['user_agent'])) . '</div></td>'
            . '</tr>';
    }
    echo '</tbody></table>';
}

function store_name_map(): array
{
    $m = [];
    foreach (q_all('SELECT id, name FROM stores') as $s) {
        $m[(int) $s['id']] = $s['name'];
    }
    return $m;
}
