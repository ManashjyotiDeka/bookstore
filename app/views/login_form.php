<?php
/** Shared sign-in page for super admin & store admin. Expects $heading, $sub, $error, $username, $foot */
defined('APP_ROOT') || exit;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#14342b">
<meta name="robots" content="noindex,nofollow">
<title><?= e($heading) ?> · <?= e(config('app.name')) ?></title>
<link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="auth-page">
<main class="auth-card">
  <span class="brand-mark"><?= icon('book') ?></span>
  <h1><?= e($heading) ?></h1>
  <p class="muted"><?= e($sub) ?></p>
  <?php foreach (take_flashes() as $flashMsg): ?>
    <div class="alert alert-<?= e($flashMsg['type']) ?>"><?= e($flashMsg['msg']) ?></div>
  <?php endforeach; ?>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="on">
    <?= csrf_field() ?>
    <div class="field">
      <label for="u">Username</label>
      <input id="u" name="username" type="text" required autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="50" value="<?= e($username) ?>" autofocus>
    </div>
    <div class="field">
      <label for="p">Password</label>
      <input id="p" name="password" type="password" required autocomplete="current-password" maxlength="128">
    </div>
    <button class="btn btn-primary btn-block" type="submit">Sign in</button>
  </form>
  <p class="auth-foot muted"><?= $foot ?></p>
</main>
</body>
</html>
