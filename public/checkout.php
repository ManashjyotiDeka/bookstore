<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

$store = q_one("SELECT * FROM stores WHERE id = ? AND status = 'active'", [in_int($_GET, 'storeid')]);
if (!$store) abort(404, 'Store not available.');
$sid = (int) $store['id'];
$GLOBALS['__STORE_CONTEXT'] = $sid;
$self = url('public/checkout.php', ['storeid' => $sid]);

$lines = cart_lines($sid);
if (!$lines) {
    flash('info', 'Your cart is empty.');
    redirect(url('public/cart.php', ['storeid' => $sid]));
}
$total = array_sum(array_column($lines, 'subtotal'));

$customer = auth_user('customer');
if ($customer) {
    $cRow = q_one('SELECT * FROM customers WHERE id = ?', [(int) $customer['id']]);
    if (!$cRow || (int) $cRow['is_blocked']) {
        auth_logout('customer');
        $customer = null;
    }
}
$pending = $_SESSION['checkout'][$sid] ?? null;   // guest details awaiting OTP
$v = $pending ?? [
    'name'    => $cRow['name'] ?? '',
    'email'   => $cRow['email'] ?? '',
    'phone'   => $cRow['phone'] ?? '',
    'address' => $cRow['default_address'] ?? '',
];
$errors = [];
$step = ($customer || !$pending) ? 'details' : 'otp';

function checkout_read(): array
{
    return [
        'name'    => in_str($_POST, 'name', 150),
        'email'   => in_str($_POST, 'email', 150),
        'phone'   => normalize_phone(in_str($_POST, 'phone', 20)),
        'phone_raw' => in_str($_POST, 'phone', 20),
        'address' => in_str($_POST, 'address', 1000),
    ];
}
function checkout_validate(array $v, bool $needPhone): array
{
    $e = [];
    if (mb_strlen($v['name']) < 2) $e['name'] = 'Enter your full name.';
    if ($needPhone && $v['phone'] === '') $e['phone'] = 'Enter a valid 10-digit Indian mobile number.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $e['email'] = 'Enter a valid email or leave it blank.';
    if (mb_strlen($v['address']) < 8) $e['address'] = 'Enter your full delivery address with landmark and PIN code.';
    return $e;
}
function checkout_finish(int $sid, int $customerId, array $v): void
{
    $res = place_order($sid, $customerId, $v);
    if (!$res['ok']) {
        flash('error', $res['error']);
        redirect(url('public/cart.php', ['storeid' => $sid]));
    }
    // remember details for next time
    q('UPDATE customers SET name = COALESCE(NULLIF(?, ""), name), email = COALESCE(NULLIF(?, ""), email), default_address = ? WHERE id = ?',
      [$v['name'], $v['email'], $v['address'], $customerId]);
    $_SESSION['auth']['customer']['name'] = $v['name'];
    unset($_SESSION['checkout'][$sid]);
    redirect(url('public/order.php', ['t' => $res['token'], 'new' => 1]));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = in_enum($_POST, 'action', ['place', 'send_otp', 'verify', 'resend', 'edit'], '');

    if ($act === 'place' && $customer) {
        $v = checkout_read();
        $v['phone'] = $cRow['phone'];
        $errors = checkout_validate($v, false);
        if (!$errors) checkout_finish($sid, (int) $customer['id'], $v);
    } elseif ($act === 'send_otp' && !$customer) {
        $v = checkout_read();
        $errors = checkout_validate($v, true);
        if (!$errors) {
            $r = otp_send($v['phone']);
            if ($r['ok']) {
                unset($v['phone_raw']);
                $_SESSION['checkout'][$sid] = $v;
                flash('success', 'We sent a 6-digit code to ' . mask_phone($v['phone']) . '.');
                redirect($self);
            }
            $errors['phone'] = $r['error'];
        }
        $v['phone'] = $v['phone'] ?: $v['phone_raw'];
    } elseif ($act === 'verify' && !$customer && $pending) {
        $code = in_str($_POST, 'otp', 10);
        if (!rate_hit('otp-verify:' . client_ip(), 20, 900)) {
            flash('error', 'Too many attempts. Please wait 15 minutes.');
        } elseif (otp_verify($pending['phone'], $code)) {
            $c = customer_sign_in($pending['phone'], $pending);
            if (!$c) {
                unset($_SESSION['checkout'][$sid]);
                flash('error', 'This number can’t place orders. Please contact the store.');
                redirect($self);
            }
            checkout_finish($sid, (int) $c['id'], $pending);
        } else {
            flash('error', 'That code is wrong or has expired. Check the SMS or request a new code.');
        }
        redirect($self);
    } elseif ($act === 'resend' && $pending) {
        $r = otp_send($pending['phone']);
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'A new code is on its way.' : $r['error']);
        redirect($self);
    } elseif ($act === 'edit') {
        unset($_SESSION['checkout'][$sid]);
        redirect($self);
    }
}

