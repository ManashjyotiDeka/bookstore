<?php
defined('APP_ROOT') || exit;

/* ======================================================================
 *  SQL building blocks
 * ==================================================================== */

/** Selling price is always derived: MRP minus the store's discount, never below 0. */
const PRICE_SQL = 'GREATEST(e.mrp - l.discount, 0)';

/** Order total is always derived from its items. Use with alias o. */
const ORDER_TOTAL_SQL = '(SELECT COALESCE(SUM(oi.quantity * (oi.unit_mrp - oi.unit_discount)), 0) FROM order_items oi WHERE oi.order_id = o.id)';
const ORDER_QTY_SQL = '(SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id)';

/** Base SELECT for a store listing with its edition, work and publisher. */
function listing_sql(string $extraCols = ''): string
{
    return 'SELECT l.id AS listing_id, l.store_id, l.edition_id, l.discount, l.stock, l.status AS listing_status,
                   e.book_id, e.isbn13, e.edition_label, e.publication_year, e.mrp, e.pages, e.binding, e.notes, e.is_archived,
                   b.title, b.subtitle, b.description, b.language_code, p.name AS publisher,
                   ' . PRICE_SQL . ' AS price' . ($extraCols ? ', ' . $extraCols : '') . '
              FROM store_listings l
              JOIN book_editions e ON e.id = l.edition_id
              JOIN books b ON b.id = e.book_id
              LEFT JOIN publishers p ON p.id = e.publisher_id';
}

/** Base SELECT for editions in the master. */
function edition_sql(string $extraCols = ''): string
{
    return 'SELECT e.*, e.id AS edition_id, b.title, b.subtitle, b.description, b.language_code,
                   b.created_by_store_id AS book_owner_store_id, p.name AS publisher, s.name AS owner_store_name'
         . ($extraCols ? ', ' . $extraCols : '') . '
              FROM book_editions e
              JOIN books b ON b.id = e.book_id
              LEFT JOIN publishers p ON p.id = e.publisher_id
              LEFT JOIN stores s ON s.id = e.created_by_store_id';
}

/** Search condition over the master: title, subtitle, ISBN, publisher, contributor. */
function master_search_sql(string $q, array &$params): string
{
    $digits = preg_replace('/[^0-9Xx]/', '', $q);
    $cond = '(b.title LIKE ? OR b.subtitle LIKE ? OR p.name LIKE ?
              OR EXISTS (SELECT 1 FROM book_contributors bc JOIN contributors c ON c.id = bc.contributor_id
                          WHERE bc.book_id = b.id AND c.name LIKE ?)';
    array_push($params, like($q), like($q), like($q), like($q));
    if (strlen($digits) >= 4) {
        $cond .= ' OR e.isbn13 LIKE ?';
        $params[] = like(isbn_normalize($q)['isbn'] ?? $digits);
    }
    return $cond . ')';
}

/* ======================================================================
 *  ISBN
 * ==================================================================== */

/**
 * Accepts ISBN-10 or ISBN-13 (with or without hyphens). ISBN-10 is converted.
 * @return array{ok:bool, isbn:?string, error?:string}
 */
function isbn_normalize(string $raw): array
{
    $s = strtoupper(preg_replace('/[^0-9Xx]/', '', $raw) ?? '');
    if ($s === '') return ['ok' => true, 'isbn' => null];
    if (strlen($s) === 10) {
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $c = $s[$i];
            if ($c === 'X' && $i !== 9) return ['ok' => false, 'isbn' => null, 'error' => 'Invalid ISBN-10.'];
            $sum += ($c === 'X' ? 10 : (int) $c) * (10 - $i);
        }
        if ($sum % 11 !== 0) return ['ok' => false, 'isbn' => null, 'error' => 'ISBN-10 check digit is wrong — please re-check the number.'];
        $s = '978' . substr($s, 0, 9);
        return ['ok' => true, 'isbn' => $s . isbn13_check($s)];
    }
    if (strlen($s) === 13 && ctype_digit($s) && preg_match('/^97[89]/', $s)) {
        if (isbn13_check(substr($s, 0, 12)) !== $s[12]) {
            return ['ok' => false, 'isbn' => null, 'error' => 'ISBN-13 check digit is wrong — please re-check the number.'];
        }
        return ['ok' => true, 'isbn' => $s];
    }
    return ['ok' => false, 'isbn' => null, 'error' => 'An ISBN has 10 or 13 digits (13-digit ones start with 978 or 979).'];
}

