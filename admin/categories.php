<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$errors = [];
$editing = in_int($_GET, 'edit') ? q_one('SELECT * FROM categories WHERE id = ?', [in_int($_GET, 'edit')]) : null;
$form = ['name' => $editing['name'] ?? '', 'description' => $editing['description'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = in_enum($_POST, 'action', ['save', 'delete'], '');
    if ($act === 'delete') {
        $c = q_one('SELECT * FROM categories WHERE id = ?', [in_int($_POST, 'id')]);
        if ($c) {
            $n = (int) q_val('SELECT COUNT(*) FROM book_categories WHERE category_id = ?', [(int) $c['id']]);
            q('DELETE FROM categories WHERE id = ?', [(int) $c['id']]);
            log_activity('category.delete', 'Deleted category "' . $c['name'] . '"' . ($n ? " (removed from $n books)" : ''), 'category', (int) $c['id']);
            flash('success', 'Category deleted.');
        }
        redirect('admin/categories.php');
    }
    $form = ['name' => in_str($_POST, 'name', 100), 'description' => in_str($_POST, 'description', 1000)];
    $id = in_int($_POST, 'id');
    if ($form['name'] === '') $errors['name'] = 'Enter a name.';
    elseif (q_val('SELECT 1 FROM categories WHERE name = ? AND id <> ?', [$form['name'], $id])) $errors['name'] = 'A category with this name already exists.';
    if (!$errors) {
        if ($id) {
            q('UPDATE categories SET name = ?, description = ? WHERE id = ?', [$form['name'], $form['description'] ?: null, $id]);
            log_activity('category.update', 'Renamed/updated category "' . $form['name'] . '"', 'category', $id);
        } else {
            q('INSERT INTO categories (name, description) VALUES (?, ?)', [$form['name'], $form['description'] ?: null]);
            log_activity('category.create', 'Added category "' . $form['name'] . '"', 'category', (int) db()->lastInsertId());
        }
        flash('success', 'Category saved.');
        redirect('admin/categories.php');
    }
}

$rows = q_all('SELECT c.*, (SELECT COUNT(*) FROM book_categories bc WHERE bc.category_id = c.id) AS n FROM categories c ORDER BY c.name');

$panel = 'admin';
$title = 'Categories';
$subtitle = count($rows) . ' categories shared by all stores';
$active = 'categories';
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="dash-grid">
  <section class="card">
    <ul class="list">
      <?php foreach ($rows as $c): ?>
        <li class="list-item">
          <div class="list-main">
            <span class="list-title"><?= e($c['name']) ?></span>
            <div class="list-meta"><a href="<?= e(url('admin/master.php', ['category' => $c['id']])) ?>"><?= (int) $c['n'] ?> book<?= (int) $c['n'] === 1 ? '' : 's' ?></a></div>
            <?php if ($c['description']): ?><p class="list-desc"><?= e($c['description']) ?></p><?php endif; ?>
          </div>
          <div class="list-actions">
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/categories.php', ['edit' => $c['id']])) ?>"><?= icon('edit') ?><span class="sr-only">Edit</span></a>
            <form method="post" data-confirm="Delete &quot;<?= e($c['name']) ?>&quot;?<?= (int) $c['n'] ? ' ' . (int) $c['n'] . ' book(s) will lose this category.' : '' ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash') ?><span class="sr-only">Delete</span></button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
      <?php if (!$rows): ?><li class="empty"><?= icon('tag') ?><h3>No categories yet</h3></li><?php endif; ?>
    </ul>
  </section>
  <form method="post" class="card form-card" novalidate id="cat-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
    <h2 class="card-title"><?= icon($editing ? 'edit' : 'plus') ?> <?= $editing ? 'Edit category' : 'New category' ?></h2>
    <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>"><label for="cn">Name</label>
      <input id="cn" name="name" type="text" maxlength="100" value="<?= e($form['name']) ?>" placeholder="e.g. Children’s books">
      <?= isset($errors['name']) ? '<p class="field-error">' . e($errors['name']) . '</p>' : '' ?></div>
    <div class="field"><label for="cd">Description <span class="muted">(optional)</span></label>
      <textarea id="cd" name="description" rows="2" maxlength="1000"><?= e($form['description']) ?></textarea></div>
    <div class="list-actions">
      <button class="btn btn-primary" type="submit"><?= icon('check') ?> Save</button>
      <?php if ($editing): ?><a class="btn btn-ghost" href="<?= e(url('admin/categories.php')) ?>">Cancel</a><?php endif; ?>
    </div>
  </form>
</div>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
