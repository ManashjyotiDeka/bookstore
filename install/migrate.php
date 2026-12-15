<?php
/**
 * Migrate a v1 (or v2) database to the v3 normalised schema with the book master.
 *
 *   BACK UP YOUR DATABASE FIRST.
 *
 *   Web:  set 'setup_key' in app/config.php, then open
 *         /install/migrate.php?key=YOUR_KEY   and press "Run migration".
 *   CLI:  php install/migrate.php
 *
 * What it does
 *   1. Renames every old table to  v1_<name>  (nothing is deleted).
 *   2. Creates the v3 tables from install/schema.sql.
 *   3. Copies the data:
 *        stores, admins, store admins, categories, customers → same ids
 *        each old product → one book + one edition + one store listing
 *            (book id = edition id = listing id = old product id, so old
 *             links like product.php?productid=11 keep working)
 *        product images → edition images; DB-stored images become files
 *        orders + items → derived totals; items of products that no longer
 *            exist become archived "legacy" editions so history is kept
 *        stores that were deleted but still have orders → inactive
 *            "Archived store #N" so no order is lost
 *   4. Leaves the v1_* tables in place so you can check, then drop them.
 */
require __DIR__ . '/../app/bootstrap.php';

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    boot('admin', ['track' => false]);
    $key = (string) config('setup_key', '');
    $given = is_string($_REQUEST['key'] ?? null) ? $_REQUEST['key'] : '';
    if ($key === '' || strlen($key) < 12 || !hash_equals($key, $given)) {
        abort(404);
    }
    @set_time_limit(600);
}

