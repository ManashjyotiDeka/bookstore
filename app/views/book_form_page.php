<?php
/**
 * Add / edit a book in the master (work + edition), both panels.
 *   ?edition=ID  edit that edition (and its work, if allowed)
 *   ?book=ID     add another edition of an existing work
 *   (none)       add a brand-new book with its first edition
 * Expects $panel, $user.
 */
defined('APP_ROOT') || exit;
$isAdmin = $panel === 'admin';
$base = $isAdmin ? 'admin/' : 'store-admin/';

$edition = null;
$book = null;
if ($eid = in_int($_GET, 'edition')) {
    $edition = q_one(edition_sql() . ' WHERE e.id = ?', [$eid]);
    if (!$edition || ((int) $edition['is_archived'] && !$isAdmin)) {
        flash('error', 'That book is not in the master.');
        redirect($base . 'master.php');
    }
}
if ($edition || ($bid = in_int($_GET, 'book'))) {
    $book = q_one('SELECT b.*, s.name AS owner_store_name FROM books b LEFT JOIN stores s ON s.id = b.created_by_store_id WHERE b.id = ?',
                  [$edition ? (int) $edition['book_id'] : $bid]);
    if (!$book) { flash('error', 'Book not found.'); redirect($base . 'master.php'); }
}
$bookOwner = $book && $book['created_by_store_id'] !== null ? (int) $book['created_by_store_id'] : null;
$edOwner = $edition && $edition['created_by_store_id'] !== null ? (int) $edition['created_by_store_id'] : null;
$editWork = !$book || can_edit_record($bookOwner);
$editEdition = !$edition || can_edit_record($edOwner);

$errors = [];
$values = [];
$duplicate = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['image_action'])) {
        if ($edition && $editEdition) {
            handle_image_action($edition);
        } else {
            log_access($panel, (int) $user['id'], $user['username'], 'forbidden', false, 'Tried to change images of edition #' . ($edition['id'] ?? 0));
            flash('error', 'Only the store that added this edition (or the system admin) can change its images.');
        }
        redirect(url($base . 'book_form.php', ['edition' => $edition['id'] ?? null]));
    }
    if (!$editWork && !$editEdition) {
        log_access($panel, (int) $user['id'], $user['username'], 'forbidden', false, 'Tried to edit master record edition #' . ($edition['id'] ?? 0));
        if (is_json_request()) json_out(['ok' => false, 'error' => 'Only the store that added this book (or the system admin) can edit it.'], 403);
        flash('error', 'Only the store that added this book (or the system admin) can edit it.');
        redirect(url($base . 'book_form.php', ['edition' => $edition['id'] ?? null]));
    }
    $res = save_book_form($book, $edition);
    if ($res['ok']) {
        flash('success', $edition ? 'Saved changes to "' . $res['values']['title'] . '".' : ('Added "' . $res['values']['title'] . '" to the book master'
            . (!empty($res['listed']) ? ' and to your shelf.' : '.')));
        foreach ($res['image_errors'] as $ie) flash('warning', $ie);
        if ($res['image_errors'] || !$edition && !$isAdmin && empty($res['listed'])) {
            $target = url($base . 'book_form.php', ['edition' => $res['edition_id']]);
        } else {
            $target = !empty($res['listed']) ? url('store-admin/shelf.php') : url($base . 'master.php', ['q' => $edition ? null : $res['values']['title']]);
        }
        if (is_json_request()) json_out(['ok' => true, 'redirect' => $target]);
        redirect($target);
    }
    $errors = $res['errors'];
    $values = $res['values'];
    $duplicate = $res['duplicate'] ?? null;
    if (is_json_request()) {
        $msg = $errors['_'] ?? 'Please fix the highlighted fields.';
        if ($duplicate) $msg = 'This ISBN is already in the book master — open it and tap “Sell this” instead of adding it again: ' . url($base . 'book_form.php', ['edition' => $duplicate]);
        json_out(['ok' => false, 'error' => $msg, 'errors' => $errors, 'duplicate_url' => $duplicate ? url($base . 'book_form.php', ['edition' => $duplicate]) : null], 422);
    }
    flash('error', 'Please fix the highlighted fields.');
}

/* ---- values to show ---- */
$people = $book ? (book_contributors([(int) $book['id']])[(int) $book['id']] ?? []) : [];
$w = [
    'title'         => $values['title'] ?? ($book['title'] ?? in_str($_GET, 'title', 255)),
    'subtitle'      => $values['subtitle'] ?? ($book['subtitle'] ?? ''),
    'language_code' => $values['language_code'] ?? ($book['language_code'] ?? ''),
    'description'   => $values['description'] ?? ($book['description'] ?? ''),
    'categories'    => $values['categories'] ?? ($book ? book_category_ids((int) $book['id']) : []),
    'contributors'  => $values['contributors'] ?? ($people ?: [['name' => '', 'role' => 'author']]),
];
$ed = [
    'isbn'             => $values['isbn'] ?? ($edition['isbn13'] ?? in_str($_GET, 'isbn', 20)),
    'edition_label'    => $values['edition_label'] ?? ($edition['edition_label'] ?? ''),
    'publisher'        => $values['publisher'] ?? ($edition['publisher'] ?? ''),
    'publication_year' => $values['publication_year'] ?? ($edition['publication_year'] ?? ''),
    'mrp'              => $values['mrp'] ?? ($edition['mrp'] ?? ''),
    'pages'            => $values['pages'] ?? ($edition['pages'] ?? ''),
    'binding'          => $values['binding'] ?? ($edition['binding'] ?? ''),
    'notes'            => $values['notes'] ?? ($edition['notes'] ?? ''),
];
$images = $edition ? edition_images((int) $edition['id']) : [];
$siblings = $book ? q_all(edition_sql() . ' WHERE e.book_id = ? AND e.id <> ? AND e.is_archived = 0 ORDER BY e.publication_year DESC', [(int) $book['id'], (int) ($edition['id'] ?? 0)]) : [];
$sellers = $edition ? q_all(listing_sql('s.name AS store_name') . " JOIN stores s ON s.id = l.store_id
                         WHERE l.edition_id = ? AND l.status = 'active' AND s.status = 'active' ORDER BY price", [(int) $edition['id']]) : [];
$myListing = ($edition && !$isAdmin) ? q_one('SELECT * FROM store_listings WHERE store_id = ? AND edition_id = ?', [(int) $user['store_id'], (int) $edition['id']]) : null;
$categories = all_categories();
$languages = all_languages();
$publishers = array_column(q_all('SELECT name FROM publishers ORDER BY name LIMIT 500'), 'name');
$contributorNames = array_column(q_all('SELECT name FROM contributors ORDER BY name LIMIT 1000'), 'name');
$listUrl = url($base . 'master.php');

$title = $edition ? ($editWork || $editEdition ? 'Edit book' : 'Book details') : ($book ? 'Add another edition' : 'Add a new book');
$subtitle = $book ? $book['title'] : 'It goes into the shared book master so every store can sell it.';
$active = 'master';
$back = [$listUrl, 'Book master'];
$actions = '';
if ($edition && !$isAdmin) {
    $actions = '<a class="btn ' . ($myListing ? 'btn-ghost' : 'btn-accent') . '" href="' . e(url('store-admin/listing_form.php', ['edition' => $edition['id']])) . '">'
        . icon('cart') . ($myListing ? ' Edit my price & stock' : ' Sell this in my store') . '</a>';
}
require APP_ROOT . '/app/views/panel_top.php';
require APP_ROOT . '/app/views/book_form.php';
require APP_ROOT . '/app/views/panel_bottom.php';
