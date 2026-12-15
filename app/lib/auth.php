<?php
defined('APP_ROOT') || exit;

/*
 * Three independent identities can live in one session:
 *   $_SESSION['auth']['admin']        super admin
 *   $_SESSION['auth']['store_admin']  store admin (+ store_id)
 *   $_SESSION['auth']['customer']     shopper (OTP login)
 */

const ROLE_TABLES = ['admin' => 'admins', 'store_admin' => 'store_admins'];

function idle_limit(string $role): int
{
    return $role === 'customer'
        ? 60 * (int) config('session.customer_idle_minutes', 10080)
        : 60 * (int) config('session.admin_idle_minutes', 30);
}

/** Logged-in user for a role (enforces idle timeout), or null. */
function auth_user(string $role): ?array
{
    $u = $_SESSION['auth'][$role] ?? null;
    if (!$u) {
        return null;
    }
    if (time() - (int) ($u['last'] ?? 0) > idle_limit($role)) {
        log_access($role, (int) $u['id'], $u['username'] ?? ($u['phone'] ?? null), 'session_expired', true, 'Idle timeout');
        unset($_SESSION['auth'][$role]);
        return null;
    }
    $_SESSION['auth'][$role]['last'] = time();
    return $_SESSION['auth'][$role];
}

function auth_login(string $role, array $data): void
{
    session_regenerate_id(true);
    $_SESSION['__rotated'] = time();
    $data['at'] = $data['last'] = time();
    $_SESSION['auth'][$role] = $data;
}

function auth_logout(string $role): void
{
    $u = $_SESSION['auth'][$role] ?? null;
    if ($u) {
        log_access($role, (int) $u['id'], $u['username'] ?? ($u['phone'] ?? null), 'logout', true);
    }
    unset($_SESSION['auth'][$role]);
    if (empty($_SESSION['auth'])) {
        unset($_SESSION['cart_checkout']);
    }
    session_regenerate_id(true);
}

/** Actor for the current area — used by the loggers. */
function current_actor_type(): string
{
    $area = $GLOBALS['__AREA'] ?? 'public';
    if ($area === 'admin' && !empty($_SESSION['auth']['admin'])) return 'admin';
    if ($area === 'store_admin' && !empty($_SESSION['auth']['store_admin'])) return 'store_admin';
    if (!empty($_SESSION['auth']['customer']) && $area === 'public') return 'customer';
    return 'guest';
}

function current_actor_id(): ?int
{
    $t = current_actor_type();
    return $t === 'guest' ? null : (int) ($_SESSION['auth'][$t]['id'] ?? 0);
}

function current_actor_name(): ?string
{
    $t = current_actor_type();
    if ($t === 'guest') return null;
    $u = $_SESSION['auth'][$t];
    return $u['name'] ?: ($u['username'] ?? ($u['phone'] ?? null));
}

function current_store_id(): ?int
{
    if (($GLOBALS['__AREA'] ?? '') === 'store_admin' && !empty($_SESSION['auth']['store_admin'])) {
        return (int) $_SESSION['auth']['store_admin']['store_id'];
    }
    return $GLOBALS['__STORE_CONTEXT'] ?? null;
}

/* ----------------------------------------------------------------------
 *  Guards — call at the top of every protected page
 * -------------------------------------------------------------------- */

function require_admin(): array
{
    $u = auth_user('admin');
    if ($u) {
        // Re-check the account on every request so deactivation is immediate.
        $row = q_one('SELECT id, is_active FROM admins WHERE id = ?', [(int) $u['id']]);
        if (!$row || !(int) $row['is_active']) {
            auth_logout('admin');
            $u = null;
        }
    }
    if (!$u) {
        bounce_to_login('admin/login.php');
    }
    return $u;
}

