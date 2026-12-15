<?php
/**
 * Master book form. Variables come from book_form_page.php.
 */
defined('APP_ROOT') || exit;
$maxImages = (int) config('uploads.max_images', 5);
$fileLimit = min((int) config('uploads.max_mb', 5) * 1048576, ini_bytes('upload_max_filesize') ?: PHP_INT_MAX);
$maxMb = round($fileLimit / 1048576, 1);
$slots = max(0, $maxImages - count($images));
$err = fn(string $k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
$cls = fn(string $k) => isset($errors[$k]) ? ' has-error' : '';
$langName = '';
foreach ($languages as $l) if ($l['code'] === $w['language_code']) $langName = $l['name'];
$catNames = array_column(array_filter($categories, fn($c) => in_array((int) $c['id'], $w['categories'], true)), 'name');
$isNewBook = !$book;
?>
<?php if ($edition && (int) $edition['is_archived']): ?>
  <div class="alert alert-warning">This edition is <b>archived</b>: hidden from the master and all shops because it has past orders. Restore it from Book master → Archived.</div>
<?php endif; ?>
<?php if ($duplicate): ?>
  <div class="alert alert-warning">This ISBN is already in the master. <a href="<?= e(url($base . 'book_form.php', ['edition' => $duplicate])) ?>">Open the existing book</a><?= $isAdmin ? '' : ' and tap <b>Sell this in my store</b>' ?> instead of adding a copy.</div>
<?php endif; ?>

<?php foreach ($editEdition ? $images : [] as $img): ?>
  <form method="post" id="img-<?= (int) $img['id'] ?>-del" data-confirm="Remove this image?" hidden>
    <?= csrf_field() ?><input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>"><input type="hidden" name="image_action" value="delete">
  </form>
  <form method="post" id="img-<?= (int) $img['id'] ?>-cover" hidden>
    <?= csrf_field() ?><input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>"><input type="hidden" name="image_action" value="cover">
  </form>
<?php endforeach; ?>

<div class="dash-grid">
<form method="post" enctype="multipart/form-data" class="product-form" id="book-form" novalidate
      data-max-images="<?= $maxImages ?>" data-existing="<?= count($images) ?>" data-file-limit="<?= (int) $fileLimit ?>"
      data-post-limit="<?= ini_bytes('post_max_size') ?>" data-search-url="<?= e(url($base . 'master_search.php')) ?>"
      data-edition="<?= (int) ($edition['id'] ?? 0) ?>">
  <?= csrf_field() ?>
  <div class="alert alert-error" data-form-error hidden></div>

  <!-- ============ THE WORK ============ -->
  <section class="card form-card">
    <h2 class="card-title"><?= icon('book') ?> The book <small class="muted">same for every edition</small></h2>
    <?php if (!$editWork): ?>
      <p class="hint mb">Added by <b><?= e(owner_label($bookOwner, $book['owner_store_name'] ?? null)) ?></b>. Only that store or the system admin can change these details.</p>
      <dl class="kv">
        <dt>Title</dt><dd><b><?= e($w['title']) ?></b><?= $w['subtitle'] ? '<br><span class="muted">' . e($w['subtitle']) . '</span>' : '' ?></dd>
        <dt>By</dt><dd><?= e(byline($people) ?: '—') ?></dd>
        <dt>Language</dt><dd><?= e($langName ?: '—') ?></dd>
        <dt>Categories</dt><dd><?= e($catNames ? implode(', ', $catNames) : '—') ?></dd>
        <dt>Description</dt><dd><?= $w['description'] ? nl2br(e($w['description'])) : '—' ?></dd>
      </dl>
    <?php else: ?>
      <?php if ($book && !$isNewBook): ?><p class="hint mb">Added by <b><?= e(owner_label($bookOwner, $book['owner_store_name'] ?? null)) ?></b>. Changes here apply to every edition and every store.</p><?php endif; ?>
      <div class="field<?= $cls('title') ?>">
        <label for="f-title">Title <span class="req">*</span></label>
        <input id="f-title" name="title" type="text" maxlength="255" required value="<?= e($w['title']) ?>" autocomplete="off" placeholder="e.g. Deo Langkhui" data-dup-check>
        <?= $err('title') ?>
        <?php if ($isNewBook): ?><div class="dup-box" data-dup-box hidden></div><?php endif; ?>
      </div>
      <div class="field"><label for="f-sub">Subtitle</label><input id="f-sub" name="subtitle" type="text" maxlength="255" value="<?= e($w['subtitle']) ?>"></div>

      <fieldset class="field<?= $cls('contributor_name') ?>">
        <legend>Author(s) <span class="req">*</span></legend>
        <div class="contrib-rows" data-contrib-rows>
          <?php foreach ($w['contributors'] as $c): ?>
            <div class="contrib-row">
              <input type="text" name="contributor_name[]" maxlength="150" list="dl-contributors" value="<?= e($c['name']) ?>" placeholder="Full name" aria-label="Name">
              <select name="contributor_role[]" aria-label="Role">
                <?php foreach (contributor_roles() as $k => $l): ?><option value="<?= $k ?>" <?= $c['role'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
              </select>
              <button type="button" class="chip-btn chip-danger" data-contrib-remove aria-label="Remove">✕</button>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" data-contrib-add><?= icon('plus') ?> Add another person</button>
        <?= $err('contributor_name') ?>
        <datalist id="dl-contributors"><?php foreach ($contributorNames as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
      </fieldset>

      <div class="grid-2">
        <div class="field<?= $cls('language_code') ?>"><label for="f-lang">Language</label>
          <select id="f-lang" name="language_code"><option value="">—</option>
            <?php foreach ($languages as $l): ?><option value="<?= e($l['code']) ?>" <?= $w['language_code'] === $l['code'] ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
          </select><?= $err('language_code') ?></div>
      </div>
      <fieldset class="field">
        <legend>Categories</legend>
        <div class="check-chips">
          <?php foreach ($categories as $c): ?>
            <label><input type="checkbox" name="categories[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $w['categories'], true) ? 'checked' : '' ?>><span><?= e($c['name']) ?></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="field"><label for="f-desc">Description</label>
        <textarea id="f-desc" name="description" rows="6" maxlength="20000" placeholder="What the book is about. Shown on every store’s page."><?= e($w['description']) ?></textarea></div>
    <?php endif; ?>
  </section>

  <!-- ============ THE EDITION ============ -->
  <section class="card form-card">
    <h2 class="card-title"><?= icon('tag') ?> <?= $edition ? 'This edition' : 'Edition details' ?></h2>
    <?php if (!$editEdition): ?>
      <p class="hint mb">Added by <b><?= e(owner_label($edOwner, $edition['owner_store_name'] ?? null)) ?></b>. Spotted a mistake? Ask them or the system admin to fix it.</p>
      <dl class="kv">
        <dt>ISBN</dt><dd class="mono"><?= e(isbn_display($edition['isbn13']) ?: '—') ?></dd>
        <dt>Edition</dt><dd><?= e($ed['edition_label'] ?: '—') ?></dd>
        <dt>Publisher</dt><dd><?= e($ed['publisher'] ?: '—') ?></dd>
        <dt>Year</dt><dd><?= e((string) ($ed['publication_year'] ?: '—')) ?></dd>
        <dt>MRP</dt><dd><b><?= e(money($ed['mrp'])) ?></b></dd>
        <dt>Pages / binding</dt><dd><?= e(trim(($ed['pages'] ? $ed['pages'] . ' pages' : '') . ' ' . (bindings()[$ed['binding']] ?? '')) ?: '—') ?></dd>
        <?php if ($ed['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($ed['notes'])) ?></dd><?php endif; ?>
      </dl>
      <?php if ($images): ?><ul class="img-grid mb"><?php foreach ($images as $img): ?><li class="img-tile"><img src="<?= e(image_src($img)) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"></li><?php endforeach; ?></ul><?php endif; ?>
    <?php else: ?>
      <div class="grid-2">
        <div class="field<?= $cls('isbn') ?>"><label for="f-isbn">ISBN</label>
          <input id="f-isbn" name="isbn" type="text" inputmode="numeric" maxlength="20" value="<?= e($ed['isbn']) ?>" placeholder="978… (10 or 13 digits)" data-dup-check autocomplete="off">
          <?= $err('isbn') ?><p class="hint">Leave blank for books without an ISBN.</p></div>
        <div class="field"><label for="f-edl">Edition</label>
          <input id="f-edl" name="edition_label" type="text" maxlength="60" value="<?= e($ed['edition_label']) ?>" placeholder="e.g. 3rd, Revised, Centenary"></div>
      </div>
      <div class="grid-2">
        <div class="field"><label for="f-pub">Publisher</label>
          <input id="f-pub" name="publisher" type="text" maxlength="150" list="dl-publishers" value="<?= e($ed['publisher']) ?>" placeholder="Start typing…">
          <datalist id="dl-publishers"><?php foreach ($publishers as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist></div>
        <div class="field<?= $cls('publication_year') ?>"><label for="f-year">Publishing year</label>
          <input id="f-year" name="publication_year" type="text" inputmode="numeric" maxlength="4" value="<?= e((string) $ed['publication_year']) ?>" placeholder="<?= date('Y') ?>"><?= $err('publication_year') ?></div>
      </div>
      <div class="grid-2">
        <div class="field<?= $cls('mrp') ?>"><label for="f-mrp">MRP (₹) <span class="req">*</span></label>
          <div class="input-prefix"><span>₹</span><input id="f-mrp" name="mrp" type="text" inputmode="decimal" required value="<?= e((string) $ed['mrp']) ?>" placeholder="Printed price"></div><?= $err('mrp') ?></div>
        <div class="field<?= $cls('pages') ?>"><label for="f-pages">Pages</label>
          <input id="f-pages" name="pages" type="text" inputmode="numeric" maxlength="5" value="<?= e((string) $ed['pages']) ?>"><?= $err('pages') ?></div>
      </div>
      <fieldset class="field"><legend>Binding</legend>
        <div class="segmented">
          <?php foreach (['' => 'Not set'] + bindings() as $k => $l): ?>
            <label><input type="radio" name="binding" value="<?= e($k) ?>" <?= (string) $ed['binding'] === (string) $k ? 'checked' : '' ?>><span><?= e($l) ?></span></label>
          <?php endforeach; ?>
        </div></fieldset>
      <div class="field"><label for="f-notes">Edition notes</label>
        <textarea id="f-notes" name="notes" rows="2" maxlength="5000" placeholder="Anything special about this edition (illustrated, abridged, with CD…)"><?= e($ed['notes']) ?></textarea></div>
    <?php endif; ?>
  </section>

  <?php if ($editEdition): ?>
  <!-- ============ IMAGES ============ -->
  <section class="card form-card">
    <h2 class="card-title"><?= icon('image') ?> Images <small class="muted" data-slot-label><?= count($images) ?>/<?= $maxImages ?> used</small></h2>
    <?php if ($images): ?>
      <ul class="img-grid">
        <?php foreach ($images as $i => $img): ?>
          <li class="img-tile">
            <img src="<?= e(image_src($img)) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
            <?php if ($i === 0): ?><span class="img-flag">Cover</span><?php endif; ?>
            <span class="img-src-tag"><?= !empty($img['image_url']) ? 'Link' : 'Upload' ?></span>
            <div class="img-tools">
              <?php if ($i !== 0): ?><button type="submit" form="img-<?= (int) $img['id'] ?>-cover" class="chip-btn" title="Use as cover"><?= icon('star') ?><span class="sr-only">Make cover</span></button><?php endif; ?>
              <button type="submit" form="img-<?= (int) $img['id'] ?>-del" class="chip-btn chip-danger" title="Remove image"><?= icon('trash') ?><span class="sr-only">Remove</span></button>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="upload-zone<?= $slots ? '' : ' is-full' ?>" data-dropzone>
      <input type="file" id="f-images" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple class="upload-input" <?= $slots ? '' : 'disabled' ?>>
      <label for="f-images" class="upload-label"><?= icon('upload', 'icon icon-lg') ?><b>Tap to choose photos</b>
        <span class="muted">or drag them here · JPG, PNG, WebP, GIF · up to <?= $maxMb ?> MB each</span></label>
    </div>
    <ul class="upload-list" data-upload-list aria-live="polite"></ul>
    <div class="url-block">
      <p class="field-label"><?= icon('link') ?> Or paste image links</p>
      <div class="url-rows" data-url-rows>
        <div class="url-row"><input type="url" name="image_urls[]" inputmode="url" placeholder="https://example.com/cover.jpg" maxlength="2048" <?= $slots ? '' : 'disabled' ?>><span class="url-thumb" aria-hidden="true"></span></div>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" data-add-url <?= $slots ? '' : 'disabled' ?>><?= icon('plus') ?> Add another link</button>
      <p class="hint">Direct links to an image file. Max <?= $maxImages ?> images per edition.</p>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!$isAdmin && !$edition): ?>
  <!-- ============ SELL IT NOW (store admins) ============ -->
  <section class="card form-card">
    <h2 class="card-title"><?= icon('cart') ?> Sell it in my store</h2>
    <label class="check mb"><input type="checkbox" name="list_now" value="1" <?= ($values['list_now'] ?? true) ? 'checked' : '' ?>> Put this book on my shelf right away</label>
    <div class="grid-2">
      <div class="field<?= $cls('discount') ?>"><label for="f-disc">My discount (₹ off MRP)</label>
        <div class="input-prefix"><span>₹</span><input id="f-disc" name="discount" type="text" inputmode="decimal" value="<?= e($values['discount'] ?? '0') ?>"></div><?= $err('discount') ?></div>
      <div class="field<?= $cls('stock') ?>"><label for="f-stock">Copies in stock</label>
        <input id="f-stock" name="stock" type="text" inputmode="numeric" value="<?= e($values['stock'] ?? '') ?>" placeholder="0"><?= $err('stock') ?></div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($editWork || $editEdition): ?>
  <div class="save-bar">
    <div class="progress" data-progress hidden>
      <div class="progress-track"><div class="progress-fill" data-progress-fill></div></div>
      <p class="progress-text" data-progress-text>Uploading…</p>
    </div>
    <div class="save-bar-actions">
      <a class="btn btn-ghost" href="<?= e($listUrl) ?>">Cancel</a>
      <button type="submit" class="btn btn-primary" data-save-btn><?= icon('check') ?> <?= $edition ? 'Save changes' : ($book ? 'Add edition' : 'Add to master') ?></button>
    </div>
  </div>
  <?php endif; ?>
</form>

<aside class="stack">
  <?php if ($edition): ?>
    <section class="card">
      <div class="card-head"><h2>Who sells this edition</h2></div>
      <?php if (!$sellers): ?><p class="card-pad muted small">No store is selling it yet.</p><?php else: ?>
      <ul class="list"><?php foreach ($sellers as $s): ?>
        <li class="list-item"><div class="list-main"><span class="list-title small"><?= e($s['store_name']) ?></span>
          <div class="list-meta"><span><?= (int) $s['stock'] ?> in stock</span><?php if ((float) $s['discount'] > 0): ?><span><?= e(money($s['discount'])) ?> off</span><?php endif; ?></div></div>
          <div class="list-side"><b><?= e(money($s['price'])) ?></b></div></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </section>
  <?php endif; ?>
  <?php if ($book): ?>
    <section class="card">
      <div class="card-head"><h2>Other editions</h2><a class="small" href="<?= e(url($base . 'book_form.php', ['book' => $book['id']])) ?>">+ Add edition</a></div>
      <?php if (!$siblings): ?><p class="card-pad muted small">This is the only edition in the master.</p><?php else: ?>
      <ul class="list"><?php foreach ($siblings as $s): ?>
        <li class="list-item"><div class="list-main"><a class="list-title small" href="<?= e(url($base . 'book_form.php', ['edition' => $s['id']])) ?>"><?= e(edition_line($s) ?: 'Edition #' . $s['id']) ?></a>
          <div class="list-meta"><?php if ($s['isbn13']): ?><span class="mono"><?= e(isbn_display($s['isbn13'])) ?></span><?php endif; ?></div></div>
          <div class="list-side"><b><?= e(money($s['mrp'])) ?></b></div></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </section>
  <?php endif; ?>
  <section class="card card-pad">
    <h2 class="card-title"><?= icon('shield') ?> Master rules</h2>
    <ul class="small rules">
      <li>One record per edition, shared by all stores.</li>
      <li>A store can edit only the books and editions it added.</li>
      <li>Each store sets its own discount and stock — the master MRP stays the same for everyone.</li>
      <li>Only the system admin can delete from the master.</li>
    </ul>
  </section>
</aside>
</div>
<script src="<?= e(asset('js/book-form.js')) ?>" defer></script>
