<?php
/**
 * Admin / store-admin page shell (top half).
 * Expects: $panel ('admin'|'store_admin'), $user, $title, $active
 * Optional: $subtitle, $actions (trusted HTML), $back ([url, label])
 */
defined('APP_ROOT') || exit;

$isAdmin = $panel === 'admin';
$base = $isAdmin ? 'admin/' : 'store-admin/';
$nav = $isAdmin ? [
    'dashboard'  => ['Dashboard', 'home', 'dashboard.php', true],
    'master'     => ['Book master', 'book', 'master.php', true],
    'shelves'    => ['Store shelves', 'box', 'shelves.php', false],
    'orders'     => ['Orders', 'orders', 'orders.php', true],
    'stores'     => ['Stores', 'store', 'stores.php', false],
    'categories' => ['Categories', 'tag', 'categories.php', false],
    'customers'  => ['Customers', 'users', 'customers.php', false],
    'activity'   => ['Activity', 'activity', 'activity.php', false],
    'access'     => ['Access logs', 'shield', 'access_logs.php', false],
    'visits'     => ['Page visits', 'eye', 'page_views.php', false],
    'account'    => ['My account', 'key', 'account.php', false],
] : [
    'dashboard' => ['Dashboard', 'home', 'dashboard.php', true],
    'shelf'     => ['My shelf', 'box', 'shelf.php', true],
    'master'    => ['Book master', 'book', 'master.php', true],
    'orders'    => ['Orders', 'orders', 'orders.php', true],
    'activity'  => ['Activity', 'activity', 'activity.php', false],
    'account'   => ['My account', 'key', 'account.php', false],
];
$panelName = $isAdmin ? 'Super Admin' : ($user['store_name'] ?? 'Store');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#14342b">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · <?= e($panelName) ?></title>
<link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="panel panel-<?= e($panel) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="panel-topbar">
  <button class="icon-btn only-sm" type="button" data-drawer-open aria-label="Open menu" aria-controls="panel-drawer"><?= icon('menu') ?></button>
  <a class="panel-brand" href="<?= e(url($base . 'dashboard.php')) ?>">
    <span class="brand-mark"><?= icon('book') ?></span>
    <span class="brand-text"><b><?= e(config('app.name')) ?></b><small><?= e($panelName) ?></small></span>
  </a>
  <div class="topbar-user">
    <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'] ?: $user['username'], 0, 1))) ?></span>
    <span class="hide-sm"><?= e($user['name'] ?: $user['username']) ?></span>
  </div>
</header>

<div class="drawer-scrim" data-drawer-close hidden></div>
<aside class="panel-sidebar" id="panel-drawer" aria-label="Main menu">
  <div class="drawer-head only-sm">
    <b><?= e($panelName) ?></b>
    <button class="icon-btn" type="button" data-drawer-close aria-label="Close menu"><?= icon('x') ?></button>
  </div>
  <nav class="side-nav">
    <?php foreach ($nav as $key => [$label, $ic, $href]): ?>
      <a class="side-link<?= $active === $key ? ' is-active' : '' ?>" href="<?= e(url($base . $href)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
        <?= icon($ic) ?><span><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <form method="post" action="<?= e(url($base . 'logout.php')) ?>" class="side-logout">
    <?= csrf_field() ?>
    <button type="submit" class="side-link"><?= icon('logout') ?><span>Sign out</span></button>
  </form>
  <?php if (!$isAdmin): ?>
    <a class="side-link side-ext" href="<?= e(url('public/store.php', ['storeid' => $user['store_id']])) ?>" target="_blank" rel="noopener"><?= icon('external') ?><span>View my shop</span></a>
  <?php endif; ?>
</aside>

<main class="panel-main" id="main">
  <div class="page-head">
    <div class="page-head-text">
      <?php if (!empty($back)): ?>
        <a class="back-link" href="<?= e($back[0]) ?>"><?= icon('back') ?><?= e($back[1]) ?></a>
      <?php endif; ?>
      <h1><?= e($title) ?></h1>
      <?php if (!empty($subtitle)): ?><p class="page-sub"><?= e($subtitle) ?></p><?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
  </div>

  <?php foreach (take_flashes() as $flashMsg): ?>
    <div class="alert alert-<?= e($flashMsg['type']) ?>" role="status"><?= e($flashMsg['msg']) ?></div>
  <?php endforeach; ?>
