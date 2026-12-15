<?php
/**
 * Storefront shell (top). Expects $title. Optional: $store (row), $back ([url,label]),
 * $metaDesc, $bodyClass.
 */
defined('APP_ROOT') || exit;
$hdrCustomer = auth_user('customer');
$storeCtx = $store ?? null;
$cartHref = $storeCtx ? url('public/cart.php', ['storeid' => $storeCtx['id']]) : url('public/cart.php');
$cartN = $storeCtx ? cart_count((int) $storeCtx['id']) : cart_total_count();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#14342b">
<title><?= e($title) ?> · <?= e(config('app.name')) ?></title>
<?php if (!empty($metaDesc)): ?><meta name="description" content="<?= e(excerpt($metaDesc, 155)) ?>"><?php endif; ?>
<link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="shop <?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="shop-header">
  <div class="shop-header-inner">
    <?php if (!empty($back)): ?>
      <a class="icon-btn" href="<?= e($back[0]) ?>" aria-label="<?= e($back[1]) ?>"><?= icon('back') ?></a>
    <?php endif; ?>
    <a class="shop-brand" href="<?= e($storeCtx ? url('public/store.php', ['storeid' => $storeCtx['id']]) : url('public/index.php')) ?>">
      <?php if ($storeCtx): ?>
        <span class="shop-brand-store"><?= e($storeCtx['name']) ?></span>
        <small>on <?= e(config('app.name')) ?></small>
      <?php else: ?>
        <span class="brand-mark"><?= icon('book') ?></span><b><?= e(config('app.name')) ?></b>
      <?php endif; ?>
    </a>
    <nav class="shop-actions" aria-label="Account and cart">
      <a class="icon-btn" href="<?= e(url($hdrCustomer ? 'public/account.php' : 'public/login.php')) ?>" aria-label="<?= $hdrCustomer ? 'My account' : 'Sign in' ?>"><?= icon('user') ?></a>
      <a class="icon-btn cart-btn" href="<?= e($cartHref) ?>" aria-label="Cart, <?= $cartN ?> item(s)">
        <?= icon('cart') ?><?php if ($cartN): ?><span class="cart-badge"><?= $cartN > 99 ? '99+' : $cartN ?></span><?php endif; ?>
      </a>
    </nav>
  </div>
</header>
<main id="main" class="shop-main">
<?php foreach (take_flashes() as $flashMsg): ?>
  <div class="alert alert-<?= e($flashMsg['type']) ?>" role="status"><?= e($flashMsg['msg']) ?></div>
<?php endforeach; ?>
