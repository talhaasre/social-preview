<?php
// login.php
require __DIR__ . '/app/bootstrap.php';

if (($a = pv_account($pdo)) && $a['email_verified_at']) {
    header('Location: ' . pv_url('app.php'));
    exit;
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $ip = client_ip();
    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (rate_count($pdo, 'pv_login_fail', $ip, 15) >= 10) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM pv_accounts WHERE email = ?");
        $stmt->execute([$email]);
        $acct = $stmt->fetch();
        $locked = $acct && $acct['locked_until'] && strtotime($acct['locked_until']) > time();
        if ($acct && !$locked && password_verify((string) ($_POST['password'] ?? ''), $acct['password'])) {
            if ($acct['status'] !== 'active') {
                $error = 'This account has been switched off. Contact ' . sp_config()['contact_email'] . ' if you think this is a mistake.';
            } else {
                $pdo->prepare("UPDATE pv_accounts SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?")->execute([$acct['id']]);
                pv_sign_in($acct);
                if (!$acct['email_verified_at']) {
                    $_SESSION['pv_flash'] = pv_send_code($pdo, $acct, 'verify');
                    header('Location: ' . pv_url('verify.php'));
                } else {
                    header('Location: ' . pv_url('app.php'));
                }
                exit;
            }
        } else {
            rate_hit($pdo, 'pv_login_fail', $ip);
            if ($acct) {
                $pdo->prepare("UPDATE pv_accounts SET failed_logins = failed_logins + 1,
                    locked_until = IF(failed_logins + 1 >= 8, NOW() + INTERVAL 15 MINUTE, locked_until) WHERE id = ?")->execute([$acct['id']]);
            }
            $error = $locked ? 'Too many failed attempts. Please wait 15 minutes and try again.' : 'That email and password don\'t match.';
        }
    }
}

pv_auth_open('Sign in');
echo pv_alert($error);
?>
<form method="post" class="form">
    <?php echo csrf_field(); ?>
    <label>Email<input type="email" name="email" value="<?php echo e($email); ?>" autocomplete="email" required></label>
    <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn pri wide" type="submit">Sign in</button>
    <p class="fine"><a href="<?php echo e(pv_url('forgot.php')); ?>">Forgot your password?</a></p>
</form>
<?php
pv_auth_close('<p class="below">New here? <a href="' . e(pv_url('signup.php')) . '">Create a free account</a></p>');