function table_exists(string $t): bool
{
    return (bool) q_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]);
}
function cols(string $t): array
{
    return array_column(q_all('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]), 'COLUMN_NAME');
}
function run_schema(): void
{
    $sql = (string) file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
        db()->exec($stmt);
    }
}

$state = table_exists('book_editions') ? 'done' : (table_exists('products') ? 'ready' : 'fresh');
$log = [];
$say = function (string $m) use (&$log, $cli) { $log[] = $m; if ($cli) echo $m, PHP_EOL; };

$run = $cli || (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['confirm']));
if ($run && $state === 'fresh') {
    run_schema();
    $say('Empty database: v3 schema created. Now create a super admin with install/create_admin.php.');
    $state = 'done';
} elseif ($run && $state === 'ready') {
    $old = ['admins', 'store_admins', 'stores', 'categories', 'customers', 'customer_otps', 'orders', 'order_items',
            'products', 'product_images', 'activity_logs', 'access_logs', 'page_views', 'rate_limits'];
    $renames = [];
    foreach ($old as $t) {
        if (table_exists($t)) {
            if (table_exists("v1_$t")) {
                exit("Table v1_$t already exists — a previous migration stopped half-way. Restore your backup and try again.");
            }
            $renames[] = "`$t` TO `v1_$t`";
        }
    }
    db()->exec('RENAME TABLE ' . implode(', ', $renames));
    $say('Renamed ' . count($renames) . ' old tables to v1_*.');
    run_schema();
    $say('Created v3 tables.');

    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
    db()->beginTransaction();
    try {
        /* ---- stores (+ placeholders for deleted stores that still have data) ---- */
        $sc = cols('v1_stores');
        foreach (q_all('SELECT * FROM v1_stores') as $s) {
            q('INSERT INTO stores (id, name, description, address, phone, email, status, created_at) VALUES (?,?,?,?,?,?,?,?)', [
                (int) $s['id'], $s['name'], $s['description'] ?: null, $s['address'] ?: null, $s['phone'] ?: null,
                $s['email'] ?: null, $s['status'] === 'inactive' ? 'inactive' : 'active', $s['created_at'] ?? date('Y-m-d H:i:s')]);
        }
        $missing = q_all('SELECT DISTINCT x.store_id FROM (
                              SELECT store_id FROM v1_products UNION SELECT store_id FROM v1_orders UNION SELECT store_id FROM v1_store_admins
                          ) x LEFT JOIN stores s ON s.id = x.store_id WHERE s.id IS NULL AND x.store_id IS NOT NULL');
        foreach ($missing as $m) {
            q("INSERT INTO stores (id, name, description, status) VALUES (?,?,?,'inactive')",
              [(int) $m['store_id'], 'Archived store #' . $m['store_id'], 'Recreated during the v3 migration because old orders, products or logins referred to it.']);
        }
        $say('Stores: ' . q_val('SELECT COUNT(*) FROM v1_stores') . ' copied, ' . count($missing) . ' deleted store(s) restored as inactive placeholders.');

        /* ---- people ---- */
        $ac = cols('v1_admins');
        foreach (q_all('SELECT * FROM v1_admins') as $a) {
            q('INSERT INTO admins (id, username, password, full_name, is_active, last_login_at, last_login_ip, created_at) VALUES (?,?,?,?,?,?,?,?)', [
                (int) $a['id'], $a['username'], $a['password'], $a['full_name'] ?? null, (int) ($a['is_active'] ?? 1),
                $a['last_login_at'] ?? null, $a['last_login_ip'] ?? null, $a['created_at'] ?? date('Y-m-d H:i:s')]);
        }
        foreach (q_all('SELECT * FROM v1_store_admins') as $a) {
            $placeholder = in_array((int) $a['store_id'], array_map('intval', array_column($missing, 'store_id')), true);
            q('INSERT INTO store_admins (id, store_id, username, password, full_name, is_active, last_login_at, last_login_ip, created_at) VALUES (?,?,?,?,?,?,?,?,?)', [
                (int) $a['id'], (int) $a['store_id'], $a['username'], $a['password'], $a['full_name'] ?? null,
                $placeholder ? 0 : (int) ($a['is_active'] ?? 1), $a['last_login_at'] ?? null, $a['last_login_ip'] ?? null, $a['created_at'] ?? date('Y-m-d H:i:s')]);
        }
        $say('Admins: ' . q_val('SELECT COUNT(*) FROM admins') . ', store admins: ' . q_val('SELECT COUNT(*) FROM store_admins') . ' (logins of deleted stores disabled).');

        foreach (q_all('SELECT * FROM v1_categories') as $c) {
            q('INSERT IGNORE INTO categories (id, name, description, created_at) VALUES (?,?,?,?)',
              [(int) $c['id'], $c['name'], $c['description'] ?: null, $c['created_at'] ?? date('Y-m-d H:i:s')]);
        }

        $custMap = [];
        foreach (q_all('SELECT * FROM v1_customers ORDER BY id') as $c) {
            $p = normalize_phone((string) $c['phone']);
            if ($p === '' || q_val('SELECT 1 FROM customers WHERE phone = ?', [$p])) {
                $custMap[(int) $c['id']] = $p !== '' ? (int) q_val('SELECT id FROM customers WHERE phone = ?', [$p]) : null;
                continue;
            }
            q('INSERT INTO customers (id, phone, name, email, default_address, is_blocked, last_login_at, created_at) VALUES (?,?,?,?,?,?,?,?)', [
                (int) $c['id'], $p, $c['name'] ?: null, $c['email'] ?: null, $c['default_address'] ?: null,
                (int) ($c['is_blocked'] ?? 0), $c['last_login_at'] ?? null, $c['created_at'] ?? date('Y-m-d H:i:s')]);
            $custMap[(int) $c['id']] = (int) $c['id'];
        }
        $say('Customers: ' . q_val('SELECT COUNT(*) FROM customers') . '.');

        /* ---- products → book + edition + listing ---- */
        $pc = cols('v1_products');
        $n = 0;
        foreach (q_all('SELECT * FROM v1_products ORDER BY id') as $p) {
            $id = (int) $p['id'];
            q('INSERT INTO books (id, title, description, created_by_store_id, created_at) VALUES (?,?,?,?,?)',
              [$id, $p['name'], $p['description'] ?: null, (int) $p['store_id'] ?: null, $p['created_at'] ?? date('Y-m-d H:i:s')]);
            if (!empty($p['author'])) {
                foreach (preg_split('/\s*(?:,|&|\band\b)\s*/u', (string) $p['author']) as $i => $name) {
                    if (trim($name) === '') continue;
                    q('INSERT IGNORE INTO book_contributors (book_id, contributor_id, role, position) VALUES (?,?,?,?)',
                      [$id, id_for_name('contributors', $name), 'author', $i + 1]);
                }
            }
            if (!empty($p['category_id']) && q_val('SELECT 1 FROM categories WHERE id = ?', [(int) $p['category_id']])) {
                q('INSERT INTO book_categories (book_id, category_id) VALUES (?,?)', [$id, (int) $p['category_id']]);
            }
            $isbn = !empty($p['isbn']) ? isbn_normalize((string) $p['isbn']) : ['ok' => true, 'isbn' => null];
            $isbn13 = $isbn['ok'] && $isbn['isbn'] && !q_val('SELECT 1 FROM book_editions WHERE isbn13 = ?', [$isbn['isbn']]) ? $isbn['isbn'] : null;
            q('INSERT INTO book_editions (id, book_id, isbn13, mrp, created_by_store_id, created_at) VALUES (?,?,?,?,?,?)',
              [$id, $id, $isbn13, max(0, (float) $p['price']), (int) $p['store_id'] ?: null, $p['created_at'] ?? date('Y-m-d H:i:s')]);
            q('INSERT INTO store_listings (id, store_id, edition_id, discount, stock, status, created_at) VALUES (?,?,?,0,?,?,?)',
              [$id, (int) $p['store_id'], $id, max(0, (int) $p['stock']), $p['status'] === 'inactive' ? 'inactive' : 'active', $p['created_at'] ?? date('Y-m-d H:i:s')]);
            $n++;
        }
        $say("Products: $n → books + editions + store listings (same ids, prices kept as MRP with ₹0 discount).");

        /* ---- images: URLs stay links, v2 files are copied, DB blobs become files ---- */
        $ic = cols('v1_product_images');
        $imgOk = 0; $imgSkip = 0;
        foreach (q_all('SELECT id FROM v1_product_images ORDER BY id') as $row) {
            $im = q_one('SELECT * FROM v1_product_images WHERE id = ?', [(int) $row['id']]);
            if (!q_val('SELECT 1 FROM book_editions WHERE id = ?', [(int) $im['product_id']])) { $imgSkip++; continue; }
            $sort = (int) ($im['sort_order'] ?? 0);
            if (!empty($im['image_url']) && is_safe_image_url((string) $im['image_url'])) {
                q('INSERT INTO edition_images (edition_id, image_url, sort_order) VALUES (?,?,?)', [(int) $im['product_id'], $im['image_url'], $sort]);
                $imgOk++;
                continue;
            }
            $bytes = null;
            if (!empty($im['image_path']) && is_file(APP_ROOT . '/uploads/products/' . $im['image_path'])) {
                $bytes = file_get_contents(APP_ROOT . '/uploads/products/' . $im['image_path']);
            } elseif (!empty($im['image_data'])) {
                $bytes = $im['image_data'];
            }
            if (!$bytes) { $imgSkip++; continue; }
            try {
                $rel = store_image_bytes($bytes);
                q('INSERT INTO edition_images (edition_id, image_path, sort_order) VALUES (?,?,?)', [(int) $im['product_id'], $rel, $sort]);
                $imgOk++;
            } catch (Throwable $e) {
                $imgSkip++;
            }
        }
        $say("Images: $imgOk moved to the master" . ($imgSkip ? ", $imgSkip skipped (belonged to deleted products or were unreadable)" : '') . '.');

        /* ---- orders ---- */
        $oc = cols('v1_orders');
        $legacy = 0;
        foreach (q_all('SELECT * FROM v1_orders ORDER BY id') as $o) {
            q('INSERT INTO orders (id, store_id, customer_id, delivery_name, delivery_phone, delivery_email, delivery_address, status, access_token, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?)', [
                (int) $o['id'], (int) $o['store_id'], isset($o['customer_id']) ? ($custMap[(int) $o['customer_id']] ?? null) : null,
                $o['customer_name'] ?: 'Customer', normalize_phone((string) $o['customer_phone']) ?: (string) $o['customer_phone'],
                $o['customer_email'] ?: null, $o['customer_address'] ?: '—', $o['status'] ?: 'pending',
                !empty($o['access_token']) ? $o['access_token'] : random_token(16), $o['created_at'] ?? date('Y-m-d H:i:s')]);
        }
        foreach (q_all('SELECT * FROM v1_order_items ORDER BY id') as $it) {
            $eid = (int) $it['product_id'];
            if (!q_val('SELECT 1 FROM book_editions WHERE id = ?', [$eid])) {
                // product deleted in v1: keep the sale with an archived legacy edition
                $eid = (int) q_val('SELECT e.id FROM book_editions e JOIN books b ON b.id = e.book_id WHERE e.is_archived = 1 AND b.title = ? AND e.mrp = ? LIMIT 1',
                                   [$it['product_name'], $it['price']]);
                if (!$eid) {
                    q('INSERT INTO books (title, description) VALUES (?, ?)', [$it['product_name'], 'Legacy record: this product was deleted before the v3 migration.']);
                    $bid = (int) db()->lastInsertId();
                    q('INSERT INTO book_editions (book_id, mrp, is_archived) VALUES (?, ?, 1)', [$bid, max(0, (float) $it['price'])]);
                    $eid = (int) db()->lastInsertId();
                    $legacy++;
                }
            }
            q('INSERT INTO order_items (order_id, edition_id, quantity, unit_mrp, unit_discount) VALUES (?,?,?,?,0)
               ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)',
              [(int) $it['order_id'], $eid, max(1, (int) $it['quantity']), max(0, (float) $it['price'])]);
        }
        $mismatch = (int) q_val('SELECT COUNT(*) FROM v1_orders vo WHERE ABS(vo.total_amount - (SELECT COALESCE(SUM(quantity*(unit_mrp-unit_discount)),0) FROM order_items oi WHERE oi.order_id = vo.id)) > 0.01');
        $say('Orders: ' . q_val('SELECT COUNT(*) FROM orders') . ', items: ' . q_val('SELECT COUNT(*) FROM order_items')
            . ($legacy ? ", $legacy archived legacy edition(s) created for deleted products" : '')
            . ". Totals now derived from items — $mismatch order(s) differ from the old stored total.");

        /* ---- v2 logs, if present ---- */
        foreach (['activity_logs', 'access_logs', 'page_views'] as $t) {
            if (table_exists("v1_$t")) {
                $common = array_values(array_intersect(cols("v1_$t"), cols($t)));
                $list = '`' . implode('`,`', $common) . '`';
                db()->exec("INSERT INTO `$t` ($list) SELECT $list FROM `v1_$t`");
            }
        }

        db()->commit();
        db()->exec('SET FOREIGN_KEY_CHECKS = 1');
        log_activity('system.migrate', 'Migrated database to v3 (book master)', null, null, ['log' => $log]);
        $say('Done. Check the site, then drop the v1_* tables when you are happy (see README).');
        $state = 'done';
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        $say('FAILED: ' . $e->getMessage() . ' — restore your backup before trying again.');
        if ($cli) exit(1);
    }
} elseif ($run && $state === 'done') {
    $say('This database is already on v3. Nothing to do.');
}