function isbn13_check(string $first12): string
{
    $sum = 0;
    for ($i = 0; $i < 12; $i++) $sum += (int) $first12[$i] * ($i % 2 ? 3 : 1);
    return (string) ((10 - $sum % 10) % 10);
}

function isbn_display(?string $isbn): string
{
    return $isbn ? substr($isbn, 0, 3) . '-' . substr($isbn, 3) : '';
}

/* ======================================================================
 *  Labels & lookups
 * ==================================================================== */

function all_categories(): array { return q_all('SELECT id, name FROM categories ORDER BY name'); }
function all_languages(): array { return q_all('SELECT code, name FROM languages ORDER BY name'); }

function contributor_roles(): array
{
    return ['author' => 'Author', 'editor' => 'Editor', 'translator' => 'Translator', 'illustrator' => 'Illustrator', 'compiler' => 'Compiler'];
}

function bindings(): array
{
    return ['paperback' => 'Paperback', 'hardcover' => 'Hardcover', 'board' => 'Board book', 'spiral' => 'Spiral bound', 'other' => 'Other'];
}

/** "2nd edition · Publisher · 2019 · Paperback" */
function edition_line(array $e, bool $withPublisher = true): string
{
    $bits = [];
    if (!empty($e['edition_label'])) $bits[] = $e['edition_label'] . (stripos($e['edition_label'], 'edition') === false ? ' edition' : '');
    if ($withPublisher && !empty($e['publisher'])) $bits[] = $e['publisher'];
    if (!empty($e['publication_year'])) $bits[] = (string) $e['publication_year'];
    if (!empty($e['binding'])) $bits[] = bindings()[$e['binding']] ?? '';
    return implode(' · ', array_filter($bits));
}

/**
 * Contributors for many works at once.
 * @return array<int, array<int, array{name:string, role:string, id:int}>>
 */
function book_contributors(array $bookIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $bookIds))));
    if (!$ids) return [];
    [$in, $ps] = in_list($ids);
    $out = [];
    foreach (q_all("SELECT bc.book_id, bc.role, c.id, c.name FROM book_contributors bc JOIN contributors c ON c.id = bc.contributor_id
                     WHERE bc.book_id IN $in ORDER BY bc.book_id, bc.position, c.name", $ps) as $r) {
        $out[(int) $r['book_id']][] = ['id' => (int) $r['id'], 'name' => $r['name'], 'role' => $r['role']];
    }
    return $out;
}

/** "Rita Chowdhury, Arupa Patangia Kalita; tr. X" */
function byline(array $contributors): string
{
    $authors = [];
    $others = [];
    foreach ($contributors as $c) {
        if ($c['role'] === 'author') $authors[] = $c['name'];
        else $others[] = ['editor' => 'ed.', 'translator' => 'tr.', 'illustrator' => 'ill.', 'compiler' => 'comp.'][$c['role']] . ' ' . $c['name'];
    }
    return implode(', ', $authors) . ($others ? ($authors ? '; ' : '') . implode('; ', $others) : '');
}

function book_category_ids(int $bookId): array
{
    return array_map('intval', array_column(q_all('SELECT category_id FROM book_categories WHERE book_id = ?', [$bookId]), 'category_id'));
}

/** Find-or-create a row by unique name (publishers, contributors). */
function id_for_name(string $table, string $name): int
{
    $name = trim(preg_replace('/\s+/u', ' ', $name));
    q("INSERT IGNORE INTO `$table` (name) VALUES (?)", [$name]);
    return (int) q_val("SELECT id FROM `$table` WHERE name = ?", [$name]);
}

/* ======================================================================
 *  Ownership rules for the master
 *    - system admin: may edit & delete anything
 *    - store admin : may edit only records its own store created; never delete
 * ==================================================================== */

function is_system_admin(): bool
{
    return ($GLOBALS['__AREA'] ?? '') === 'admin' && !empty($_SESSION['auth']['admin']);
}

