<?php
// signup.php: create a free Preview by Asresoft account.
require __DIR__ . '/app/bootstrap.php';

if (($a = pv_account($pdo)) && $a['email_verified_at']) {
    header('Location: ' . pv_url('app.php'));
    exit;
}

$error = '';
$email = $name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
    $pw = (string) ($_POST['password'] ?? '');
    $ip = client_ip();
    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (trim((string) ($_POST['website'] ?? '')) !== '') {
        $error = 'Please try again.'; // honeypot
    } elseif (rate_count($pdo, 'pv_signup', $ip, 1440) >= (int) sp_config()['signups_per_ip_day']) {
        $error = 'Too many accounts were created from this network today. Please try again tomorrow.';
    } else {
        [$clean, $why] = sp_check_email($_POST['email'] ?? '');
        $email = (string) ($_POST['email'] ?? '');
        if ($clean === null) {
            $error = $why;
        } elseif ($name === '') {
            $error = 'Please enter your name.';
        } elseif (($p = pv_password_problem($pw)) !== '') {
            $error = $p;
        } else {
            $stmt = $pdo->prepare("SELECT id FROM pv_accounts WHERE email = ?");
            $stmt->execute([$clean]);
            if ($stmt->fetchColumn()) {
                $error = 'There is already an account with this email. Sign in instead, or reset your password.';
            } else {
                rate_hit($pdo, 'pv_signup', $ip);
                $pdo->prepare("INSERT INTO pv_accounts (email, full_name, password, signup_ip) VALUES (?, ?, ?, ?)")
                    ->execute([$clean, $name, password_hash($pw, PASSWORD_DEFAULT), $ip]);
                $stmt = $pdo->prepare("SELECT * FROM pv_accounts WHERE id = ?");
                $stmt->execute([(int) $pdo->lastInsertId()]);
                $acct = $stmt->fetch();
                pv_sign_in($acct);
                $_SESSION['pv_flash'] = pv_send_code($pdo, $acct, 'verify');
                header('Location: ' . pv_url('verify.php'));
                exit;
            }
        }
    }
}

pv_auth_open('Create your free account', 'See your Instagram posts exactly as they will look, and send clients a link to approve them.');
echo pv_alert($error);
?>
<form method="post" class="form" novalidate>
    <?php echo csrf_field(); ?>
    <label>Your name<input type="text" name="name" value="<?php echo e($name); ?>" autocomplete="name" required maxlength="120"></label>
    <label>Email<input type="email" name="email" value="<?php echo e($email); ?>" autocomplete="email" required></label>
    <label>Password<input type="password" name="password" autocomplete="new-password" minlength="8" required><small>At least 8 characters.</small></label>
    <label class="hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    <button class="btn pri wide" type="submit">Create account</button>
    <p class="fine">The free plan has one brand. Its name and Instagram handle can't be changed after you add it.</p>
</form>
<?php
pv_auth_close('<p class="below">Already have an account? <a href="' . e(pv_url('login.php')) . '">Sign in</a></p>');