if ($cli) {
    if (!$run || !$log) echo "State: $state\n";
    exit(0);
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Migrate to v3</title><link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"></head>
<body class="auth-page"><main class="auth-card">
<h1>Database migration → v3</h1>
<?php if ($log): ?>
  <ul class="small"><?php foreach ($log as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if ($state === 'ready'): ?>
  <div class="alert alert-warning"><b>Back up your database first</b> (phpMyAdmin → Export). Old tables are renamed to <code>v1_*</code>, not deleted.</div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($_REQUEST['key'] ?? '') ?>">
    <label class="check"><input type="checkbox" name="confirm" value="1" required> I have a backup</label><br>
    <button class="btn btn-primary btn-block" type="submit">Run migration</button></form>
<?php elseif ($state === 'fresh'): ?>
  <p>This database is empty. Running will create the v3 tables.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($_REQUEST['key'] ?? '') ?>"><input type="hidden" name="confirm" value="1">
    <button class="btn btn-primary btn-block" type="submit">Create tables</button></form>
<?php else: ?>
  <div class="alert alert-success">Database is on v3. Remove the setup key from app/config.php.</div>
  <a class="btn btn-primary btn-block" href="<?= e(url('admin/login.php')) ?>">Go to admin sign in</a>
<?php endif; ?>
</main></body></html>
