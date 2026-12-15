<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

$next = safe_next(in_str($_GET, 'next', 500), 'public/account.php');
if (auth_user('customer')) redirect($next);

$self = url('public/login.php', ['next' => in_str($_GET, 'next', 500)]);
$phone = $_SESSION['login_phone'] ?? '';
$error = '';
$typed = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = in_enum($_POST, 'action', ['send', 'verify', 'reset'], '');
    if ($act === 'send') {
        $typed = in_str($_POST, 'phone', 20);
        $p = normalize_phone($typed);
        if ($p === '') {
            $error = 'Enter a valid 10-digit Indian mobile number.';
        } else {
            $r = otp_send($p);
            if ($r['ok']) {
                $_SESSION['login_phone'] = $p;
                flash('success', 'Code sent to ' . mask_phone($p) . '.');
                redirect($self);
            }
            $error = $r['error'];
        }
    } elseif ($act === 'verify' && $phone) {
        if (!rate_hit('otp-verify:' . client_ip(), 20, 900)) {
            $error = 'Too many attempts. Please wait 15 minutes.';
        } elseif (otp_verify($phone, in_str($_POST, 'otp', 10))) {
            unset($_SESSION['login_phone']);
            if (customer_sign_in($phone)) {
                flash('success', 'You’re signed in.');
                redirect($next);
            }
            $error = 'This account is not available. Please contact the store.';
        } else {
            $error = 'That code is wrong or has expired.';
        }
    } elseif ($act === 'reset') {
        unset($_SESSION['login_phone']);
        redirect($self);
    }
    $phone = $_SESSION['login_phone'] ?? '';
}
$resendIn = 0;
if ($phone) {
    $last = q_val('SELECT created_at FROM customer_otps WHERE phone = ? ORDER BY id DESC LIMIT 1', [$phone]);
    $resendIn = $last ? max(0, OTP_RESEND_SEC - (time() - strtotime($last))) : 0;
}

$title = 'Sign in';
$back = [url('public/index.php'), 'Home'];
require APP_ROOT . '/app/views/public_top.php';
?>
<section class="card card-pad auth-inline">
  <h1 class="section-title">Sign in with your phone</h1>
  <p class="muted">No password needed — we’ll text you a one-time code. You’ll see all your orders from every store.</p>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!$phone): ?>
    <form method="post" class="stack" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="send">
      <div class="field"><label for="ph">Mobile number</label>
        <input id="ph" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="14" placeholder="10-digit mobile number" value="<?= e($typed) ?>" required autofocus></div>
      <button class="btn btn-primary btn-block" type="submit">Send code</button>
    </form>
  <?php else: ?>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="verify">
      <div class="field"><label for="otp">Code sent to <?= e(mask_phone($phone)) ?></label>
        <input id="otp" class="otp-input" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus></div>
      <button class="btn btn-primary btn-block" type="submit">Verify &amp; sign in</button>
    </form>
    <div class="list-actions">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="phone" value="<?= e($phone) ?>">
        <button class="btn btn-ghost btn-sm" type="submit" data-countdown="<?= (int) $resendIn ?>">Resend code</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><button class="btn btn-ghost btn-sm" type="submit">Use another number</button></form>
    </div>
  <?php endif; ?>
</section>
<?php require APP_ROOT . '/app/views/public_bottom.php';
