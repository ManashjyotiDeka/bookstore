<?php
/** JSON: up to 6 master editions matching ?q (title / author / ISBN). Used by the book form. */
defined('APP_ROOT') || exit;
$q = in_str($_GET, 'q', 100);
$exclude = in_int($_GET, 'exclude');
if (mb_strlen($q) < 3) json_out(['results' => []]);
if (!rate_hit('master-search:' . client_ip(), 120, 60)) json_out(['results' => []], 429);
$params = [];
$cond = master_search_sql($q, $params);
$rows = q_all(edition_sql() . " WHERE e.is_archived = 0 AND e.id <> ? AND $cond ORDER BY (b.title = ?) DESC, b.title LIMIT 6",
              array_merge([$exclude], $params, [$q]));
$people = book_contributors(array_column($rows, 'book_id'));
$base = $panel === 'admin' ? 'admin/' : 'store-admin/';
json_out(['results' => array_map(fn($r) => [
    'title'  => $r['title'],
    'detail' => implode(' · ', array_filter([byline($people[(int) $r['book_id']] ?? []), edition_line($r), $r['isbn13'] ? 'ISBN ' . $r['isbn13'] : '', 'MRP ' . money($r['mrp'])])),
    'url'    => url($base . 'book_form.php', ['edition' => $r['id']]),
], $rows)]);
