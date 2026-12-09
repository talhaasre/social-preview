<?php
// app/bootstrap.php
// Configuration, database connection, schema, session and small helpers.
// Every page starts with: require __DIR__ . '/app/bootstrap.php';

define('SP_ROOT', dirname(__DIR__));

/**
 * The private folder, outside the web root. On Hostinger that is the
 * "private" folder next to public_html, even when this app is installed in a
 * subfolder of public_html (e.g. public_html/preview for a subdomain).
 */
function sp_private_dir()
{
    $dir = SP_ROOT;
    while ($dir !== dirname($dir)) {
        if (basename($dir) === 'public_html') {
            return dirname($dir) . '/private';
        }
        $dir = dirname($dir);
    }
    return dirname(SP_ROOT) . '/private';
}

/**
 * Settings: the first file found of
 *   1. the path in the SP_CONFIG environment variable
 *   2. <private>/social-preview-config.php (recommended, outside the web root)
 *   3. config/config.php (blocked from the web by config/.htaccess)
 */
function sp_config()
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    $loaded = null;
    foreach (array_filter([getenv('SP_CONFIG') ?: null, sp_private_dir() . '/social-preview-config.php', SP_ROOT . '/config/config.php']) as $file) {
        if (is_file($file) && is_readable($file)) {
            $loaded = require $file;
            break;
        }
    }
    if (!is_array($loaded)) {
        http_response_code(503);
        exit('Not configured yet. Copy config/config.sample.php to ' . sp_private_dir() . '/social-preview-config.php and fill it in.');
    }
    $config = array_merge([
        'db_host' => '127.0.0.1', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
        'app_url' => '',
        'app_name' => 'Preview',
        'company_name' => 'Asresoft',
        'company_url' => 'https://asresoft.com',
        'contact_url' => 'https://asresoft.com/#contact',
        'contact_email' => 'info@asresoft.com',
        'more_tools_url' => 'https://asresoft.com/tools.php',
        'uploads_dir' => '',
        'smtp_host' => '', 'smtp_port' => 465, 'smtp_secure' => 'ssl', 'smtp_user' => '', 'smtp_pass' => '',
        'mail_from' => '', 'mail_from_name' => '', 'mail_reply_to' => '',
        'mx_check' => true,
        'signups_per_ip_day' => 3,
        'free_brands' => 1,
        'max_posts' => 50,
        'storage_mb' => 300,
        'max_image_mb' => 10,
        'max_video_mb' => 50,
    ], $loaded);
    if ($config['uploads_dir'] === '') {
        $config['uploads_dir'] = sp_private_dir() . '/social-preview-uploads';
    }
    $config['uploads_dir'] = rtrim($config['uploads_dir'], '/\\');
    // Settings files made before the rename still say AsrePreview.
    if (strcasecmp($config['app_name'], 'AsrePreview') === 0) {
        $config['app_name'] = 'Preview';
    }
    if (stripos($config['mail_from_name'], 'AsrePreview') !== false) {
        $config['mail_from_name'] = '';
    }
    if ($config['mail_from_name'] === '') {
        $config['mail_from_name'] = $config['app_name'] . ' by ' . $config['company_name'];
    }
    return $config;
}

function sp_is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Public address of the app, without a trailing slash. */
function sp_base()
{
    $url = rtrim(trim((string) sp_config()['app_url']), '/');
    if ($url !== '') {
        return $url;
    }
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return (sp_is_https() ? 'https' : 'http') . '://' . $host . $dir;
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function client_ip()
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function send_security_headers()
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function json_ld(array $data)
{
    return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}

function faq_schema(array $faqs)
{
    $items = [];
    foreach ($faqs as $faq) {
        $items[] = ['@type' => 'Question', 'name' => $faq['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']]];
    }
    return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items];
}

/* --------------------------------------------------------------------------
 * Session and CSRF
 * ------------------------------------------------------------------------ */