function my_store_id(): ?int
{
    return ($GLOBALS['__AREA'] ?? '') === 'store_admin' ? (int) ($_SESSION['auth']['store_admin']['store_id'] ?? 0) : null;
}

function can_edit_record(?int $ownerStoreId): bool
{
    if (is_system_admin()) return true;
    $mine = my_store_id();
    return $mine && $ownerStoreId !== null && $ownerStoreId === $mine;
}

function owner_label(?int $storeId, ?string $storeName): string
{
    if ($storeId === null) return 'System admin';
    if ($storeId === my_store_id()) return 'Your store';
    return $storeName ?: 'Store #' . $storeId;
}

/* ======================================================================
 *  Saving books & editions
 * ==================================================================== */

/**
 * Validate & save the book/edition form.
 *
 * $book    current work row (edit, add-edition) or null (new)
 * $edition current edition row (edit) or null (new / add-edition)
 *
 * @return array{ok:bool, errors:array, values:array, edition_id?:int, book_id?:int, image_errors?:array, duplicate?:int}
 */
function save_book_form(?array $book, ?array $edition): array
{
    $editWork = $book === null || can_edit_record($book['created_by_store_id'] !== null ? (int) $book['created_by_store_id'] : null);
    $editEdition = $edition === null || can_edit_record($edition['created_by_store_id'] !== null ? (int) $edition['created_by_store_id'] : null);
    if (!$editWork && !$editEdition) {
        return ['ok' => false, 'errors' => ['_' => 'You can only edit books your store added to the master.'], 'values' => []];
    }

    $v = [
        'title'         => in_str($_POST, 'title', 255),
        'subtitle'      => in_str($_POST, 'subtitle', 255),
        'language_code' => in_str($_POST, 'language_code', 3),
        'description'   => in_str($_POST, 'description', 20000),
        'categories'    => array_values(array_unique(array_map('intval', array_filter((array) ($_POST['categories'] ?? []), 'is_scalar')))),
        'contributors'  => [],
        'isbn'          => in_str($_POST, 'isbn', 20),
        'edition_label' => in_str($_POST, 'edition_label', 60),
        'publisher'     => in_str($_POST, 'publisher', 150),
        'publication_year' => in_str($_POST, 'publication_year', 4),
        'mrp'           => in_str($_POST, 'mrp', 20),
        'pages'         => in_str($_POST, 'pages', 5),
        'binding'       => in_enum($_POST, 'binding', array_merge([''], array_keys(bindings())), ''),
        'notes'         => in_str($_POST, 'notes', 5000),
        'list_now'      => !empty($_POST['list_now']),
        'discount'      => in_str($_POST, 'discount', 20),
        'stock'         => in_str($_POST, 'stock', 7),
    ];
    $names = (array) ($_POST['contributor_name'] ?? []);
    $roles = (array) ($_POST['contributor_role'] ?? []);
    foreach ($names as $i => $n) {
        if (!is_string($n) || trim($n) === '') continue;
        $role = is_string($roles[$i] ?? null) && isset(contributor_roles()[$roles[$i]]) ? $roles[$i] : 'author';
        $v['contributors'][] = ['name' => mb_substr(trim(preg_replace('/\s+/u', ' ', $n)), 0, 150), 'role' => $role];
    }
    $v['contributors'] = array_slice($v['contributors'], 0, 12);

    $errors = [];
    $isbn = null;
    $mrp = null;
    if ($editWork) {
        if ($v['title'] === '') $errors['title'] = 'Enter the book title.';
        if ($v['language_code'] !== '' && !q_val('SELECT 1 FROM languages WHERE code = ?', [$v['language_code']])) $errors['language_code'] = 'Choose a language from the list.';
        if ($v['categories']) {
            [$in, $ps] = in_list($v['categories']);
            if ((int) q_val("SELECT COUNT(*) FROM categories WHERE id IN $in", $ps) !== count($v['categories'])) $errors['categories'] = 'Unknown category.';
        }
        if (!$v['contributors']) $errors['contributor_name'] = 'Add at least one author (or editor / compiler).';
    }
    if ($editEdition) {
        $n = isbn_normalize($v['isbn']);
        if (!$n['ok']) {
            $errors['isbn'] = $n['error'];
        } elseif ($n['isbn']) {
            $isbn = $n['isbn'];
            $dup = q_val('SELECT id FROM book_editions WHERE isbn13 = ? AND id <> ?', [$isbn, (int) ($edition['id'] ?? 0)]);
            if ($dup) {
                $errors['isbn'] = 'This ISBN is already in the book master.';
                $dupId = (int) $dup;
            }
        }
        $mrp = in_money($_POST, 'mrp');
        if ($mrp === null) $errors['mrp'] = 'Enter the MRP printed on the book, e.g. 350.';
        if ($v['publication_year'] !== '' && (!ctype_digit($v['publication_year']) || (int) $v['publication_year'] < 1450 || (int) $v['publication_year'] > (int) date('Y') + 1)) {
            $errors['publication_year'] = 'Enter a year between 1450 and ' . ((int) date('Y') + 1) . '.';
        }
        if ($v['pages'] !== '' && (!ctype_digit($v['pages']) || (int) $v['pages'] < 1 || (int) $v['pages'] > 20000)) $errors['pages'] = 'Pages must be a number.';
    }
    $listNow = $v['list_now'] && my_store_id() && $edition === null;
    $discount = 0.0;
    $stock = 0;
    if ($listNow) {
        $discount = $v['discount'] === '' ? 0.0 : in_money($_POST, 'discount');
        if ($discount === null) $errors['discount'] = 'Enter a discount in rupees, or 0.';
        elseif ($mrp !== null && $discount > $mrp) $errors['discount'] = 'Discount can’t be more than the MRP.';
        $stock = $v['stock'] === '' ? 0 : (ctype_digit($v['stock']) ? (int) $v['stock'] : -1);
        if ($stock < 0) $errors['stock'] = 'Stock must be 0 or more.';
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'values' => $v, 'duplicate' => $dupId ?? null];
    }

    $owner = my_store_id(); // null when the system admin creates
    $files = uploaded_files('images');
    $urls = array_slice(array_values(array_filter(array_map('trim', array_filter((array) ($_POST['image_urls'] ?? []), 'is_string')))), 0, 20);

    db()->beginTransaction();
    try {
        $bookId = (int) ($book['id'] ?? 0);
        if ($editWork) {
            if ($book) {
                q('UPDATE books SET title=?, subtitle=?, language_code=?, description=? WHERE id=?',
                  [$v['title'], $v['subtitle'] ?: null, $v['language_code'] ?: null, $v['description'] ?: null, $bookId]);
            } else {
                q('INSERT INTO books (title, subtitle, language_code, description, created_by_store_id) VALUES (?,?,?,?,?)',
                  [$v['title'], $v['subtitle'] ?: null, $v['language_code'] ?: null, $v['description'] ?: null, $owner]);
                $bookId = (int) db()->lastInsertId();
            }
            q('DELETE FROM book_contributors WHERE book_id = ?', [$bookId]);
            $pos = 1;
            $seen = [];
            foreach ($v['contributors'] as $c) {
                $cid = id_for_name('contributors', $c['name']);
                if (isset($seen[$cid . $c['role']])) continue;
                $seen[$cid . $c['role']] = true;
                q('INSERT INTO book_contributors (book_id, contributor_id, role, position) VALUES (?,?,?,?)', [$bookId, $cid, $c['role'], $pos++]);
            }
            q('DELETE FROM book_categories WHERE book_id = ?', [$bookId]);
            foreach ($v['categories'] as $cat) {
                q('INSERT INTO book_categories (book_id, category_id) VALUES (?,?)', [$bookId, $cat]);
            }
        }

        $editionId = (int) ($edition['id'] ?? 0);
        if ($editEdition) {
            $pubId = $v['publisher'] !== '' ? id_for_name('publishers', $v['publisher']) : null;
            $vals = [$isbn, $v['edition_label'] ?: null, $pubId, $v['publication_year'] !== '' ? (int) $v['publication_year'] : null,
                     $mrp, $v['pages'] !== '' ? (int) $v['pages'] : null, $v['binding'] ?: null, $v['notes'] ?: null];
            if ($edition) {
                q('UPDATE book_editions SET isbn13=?, edition_label=?, publisher_id=?, publication_year=?, mrp=?, pages=?, binding=?, notes=? WHERE id=?',
                  array_merge($vals, [$editionId]));
            } else {
                q('INSERT INTO book_editions (isbn13, edition_label, publisher_id, publication_year, mrp, pages, binding, notes, book_id, created_by_store_id)
                   VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$bookId, $owner]));
                $editionId = (int) db()->lastInsertId();
            }
        }
        if ($listNow) {
            q('INSERT INTO store_listings (store_id, edition_id, discount, stock, status) VALUES (?,?,?,?,\'active\')', [$owner, $editionId, $discount, $stock]);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    $img = $editEdition ? attach_edition_images($editionId, $files, $urls) : ['added' => 0, 'errors' => []];

    $what = $edition ? 'Updated' : ($book ? 'Added a new edition of' : 'Added to the master:');
    $v['title'] = $v['title'] !== '' ? $v['title'] : (string) ($book['title'] ?? '');
    log_activity($edition ? 'master.update' : ($book ? 'master.add_edition' : 'master.create'),
        $what . ' "' . $v['title'] . '"' . ($isbn ? " (ISBN $isbn)" : '') . ($img['added'] ? " +{$img['added']} image(s)" : '')
        . ($listNow ? ' and listed it in the store' : ''),
        'edition', $editionId, $edition ? ['mrp' => [(string) $edition['mrp'], (string) $mrp]] : []);

    return ['ok' => true, 'errors' => [], 'values' => $v, 'edition_id' => $editionId, 'book_id' => $bookId,
            'image_errors' => $img['errors'], 'listed' => $listNow];
}