function require_store_admin(): array
{
    $u = auth_user('store_admin');
    if ($u) {
        $row = q_one('SELECT sa.is_active, s.status, s.name AS store_name
                        FROM store_admins sa JOIN stores s ON s.id = sa.store_id
                       WHERE sa.id = ? AND sa.store_id = ?', [(int) $u['id'], (int) $u['store_id']]);
        if (!$row || !(int) $row['is_active'] || $row['status'] !== 'active') {
            auth_logout('store_admin');
            flash('error', 'Your account or store has been deactivated. Contact the administrator.');
            $u = null;
        } else {
            $_SESSION['auth']['store_admin']['store_name'] = $row['store_name'];
            $u['store_name'] = $row['store_name'];
        }
    }
    if (!$u) {
        bounce_to_login('store-admin/login.php');
    }
    return $u;
}

function require_customer(): array
{
    $u = auth_user('customer');
    if ($u) {
        $row = q_one('SELECT is_blocked FROM customers WHERE id = ?', [(int) $u['id']]);
        if (!$row || (int) $row['is_blocked']) {
            auth_logout('customer');
            flash('error', 'This account is not available. Please contact the store.');
            $u = null;
        }
    }
    if (!$u) {
        bounce_to_login('public/login.php');
    }
    return $u;
}

function bounce_to_login(string $loginPage): void
{
    if (is_json_request()) {
        json_out(['ok' => false, 'error' => 'Your session has expired. Please sign in again.', 'login' => url($loginPage)], 401);
    }
    $next = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? ($_SERVER['REQUEST_URI'] ?? '') : '';
    redirect(url($loginPage, ['next' => $next]));
}

/* ----------------------------------------------------------------------
 *  Username + password login (admins & store admins)
 * -------------------------------------------------------------------- */

/**
 * @return array{ok:bool,error?:string,user?:array}
 */
function password_login(string $role, string $username, string $password): array
{
    $table = ROLE_TABLES[$role];
    $ip = client_ip();
    $max = (int) config('security.login_max_attempts', 5);
    $win = 60 * (int) config('security.login_window_min', 15);
    $keyUser = "login:$role:" . strtolower($username) . ":$ip";
    $keyIp = "login-ip:$role:$ip";

    if (rate_blocked($keyUser, $max) || rate_blocked($keyIp, $max * 4)) {
        $wait = max(rate_retry_after($keyUser), rate_retry_after($keyIp));
        log_access($role, null, $username, 'login_locked', false, 'Too many attempts');
        return ['ok' => false, 'error' => 'Too many failed attempts. Try again in ' . max(1, (int) ceil($wait / 60)) . ' minute(s).'];
    }

    $sql = $role === 'store_admin'
        ? 'SELECT sa.*, s.name AS store_name, s.status AS store_status
             FROM store_admins sa LEFT JOIN stores s ON s.id = sa.store_id WHERE sa.username = ? LIMIT 1'
        : "SELECT * FROM `$table` WHERE username = ? LIMIT 1";
    $user = $username === '' ? null : q_one($sql, [$username]);

    // Always run password_verify so response time doesn't reveal valid usernames.
    $hash = $user['password'] ?? '$2y$10$feYg7Rjsy3y7rXinTFqy3uxxpYgvJ0huFUGo76xTKI7Q.ECKA24Si';
    $valid = password_verify($password, $hash) && $user;

    if (!$valid) {
        rate_hit($keyUser, $max, $win);
        rate_hit($keyIp, $max * 4, $win);
        log_access($role, $user ? (int) $user['id'] : null, $username, 'login_failed', false,
            $user ? 'Wrong password' : 'Unknown username');
        return ['ok' => false, 'error' => 'Incorrect username or password.'];
    }
    if (!(int) ($user['is_active'] ?? 1)) {
        log_access($role, (int) $user['id'], $username, 'login_failed', false, 'Account disabled');
        return ['ok' => false, 'error' => 'This account has been disabled.'];
    }
    if ($role === 'store_admin' && ($user['store_status'] ?? null) !== 'active') {
        log_access($role, (int) $user['id'], $username, 'login_failed', false, 'Store inactive or missing');
        return ['ok' => false, 'error' => 'Your store is not active. Please contact the administrator.'];
    }

    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        q("UPDATE `$table` SET password = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
    }
    q("UPDATE `$table` SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?", [$ip, (int) $user['id']]);
    rate_clear($keyUser);

    $session = ['id' => (int) $user['id'], 'username' => $user['username'], 'name' => $user['full_name'] ?: $user['username']];
    if ($role === 'store_admin') {
        $session['store_id'] = (int) $user['store_id'];
        $session['store_name'] = $user['store_name'];
    }
    auth_login($role, $session);
    log_access($role, (int) $user['id'], $username, 'login_success', true);
    return ['ok' => true, 'user' => $user];
}

/** Change own password after verifying the current one. Returns error or ''. */
function change_own_password(string $role, int $id, string $current, string $new, string $confirm): string
{
    $table = ROLE_TABLES[$role];
    $row = q_one("SELECT username, password FROM `$table` WHERE id = ?", [$id]);
    if (!$row || !password_verify($current, $row['password'])) {
        log_access($role, $id, $row['username'] ?? null, 'password_change_failed', false, 'Wrong current password');
        return 'Your current password is incorrect.';
    }
    if ($new !== $confirm) return 'The new passwords do not match.';
    if ($p = password_problem($new, $row['username'])) return $p;
    q("UPDATE `$table` SET password = ? WHERE id = ?", [password_hash($new, PASSWORD_DEFAULT), $id]);
    session_regenerate_id(true);
    log_access($role, $id, $row['username'], 'password_changed', true);
    return '';
}
