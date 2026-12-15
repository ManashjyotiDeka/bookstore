<?php
defined('APP_ROOT') || exit;

function pct_off(float $mrp, float $discount): int
{
    return $mrp > 0 ? (int) round($discount / $mrp * 100) : 0;
}

/** One book tile. $l is a listing_sql() row; $byline from book_contributors(). */
function render_book_card(array $l, ?string $cover, string $byline = '', bool $showStore = false): void
{
    $href = url('public/product.php', ['productid' => $l['listing_id']]);
    $stock = (int) $l['stock'];
    $disc = (float) $l['discount'];
    ?>
    <li class="book">
      <a class="book-cover" href="<?= e($href) ?>" tabindex="-1" aria-hidden="true">
        <img src="<?= e($cover ?? placeholder_cover()) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
        <?php if ($stock <= 0): ?><span class="book-flag badge badge-red">Sold out</span>
        <?php elseif ($disc > 0 && pct_off((float) $l['mrp'], $disc) >= 1): ?><span class="book-flag badge badge-green"><?= pct_off((float) $l['mrp'], min($disc, (float) $l['mrp'])) ?>% off</span>
        <?php elseif ($stock <= 3): ?><span class="book-flag badge badge-amber">Only <?= $stock ?> left</span><?php endif; ?>
      </a>
      <div class="book-body">
        <a class="book-title" href="<?= e($href) ?>"><?= e($l['title']) ?></a>
        <?php if ($byline !== ''): ?><span class="book-author"><?= e($byline) ?></span><?php endif; ?>
        <?php if ($ed = edition_line($l)): ?><span class="book-author"><?= e($ed) ?></span><?php endif; ?>
        <?php if ($showStore && !empty($l['store_name'])): ?><span class="book-author"><?= icon('store') ?> <?= e($l['store_name']) ?></span><?php endif; ?>
        <?php if (!empty($l['description'])): ?><p class="book-desc"><?= e(excerpt($l['description'], 160)) ?></p><?php endif; ?>
        <div class="book-foot">
          <span class="book-price"><?= e(money($l['price'])) ?><?php if ($disc > 0): ?><span class="price-old"><?= e(money($l['mrp'])) ?></span><?php endif; ?></span>
          <?php if ($stock > 0): ?>
            <form method="post" action="<?= e(url('public/cart.php', ['storeid' => $l['store_id']])) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="add"><input type="hidden" name="listing" value="<?= (int) $l['listing_id'] ?>">
              <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
              <button class="add-btn" type="submit" aria-label="Add <?= e($l['title']) ?> to cart"><?= icon('plus') ?></button>
            </form>
          <?php else: ?><span class="oos">Sold out</span><?php endif; ?>
        </div>
      </div>
    </li>
    <?php
}

/** Shared WHERE for listings a shopper may see. */
const PUBLIC_LISTING_WHERE = "l.status = 'active' AND e.is_archived = 0";
