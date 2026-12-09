<?php
// verify.php: confirm the email address with the 6-digit code.
require __DIR__ . '/app/bootstrap.php';

$acct = pv_account($pdo);
if (!$acct) {
    header('Location: ' . pv_url('login.php'));
    exit;
}
if ($acct['email_verified_at']) {
    header('Location: ' . pv_url('app.php'));
    exit;
}

$error = (string) ($_SESSION['pv_flash'] ?? '');
unset($_SESSION['pv_flash']);
$ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (isset($_POST['resend'])) {
        $error = pv_send_code($pdo, $acct, 'verify');
        $ok = $error === '' ? 'We sent a new code.' : '';
    } elseif (pv_check_code($pdo, $acct['id'], 'verify', $_POST['code'] ?? '')) {
        $pdo->prepare("UPDATE pv_accounts SET email_verified_at = NOW() WHERE id = ?")->execute([$acct['id']]);
        header('Location: ' . pv_url('app.php'));
        exit;
    } else {
        $error = 'That code is wrong or has expired. Check the latest email, or send a new code.';
    }
}

pv_auth_open('Check your email', 'We sent a 6-digit code to <strong>' . e($acct['email']) . '</strong>. Enter it below to confirm your account.');
echo pv_alert($error) . pv_alert($ok, 'ok');
?>
<form method="post" class="form">
    <?php echo csrf_field(); ?>
    <label>Code<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required class="code"></label>
    <button class="btn pri wide" type="submit">Confirm</button>
</form>
<form method="post" class="form inline-form">
    <?php echo csrf_field(); ?>
    <button class="btn link" type="submit" name="resend" value="1">Send a new code</button>
    <a class="btn link" href="<?php echo e(pv_url('logout.php')); ?>">Use another email</a>
</form>
<?php
pv_auth_close();
