<?php
// forgot.php: reset a forgotten password with an emailed code.
require __DIR__ . '/app/bootstrap.php';

$step = (int) ($_SESSION['pv_reset_id'] ?? 0) > 0 ? 'code' : 'email';
$error = $ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip();
    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (isset($_POST['restart'])) {
        unset($_SESSION['pv_reset_id']);
        $step = 'email';
    } elseif ($step === 'email') {
        if (rate_count($pdo, 'pv_reset', $ip, 60) >= 5) {
            $error = 'Too many requests. Please try again in an hour.';
        } else {
            rate_hit($pdo, 'pv_reset', $ip);
            $stmt = $pdo->prepare("SELECT * FROM pv_accounts WHERE email = ? AND status = 'active'");
            $stmt->execute([strtolower(trim((string) ($_POST['email'] ?? '')))]);
            $acct = $stmt->fetch();
            if ($acct) {
                $error = pv_send_code($pdo, $acct, 'reset');
                if ($error === '') {
                    $_SESSION['pv_reset_id'] = (int) $acct['id'];
                }
            } else {
                // Same answer either way, so the form can't be used to find accounts.
                $_SESSION['pv_reset_id'] = -1;
            }
            if ($error === '') {
                $step = 'code';
            }
        }
    } else {
        $id = (int) $_SESSION['pv_reset_id'];
        $pw = (string) ($_POST['password'] ?? '');
        if (($p = pv_password_problem($pw)) !== '') {
            $error = $p;
        } elseif ($id > 0 && pv_check_code($pdo, $id, 'reset', $_POST['code'] ?? '')) {
            $pdo->prepare("UPDATE pv_accounts SET password = ?, failed_logins = 0, locked_until = NULL, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?")
                ->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            unset($_SESSION['pv_reset_id']);
            $stmt = $pdo->prepare("SELECT * FROM pv_accounts WHERE id = ?");
            $stmt->execute([$id]);
            pv_sign_in($stmt->fetch());
            header('Location: ' . pv_url('app.php'));
            exit;
        } else {
            $error = 'That code is wrong or has expired.';
        }
    }
}

pv_auth_open('Reset your password', $step === 'email' ? 'Enter your account email and we\'ll send you a code.' : 'If that email has an account, we sent it a 6-digit code. Enter it with your new password.');
echo pv_alert($error) . pv_alert($ok, 'ok');
?>
<form method="post" class="form">
    <?php echo csrf_field(); ?>
    <?php if ($step === 'email'): ?>
        <label>Email<input type="email" name="email" autocomplete="email" required></label>
        <button class="btn pri wide" type="submit">Send code</button>
    <?php else: ?>
        <label>Code<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required class="code"></label>
        <label>New password<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
        <button class="btn pri wide" type="submit">Save password and sign in</button>
    <?php endif; ?>
</form>
<?php if ($step === 'code'): ?>
<form method="post" class="form inline-form"><?php echo csrf_field(); ?><button class="btn link" name="restart" value="1">Start again</button></form>
<?php endif;
pv_auth_close('<p class="below"><a href="' . e(pv_url('login.php')) . '">Back to sign in</a></p>');