$resendIn = 0;
if ($step === 'otp') {
    $last = q_val('SELECT created_at FROM customer_otps WHERE phone = ? ORDER BY id DESC LIMIT 1', [$pending['phone']]);
    $resendIn = $last ? max(0, OTP_RESEND_SEC - (time() - strtotime($last))) : 0;
}
$err = fn($k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
$cls = fn($k) => isset($errors[$k]) ? ' has-error' : '';

$title = 'Checkout';
$back = [url('public/cart.php', ['storeid' => $sid]), 'Back to cart'];
require APP_ROOT . '/app/views/public_top.php';
?>
<h1 class="section-title">Checkout <small><?= e($store['name']) ?></small></h1>
<div class="steps"><span class="is-on"><?= icon('check') ?> Cart</span>›<span class="is-on">Details</span>›<span class="<?= $step === 'otp' ? 'is-on' : '' ?>">Verify</span>›<span>Done</span></div>
<div class="two-pane">
  <section class="card card-pad">
  <?php if ($step === 'otp'): ?>
    <h2 class="card-title"><?= icon('phone') ?> Verify your number</h2>
    <p>Enter the 6-digit code sent to <b><?= e(mask_phone($pending['phone'])) ?></b>. It’s valid for 10 minutes.</p>
    <form method="post" class="stack" autocomplete="one-time-code">
      <?= csrf_field() ?><input type="hidden" name="action" value="verify">
      <div class="field"><label for="otp">Verification code</label>
        <input id="otp" class="otp-input" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus></div>
      <button class="btn btn-primary btn-block" type="submit">Verify &amp; place order · <?= e(money($total)) ?></button>
    </form>
    <div class="list-actions">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><button class="btn btn-ghost btn-sm" type="submit" data-countdown="<?= (int) $resendIn ?>">Resend code</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><button class="btn btn-ghost btn-sm" type="submit">Change details</button></form>
    </div>
    <dl class="kv small mb"><dt>Name</dt><dd><?= e($pending['name']) ?></dd><dt>Deliver to</dt><dd><?= nl2br(e($pending['address'])) ?></dd></dl>
  <?php else: ?>
    <h2 class="card-title"><?= icon('pin') ?> Delivery details</h2>
    <?php if (!$customer): ?><p class="small muted">Have an account? <a href="<?= e(url('public/login.php', ['next' => $self])) ?>">Sign in</a> to skip the SMS code. New here? We’ll verify your phone with a one-time code.</p><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="<?= $customer ? 'place' : 'send_otp' ?>">
      <div class="field<?= $cls('name') ?>"><label for="n">Full name <span class="req">*</span></label>
        <input id="n" name="name" type="text" autocomplete="name" maxlength="150" required value="<?= e($v['name']) ?>"><?= $err('name') ?></div>
      <div class="field<?= $cls('phone') ?>"><label for="ph">Mobile number <span class="req">*</span></label>
        <?php if ($customer): ?>
          <input id="ph" type="tel" value="<?= e($cRow['phone']) ?>" disabled><p class="hint">Signed in as this number · <a href="<?= e(url('public/account.php')) ?>">not you?</a></p>
        <?php else: ?>
          <input id="ph" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="14" placeholder="10-digit mobile" required value="<?= e($v['phone']) ?>"><?= $err('phone') ?>
        <?php endif; ?></div>
      <div class="field<?= $cls('email') ?>"><label for="em">Email <span class="muted">(optional)</span></label>
        <input id="em" name="email" type="email" autocomplete="email" maxlength="150" value="<?= e($v['email']) ?>"><?= $err('email') ?></div>
      <div class="field<?= $cls('address') ?>"><label for="ad">Delivery address <span class="req">*</span></label>
        <textarea id="ad" name="address" rows="3" autocomplete="street-address" maxlength="1000" required placeholder="House, street, area, landmark, PIN code"><?= e($v['address']) ?></textarea><?= $err('address') ?></div>
      <button class="btn btn-primary btn-block" type="submit"><?= $customer ? 'Place order · ' . e(money($total)) : 'Send verification code' ?></button>
    </form>
  <?php endif; ?>
  </section>

  <aside class="card card-pad sticky-side">
    <h2 class="card-title"><?= icon('cart') ?> Order summary</h2>
    <ul class="lines">
      <?php foreach ($lines as $l): ?>
        <li class="line"><div class="line-main"><b class="small break"><?= e($l['title']) ?></b><div class="small muted"><?= (int) $l['qty'] ?> × <?= e(money($l['price'])) ?></div></div><span class="small"><?= e(money($l['subtotal'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <div class="summary-row summary-total"><span>Total</span><span><?= e(money($total)) ?></span></div>
  </aside>
</div>
<?php require APP_ROOT . '/app/views/public_bottom.php';