/**
 * System admin only. Editions that were ever sold are archived instead of
 * deleted, so order history stays intact.
 * @return string 'deleted' | 'archived'
 */
function admin_delete_edition(array $edition): string
{
    if (!is_system_admin()) {
        throw new RuntimeException('Only the system admin can delete books.');
    }
    $id = (int) $edition['id'];
    $sold = (int) q_val('SELECT COUNT(*) FROM order_items WHERE edition_id = ?', [$id]);
    if ($sold) {
        q('UPDATE book_editions SET is_archived = 1 WHERE id = ?', [$id]);
        q("UPDATE store_listings SET status = 'inactive' WHERE edition_id = ?", [$id]);
        log_activity('master.archive', 'Archived "' . $edition['title'] . '" (has ' . $sold . ' order line(s), so it was hidden instead of deleted)', 'edition', $id);
        return 'archived';
    }
    $imgs = q_all('SELECT image_path FROM edition_images WHERE edition_id = ?', [$id]);
    db()->beginTransaction();
    try {
        q('DELETE FROM book_editions WHERE id = ?', [$id]); // cascades images + listings
        $left = (int) q_val('SELECT COUNT(*) FROM book_editions WHERE book_id = ?', [(int) $edition['book_id']]);
        if (!$left) {
            q('DELETE FROM books WHERE id = ?', [(int) $edition['book_id']]);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    foreach ($imgs as $i) delete_image_file($i['image_path']);
    log_activity('master.delete', 'Deleted "' . $edition['title'] . '"' . ($edition['isbn13'] ? ' (ISBN ' . $edition['isbn13'] . ')' : '') . ' from the master', 'edition', $id);
    return 'deleted';
}

function handle_image_action(array $edition): void
{
    $img = q_one('SELECT * FROM edition_images WHERE id = ? AND edition_id = ?', [in_int($_POST, 'image_id'), (int) $edition['id']]);
    if (!$img) { flash('error', 'Image not found.'); return; }
    if (($_POST['image_action'] ?? '') === 'delete') {
        delete_image_row($img);
        log_activity('master.image_delete', 'Removed an image from "' . $edition['title'] . '"', 'edition', (int) $edition['id']);
        flash('success', 'Image removed.');
    } elseif (($_POST['image_action'] ?? '') === 'cover') {
        $min = (int) q_val('SELECT COALESCE(MIN(sort_order),0) FROM edition_images WHERE edition_id = ?', [(int) $edition['id']]);
        q('UPDATE edition_images SET sort_order = ? WHERE id = ?', [$min - 1, (int) $img['id']]);
        flash('success', 'Cover image updated.');
    }
}

/* ======================================================================
 *  Store listings (a store selling an edition)
 * ==================================================================== */

/**
 * Create or update a listing. Returns error string or ''.
 */
function save_listing(int $storeId, array $edition, string $discountRaw, string $stockRaw, string $status): string
{
    $discount = $discountRaw === '' ? 0.0 : in_money(['d' => $discountRaw], 'd');
    if ($discount === null) return 'Enter the discount in rupees (0 for none).';
    if ($discount > (float) $edition['mrp']) return 'The discount can’t be more than the MRP (' . money($edition['mrp']) . ').';
    if ($stockRaw === '' || !ctype_digit($stockRaw) || (int) $stockRaw > 1000000) return 'Enter how many copies you have (0 or more).';
    if ((int) $edition['is_archived']) return 'This edition was archived by the administrator and can’t be sold.';
    $existing = q_one('SELECT * FROM store_listings WHERE store_id = ? AND edition_id = ?', [$storeId, (int) $edition['id']]);
    q('INSERT INTO store_listings (store_id, edition_id, discount, stock, status) VALUES (?,?,?,?,?)
       ON DUPLICATE KEY UPDATE discount = VALUES(discount), stock = VALUES(stock), status = VALUES(status)',
      [$storeId, (int) $edition['id'], $discount, (int) $stockRaw, $status === 'inactive' ? 'inactive' : 'active']);
    $changes = [];
    if ($existing) {
        foreach (['discount' => $discount, 'stock' => (int) $stockRaw, 'status' => $status] as $k => $nv) {
            if ((string) $existing[$k] !== (string) $nv && !($k === 'discount' && (float) $existing[$k] === (float) $nv)) $changes[$k] = [$existing[$k], $nv];
        }
    }
    log_activity($existing ? 'listing.update' : 'listing.create',
        ($existing ? 'Updated listing for' : 'Started selling') . ' "' . $edition['title'] . '" — ' . money(max(0, $edition['mrp'] - $discount))
        . ($discount > 0 ? ' (' . money($discount) . ' off)' : ''), 'edition', (int) $edition['id'], $changes ? ['changes' => $changes] : [], $storeId);
    return '';
}

/* ======================================================================
 *  Orders
 * ==================================================================== */

function change_order_status(array $order, string $new): string
{
    if (!isset(order_statuses()[$new])) return 'Unknown status.';
    $old = $order['status'];
    if ($old === $new) return '';
    if ($old === 'cancelled') return 'A cancelled order cannot be reopened. Ask the customer to place a new order.';
    db()->beginTransaction();
    try {
        $locked = q_one('SELECT status FROM orders WHERE id = ? FOR UPDATE', [(int) $order['id']]);
        if (!$locked || $locked['status'] !== $old) {
            db()->rollBack();
            return 'This order was changed by someone else. Refresh and try again.';
        }
        if ($new === 'cancelled') {
            // Put copies back on the store's shelf (re-creating a removed listing as hidden).
            foreach (q_all('SELECT edition_id, quantity, unit_discount FROM order_items WHERE order_id = ?', [(int) $order['id']]) as $it) {
                q("INSERT INTO store_listings (store_id, edition_id, discount, stock, status) VALUES (?,?,?,?,'inactive')
                   ON DUPLICATE KEY UPDATE stock = stock + VALUES(stock)",
                  [(int) $order['store_id'], (int) $it['edition_id'], $it['unit_discount'], (int) $it['quantity']]);
            }
        }
        q('UPDATE orders SET status = ? WHERE id = ?', [$new, (int) $order['id']]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    log_activity('order.status', 'Order ' . order_no((int) $order['id']) . ": $old → $new", 'order', (int) $order['id'],
        ['from' => $old, 'to' => $new], (int) $order['store_id']);
    return '';
}

/* ======================================================================
 *  Cart (session): $_SESSION['cart'][store_id][listing_id] = qty
 * ==================================================================== */

const CART_MAX_QTY = 20;

function cart_items(int $storeId): array
{
    $c = $_SESSION['cart'][$storeId] ?? [];
    return is_array($c) ? $c : [];
}

function cart_count(int $storeId): int
{
    return array_sum(array_map('intval', cart_items($storeId)));
}

function cart_total_count(): int
{
    $n = 0;
    foreach (($_SESSION['cart'] ?? []) as $items) $n += array_sum(array_map('intval', (array) $items));
    return $n;
}

/** Cart lines with live price & stock; drops lines that are no longer sellable. */
function cart_lines(int $storeId): array
{
    $items = cart_items($storeId);
    if (!$items) return [];
    [$in, $ps] = in_list(array_map('intval', array_keys($items)));
    $rows = q_all(listing_sql() . " WHERE l.id IN $in AND l.store_id = ? AND l.status = 'active' AND e.is_archived = 0",
                  array_merge($ps, [$storeId]));
    $covers = edition_covers(array_column($rows, 'edition_id'));
    $people = book_contributors(array_column($rows, 'book_id'));
    $lines = [];
    foreach ($rows as $r) {
        $qty = min((int) $items[$r['listing_id']], CART_MAX_QTY);
        $lines[] = $r + ['qty' => $qty, 'subtotal' => $qty * (float) $r['price'], 'byline' => byline($people[(int) $r['book_id']] ?? []),
                         'cover' => $covers[(int) $r['edition_id']] ?? placeholder_cover(), 'short' => $qty > (int) $r['stock']];
    }
    $valid = array_map('intval', array_column($rows, 'listing_id'));
    foreach (array_keys($items) as $lid) {
        if (!in_array((int) $lid, $valid, true)) unset($_SESSION['cart'][$storeId][$lid]);
    }
    return $lines;
}

/**
 * Place an order atomically (locks listings, re-checks stock, records the
 * MRP & discount at the moment of sale, decrements stock).
 */
function place_order(int $storeId, ?int $customerId, array $c): array
{
    $items = cart_items($storeId);
    if (!$items) return ['ok' => false, 'error' => 'Your cart is empty.'];
    db()->beginTransaction();
    try {
        [$in, $ps] = in_list(array_map('intval', array_keys($items)));
        $rows = q_all("SELECT l.id, l.edition_id, l.stock, LEAST(l.discount, e.mrp) AS discount, e.mrp, b.title
                         FROM store_listings l JOIN book_editions e ON e.id = l.edition_id JOIN books b ON b.id = e.book_id
                        WHERE l.id IN $in AND l.store_id = ? AND l.status = 'active' AND e.is_archived = 0
                        FOR UPDATE", array_merge($ps, [$storeId]));
        if (count($rows) !== count($items)) {
            db()->rollBack();
            return ['ok' => false, 'error' => 'Some books in your cart are no longer available. Please review your cart.'];
        }
        $lines = [];
        $total = 0.0;
        foreach ($rows as $r) {
            $qty = max(1, min((int) $items[$r['id']], CART_MAX_QTY));
            if ($qty > (int) $r['stock']) {
                db()->rollBack();
                return ['ok' => false, 'error' => 'Only ' . (int) $r['stock'] . ' left of "' . $r['title'] . '". Please update your cart.'];
            }
            $total += $qty * ((float) $r['mrp'] - (float) $r['discount']);
            $lines[] = [$r, $qty];
        }
        $token = random_token(16);
        q("INSERT INTO orders (store_id, customer_id, delivery_name, delivery_phone, delivery_email, delivery_address, status, access_token)
           VALUES (?,?,?,?,?,?,'pending',?)", [$storeId, $customerId, $c['name'], $c['phone'], $c['email'] ?: null, $c['address'], $token]);
        $orderId = (int) db()->lastInsertId();
        foreach ($lines as [$r, $qty]) {
            q('INSERT INTO order_items (order_id, edition_id, quantity, unit_mrp, unit_discount) VALUES (?,?,?,?,?)',
              [$orderId, (int) $r['edition_id'], $qty, $r['mrp'], $r['discount']]);
            q('UPDATE store_listings SET stock = stock - ? WHERE id = ?', [$qty, (int) $r['id']]);
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    unset($_SESSION['cart'][$storeId]);
    $_SESSION['my_orders'][] = $token;
    log_activity('order.place', 'Placed order ' . order_no($orderId) . ' for ' . money($total), 'order', $orderId, ['items' => count($lines)], $storeId);
    return ['ok' => true, 'order_id' => $orderId, 'token' => $token];
}