function sp_session_start()
{
    if (session_status() !== PHP_SESSION_NONE || PHP_SAPI === 'cli') {
        return;
    }
    session_name('sp_session');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => sp_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_valid()
{
    $sent = $_POST['csrf_token'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/* --------------------------------------------------------------------------
 * Rate limiting
 * ------------------------------------------------------------------------ */

function rate_count(PDO $pdo, $bucket, $ip, $minutes)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM pv_rate_events WHERE bucket = ? AND ip = ? AND created_at > (NOW() - INTERVAL " . (int) $minutes . " MINUTE)");
    $stmt->execute([$bucket, $ip]);
    return (int) $stmt->fetchColumn();
}

function rate_hit(PDO $pdo, $bucket, $ip)
{
    $pdo->prepare("INSERT INTO pv_rate_events (bucket, ip) VALUES (?, ?)")->execute([$bucket, $ip]);
    if (mt_rand(1, 50) === 1) {
        $pdo->exec("DELETE FROM pv_rate_events WHERE created_at < (NOW() - INTERVAL 2 DAY)");
    }
}

/* --------------------------------------------------------------------------
 * Email address checks
 * ------------------------------------------------------------------------ */

function sp_disposable_domains()
{
    return [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamailblock.com', 'sharklasers.com',
        'grr.la', '10minutemail.com', '10minutemail.net', 'temp-mail.org', 'tempmail.com', 'tempmail.net',
        'temp-mail.io', 'tempmailo.com', 'yopmail.com', 'yopmail.net', 'trashmail.com', 'trashmail.de',
        'getnada.com', 'nada.email', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com',
        'emailondeck.com', 'mohmal.com', 'mintemail.com', 'spamgourmet.com', 'mailnesia.com', 'burnermail.io',
        'tempr.email', 'discard.email', 'moakt.com', 'tmail.ws', 'mailcatch.com', 'mytemp.email',
        'tempinbox.com', 'spambox.us', 'getairmail.com', 'fakemail.net', 'mail.tm', 'mailpoof.com',
        'inboxkitten.com', 'emailfake.com', 'tempmailaddress.com', 'mvrht.net', 'mailtothis.com',
        'dropmail.me', 'harakirimail.com', '33mail.com', 'anonaddy.me', 'mailsac.com', 'spam4.me',
        'byom.de', 'trbvm.com', 'cuvox.de', 'armyspy.com', 'dayrep.com', 'einrot.com', 'fleckens.hu',
        'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com', 'teleworm.us',
    ];
}

/** Returns [email|null, reason shown to the person]. */
function sp_check_email($raw)
{
    $email = strtolower(trim(str_replace(chr(0), '', (string) $raw)));
    if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [null, 'Please enter a valid email address.'];
    }
    [$local, $domain] = explode('@', $email, 2);
    if (strpos($domain, '.') === false || preg_match('/[^a-z0-9.\-]/', $domain)) {
        return [null, 'Please enter a valid email address.'];
    }
    $typos = ['gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gamil.com' => 'gmail.com', 'gmail.co' => 'gmail.com',
        'gmail.con' => 'gmail.com', 'yaho.com' => 'yahoo.com', 'yahoo.co' => 'yahoo.com', 'hotmial.com' => 'hotmail.com',
        'outlok.com' => 'outlook.com', 'rediffmai.com' => 'rediffmail.com'];
    if (isset($typos[$domain])) {
        return [null, 'Did you mean ' . $local . '@' . $typos[$domain] . '?'];
    }
    foreach (sp_disposable_domains() as $bad) {
        if ($domain === $bad || substr($domain, -strlen('.' . $bad)) === '.' . $bad) {
            return [null, 'Please use your regular email address.'];
        }
    }
    if (sp_config()['mx_check']) {
        $records = @dns_get_record($domain . '.', DNS_MX);
        $ok = $records === false;
        foreach ((array) $records as $mx) {
            if (rtrim((string) ($mx['target'] ?? ''), '.') !== '') {
                $ok = true;
            }
        }
        if (!$ok) {
            return [null, 'That email domain cannot receive mail. Please check the address.'];
        }
    }
    return [$email, ''];
}

/* --------------------------------------------------------------------------
 * Database
 * ------------------------------------------------------------------------ */

function sp_db()
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $c = sp_config();
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['db_host'], $c['db_port'], $c['db_name']), $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        error_log('social-preview: database connection failed: ' . $e->getMessage());
        http_response_code(503);
        exit('The service is temporarily unavailable. Please try again shortly.');
    }
    sp_migrate($pdo);
    return $pdo;
}

/**
 * Creates the tables once per schema version. Table names start with pv_,
 * so the app can share a database with another site.
 */
function sp_migrate(PDO $pdo)
{
    $version = 1;
    $pdo->exec("CREATE TABLE IF NOT EXISTS pv_meta (k VARCHAR(64) PRIMARY KEY, v VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $current = (int) $pdo->query("SELECT v FROM pv_meta WHERE k = 'schema_version'")->fetchColumn();
    if ($current >= $version) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pv_accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL UNIQUE,
            full_name VARCHAR(120) NOT NULL DEFAULT '',
            password VARCHAR(255) NOT NULL,
            email_verified_at DATETIME NULL,
            plan VARCHAR(20) NOT NULL DEFAULT 'free',
            max_brands INT NULL,
            status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
            failed_logins INT NOT NULL DEFAULT 0,
            locked_until DATETIME NULL,
            signup_ip VARCHAR(45) NULL,
            last_login_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS pv_email_codes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_id INT NOT NULL,
            purpose VARCHAR(20) NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            attempts INT NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_account (account_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS pv_brands (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_id INT NOT NULL,
            name VARCHAR(120) NOT NULL,
            handle VARCHAR(60) NOT NULL,
            avatar VARCHAR(80) NOT NULL DEFAULT '',
            verified TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_account_handle (account_id, handle),
            INDEX idx_account (account_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS pv_posts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_id INT NOT NULL,
            brand_id INT NOT NULL,
            token CHAR(24) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL DEFAULT '',
            data MEDIUMTEXT NOT NULL,
            views INT NOT NULL DEFAULT 0,
            last_viewed_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_brand (brand_id, created_at),
            INDEX idx_account (account_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS pv_media (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_id INT NOT NULL,
            file VARCHAR(80) NOT NULL UNIQUE,
            kind ENUM('image', 'video') NOT NULL,
            width INT NOT NULL DEFAULT 0,
            height INT NOT NULL DEFAULT 0,
            bytes BIGINT NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_account (account_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS pv_rate_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bucket VARCHAR(32) NOT NULL,
            ip VARCHAR(45) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bucket_ip_time (bucket, ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    $pdo->prepare("REPLACE INTO pv_meta (k, v) VALUES ('schema_version', ?)")->execute([(string) $version]);
}

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/preview.php';

if (!defined('SP_LIGHT')) {
    sp_session_start();
    $pdo = sp_db();
}
