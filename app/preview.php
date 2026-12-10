<?php
// app/preview.php
// Accounts, brands, posts, uploads and the page frame.
//
// People sign up with an email address (confirmed with a 6-digit code), add
// their brand once (name and handle can't be changed afterwards, so a free
// account can't be reused for client after client), then make posts:
// single image, carousel, reel or story, with uploads. Each post has a
// secret read-only link (/p/<token>) to send to the client.

define('PV_NAME', sp_config()['app_name']);
// The full name, e.g. "Preview by Asresoft", wherever the name stands alone.
define('PV_FULL', PV_NAME . ' by ' . sp_config()['company_name']);

/** Limits, overridable in private/config.php. */
function pv_limits()
{
    $c = sp_config();
    return [
        'brands' => max(1, (int) $c['free_brands']),
        'posts' => max(1, (int) $c['max_posts']),
        'frames' => 20,
        'storage_mb' => max(10, (int) $c['storage_mb']),
        'image_mb' => max(1, (int) $c['max_image_mb']),
        'video_mb' => max(1, (int) $c['max_video_mb']),
    ];
}

/** Allowed upload types: detected MIME => [kind, extension]. */
function pv_types()
{
    return [
        'image/jpeg' => ['image', 'jpg'],
        'image/png' => ['image', 'png'],
        'image/webp' => ['image', 'webp'],
        'image/gif' => ['image', 'gif'],
        'video/mp4' => ['video', 'mp4'],
        'video/quicktime' => ['video', 'mov'],
        'video/webm' => ['video', 'webm'],
    ];
}

function pv_dir()
{
    return sp_config()['uploads_dir'];
}

function pv_file_valid($f)
{
    return is_string($f) && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|mp4|mov|webm)$/', $f) === 1;
}

function pv_base()
{
    return sp_base();
}

function pv_media_url($f)
{
    return pv_file_valid($f) ? pv_base() . '/media.php?f=' . $f : '';
}

function pv_url($path = '')
{
    return pv_base() . '/' . ltrim($path, '/');
}

function pv_share_url($token)
{
    return pv_base() . '/p/' . $token;
}

/* --------------------------------------------------------------------------
 * Accounts and sessions
 * ------------------------------------------------------------------------ */

function pv_account(PDO $pdo)
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $id = (int) ($_SESSION['pv_account_id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM pv_accounts WHERE id = ?");
        $stmt->execute([$id]);
        $a = $stmt->fetch();
        // A changed password ends other sessions.
        if ($a && $a['status'] === 'active' && hash_equals(substr($a['password'], -16), (string) ($_SESSION['pv_pw'] ?? ''))) {
            $cache = $a;
        } else {
            unset($_SESSION['pv_account_id'], $_SESSION['pv_pw']);
        }
    }
    return $cache;
}

function pv_sign_in(array $account)
{
    session_regenerate_id(true);
    $_SESSION['pv_account_id'] = (int) $account['id'];
    $_SESSION['pv_pw'] = substr($account['password'], -16);
}

function pv_sign_out()
{
    unset($_SESSION['pv_account_id'], $_SESSION['pv_pw']);
    session_regenerate_id(true);
}

/** Signed in and email confirmed, or redirect (pages) / 401 (API). */
function pv_require(PDO $pdo, $json = false)
{
    $a = pv_account($pdo);
    if ($a && $a['email_verified_at']) {
        return $a;
    }
    if ($json) {
        pv_json(['error' => 'Please sign in again.'], 401);
    }
    header('Location: ' . pv_url($a ? 'verify.php' : 'login.php'));
    exit;
}

function pv_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    exit;
}

function pv_max_brands(array $a)
{
    return $a['max_brands'] !== null ? max(0, (int) $a['max_brands']) : pv_limits()['brands'];
}

function pv_password_problem($pw)
{
    if (strlen($pw) < 8) {
        return 'Use at least 8 characters for your password.';
    }
    if (strlen($pw) > 200) {
        return 'That password is too long.';
    }
    return '';
}

/** Sends a 6-digit code ('verify' or 'reset'). Returns '' or an error. */
function pv_send_code(PDO $pdo, array $a, $purpose)
{
    $recent = $pdo->prepare("SELECT SUM(created_at > (NOW() - INTERVAL 60 SECOND)) m, SUM(created_at > (NOW() - INTERVAL 1 HOUR)) h FROM pv_email_codes WHERE account_id = ?");
    $recent->execute([$a['id']]);
    $r = $recent->fetch();
    if ((int) $r['m'] > 0) {
        return 'We sent a code less than a minute ago. Check your inbox and spam folder, or wait a minute.';
    }
    if ((int) $r['h'] >= 5) {
        return 'Too many codes were requested. Please try again in an hour.';
    }
    if (!mailer_configured()) {
        error_log('Preview: SMTP is not configured, cannot send codes.');
        return 'We could not send the email right now. Please try again later.';
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare("UPDATE pv_email_codes SET used_at = NOW() WHERE account_id = ? AND used_at IS NULL")->execute([$a['id']]);
    $pdo->prepare("INSERT INTO pv_email_codes (account_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL 15 MINUTE)")
        ->execute([$a['id'], $purpose, password_hash($code, PASSWORD_DEFAULT)]);

    $reset = $purpose === 'reset';
    $what = $reset ? 'reset your ' . PV_FULL . ' password' : 'confirm your ' . PV_FULL . ' account';
    $subject = $code . ' is your ' . PV_FULL . ' code';
    $first = trim(explode(' ', trim((string) ($a['full_name'] ?? '')))[0] ?? '');
    $hi = $first !== '' ? 'Hi ' . $first . ',' : 'Hi,';
    $openUrl = pv_url($reset ? 'forgot.php' : 'verify.php');
    $text = "$hi\n\nUse this code to $what:\n\n    $code\n\nIt expires in 15 minutes. Enter it here: $openUrl\n\n"
        . "If you didn't ask for it, you can ignore this email. Nobody can sign in without the code.\n\n"
        . PV_FULL . "\n" . pv_url();
    $html = pv_email_layout(
        $reset ? 'Reset your password' : 'Confirm your email',
        $code . ' is your code. It expires in 15 minutes.',
        '<p style="margin:0 0 8px;font-size:16px;line-height:24px;color:#101418;">' . e($hi) . '</p>'
        . '<p style="margin:0 0 24px;font-size:16px;line-height:24px;color:#3d4650;">Use this code to ' . e($what) . '.</p>'
        . pv_email_code($code)
        . '<p style="margin:16px 0 28px;font-size:14px;line-height:20px;color:#5b6672;text-align:center;">The code expires in <strong style="color:#101418;">15 minutes</strong>.</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto 8px;"><tr><td style="border-radius:10px;background:#101418;">'
        . '<a href="' . e($openUrl) . '" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:10px;">' . ($reset ? 'Reset password' : 'Enter the code') . '</a>'
        . '</td></tr></table>',
        'If you didn\'t ask for this, you can ignore this email. Nobody can ' . ($reset ? 'change your password' : 'use your email') . ' without the code.'
    );
    try {
        [$headers, $body] = mail_build_message($a['email'], $subject, $html, $text, [
            'From' => mail_format_address(mailer_from_address(), PV_FULL),
        ]);
        $m = new SmtpMailer(sp_config());
        $m->send(mailer_from_address(), $a['email'], $headers, $body);
        $m->close();
    } catch (Throwable $e) {
        error_log('Preview code email failed: ' . $e->getMessage());
        return 'We could not send the email right now. Please try again in a few minutes.';
    }
    return '';
}

/** One 6-digit code as large, spaced boxes that also read well in plain clients. */
function pv_email_code($code)
{
    $cells = '';
    foreach (str_split($code) as $i => $d) {
        $cells .= ($i === 3 ? '<td style="width:10px;"></td>' : '')
            . '<td style="padding:0 3px;"><div style="width:44px;height:56px;line-height:56px;border-radius:10px;background:#fff7d1;border:1px solid #ffd84a;'
            . 'font-family:\'SFMono-Regular\',Menlo,Consolas,monospace;font-size:30px;font-weight:bold;color:#101418;text-align:center;">' . e($d) . '</div></td>';
    }
    return '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto;"><tr>' . $cells . '</tr></table>';
}

/** Shared email frame: logo, white card, footer. Table layout for Gmail and Outlook. */
function pv_email_layout($heading, $preheader, $bodyHtml, $footNote)
{
    $co = sp_config()['company_name'];
    $coUrl = rtrim(sp_config()['company_url'], '/');
    $logo = '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . '<td style="width:22px;height:34px;border-radius:6px;background:#101418;padding:4px 3px 8px;" valign="top"><div style="width:16px;height:20px;border-radius:2px;background:#ffd84a;"></div></td>'
        . '<td style="padding-left:10px;font-size:18px;font-weight:bold;color:#101418;">' . e(PV_NAME) . ' <span style="font-size:13px;font-weight:normal;color:#5b6672;">by ' . e($co) . '</span></td>'
        . '</tr></table>';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . e($heading) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f2f4f7;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;-webkit-text-size-adjust:100%;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . e($preheader) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f7;"><tr><td align="center" style="padding:32px 14px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;">'
        . '<tr><td style="padding:0 4px 18px;"><a href="' . e(pv_url()) . '" style="text-decoration:none;">' . $logo . '</a></td></tr>'
        . '<tr><td style="background:#ffffff;border-radius:16px;border:1px solid #e3e7eb;overflow:hidden;">'
        . '<div style="height:6px;background:#ffd84a;border-radius:16px 16px 0 0;"></div>'
        . '<div style="padding:32px 32px 30px;">'
        . '<h1 style="margin:0 0 20px;font-size:24px;line-height:30px;font-weight:800;color:#101418;">' . e($heading) . '</h1>'
        . $bodyHtml
        . '</div>'
        . '<div style="padding:18px 32px;background:#f8f9fb;border-top:1px solid #eef0f3;border-radius:0 0 16px 16px;font-size:13px;line-height:19px;color:#5b6672;">' . e($footNote) . '</div>'
        . '</td></tr>'
        . '<tr><td style="padding:20px 8px 0;text-align:center;font-size:12px;line-height:18px;color:#8a94a0;">'
        . 'See Instagram posts before they go live. <a href="' . e(pv_url()) . '" style="color:#5b6672;">' . e(preg_replace('#^https?://#', '', rtrim(pv_url(), '/'))) . '</a><br>'
        . 'Made by <a href="' . e($coUrl) . '/?utm_source=preview_email" style="color:#5b6672;">' . e($co) . '</a>, Mumbai'
        . '</td></tr></table></td></tr></table></body></html>';
}

function pv_check_code(PDO $pdo, $accountId, $purpose, $code)
{
    $code = preg_replace('/\D/', '', (string) $code);
    $stmt = $pdo->prepare("SELECT * FROM pv_email_codes WHERE account_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1");
    $stmt->execute([$accountId, $purpose]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['attempts'] >= 5 || strlen($code) !== 6) {
        return false;
    }
    if (!password_verify($code, $row['code_hash'])) {
        $pdo->prepare("UPDATE pv_email_codes SET attempts = attempts + 1 WHERE id = ?")->execute([$row['id']]);
        return false;
    }
    $pdo->prepare("UPDATE pv_email_codes SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
    return true;
}

/* --------------------------------------------------------------------------
 * Brands, posts and media
 * ------------------------------------------------------------------------ */

function pv_brands(PDO $pdo, $accountId)
{
    $stmt = $pdo->prepare("SELECT * FROM pv_brands WHERE account_id = ? ORDER BY id");
    $stmt->execute([$accountId]);
    return $stmt->fetchAll();
}

/** Instagram-style handle: letters, digits, dot and underscore, up to 30. */
function pv_clean_handle($h)
{
    $h = strtolower(trim((string) $h));
    $h = ltrim($h, '@');
    return preg_match('/^[a-z0-9._]{1,30}$/', $h) ? $h : '';
}

function pv_brand_public(array $b)
{
    return [
        'id' => (int) $b['id'],
        'name' => (string) $b['name'],
        'handle' => (string) $b['handle'],
        'avatar' => pv_media_url($b['avatar']),
        'verified' => (bool) $b['verified'],
    ];
}

function pv_post_types()
{
    return ['single', 'carousel', 'reel', 'story'];
}

function pv_ratios()
{
    return ['4:5', '1:1', '3:4', '1.91:1'];
}

/**
 * Cleans post data sent by the editor. Media must be files this account
 * uploaded. Returns the array saved as JSON.
 */
function pv_clean_post(PDO $pdo, $accountId, array $in)
{
    $s = function ($k, $max) use ($in) {
        $v = str_replace(chr(0), '', (string) ($in[$k] ?? ''));
        return mb_substr($v, 0, $max);
    };
    $out = [
        'type' => in_array($in['type'] ?? '', pv_post_types(), true) ? $in['type'] : 'carousel',
        'ratio' => in_array($in['ratio'] ?? '', pv_ratios(), true) ? $in['ratio'] : '4:5',
        'caption' => $s('caption', 2200),
        'location' => $s('location', 80),
        'likes' => $s('likes', 20),
        'comments' => $s('comments', 20),
        'audio' => $s('audio', 80),
        'sponsored' => !empty($in['sponsored']),
        'cta' => $s('cta', 40),
        'media' => [],
    ];
    $files = [];
    $hidden = [];
    foreach ((array) ($in['media'] ?? []) as $m) {
        if (is_array($m) && pv_file_valid($m['f'] ?? null)) {
            $files[] = $m['f'];
            if (!empty($m['hide'])) {
                $hidden[$m['f']] = true;
            }
        }
    }
    $files = array_slice($files, 0, pv_limits()['frames']);
    if ($files) {
        $ph = implode(',', array_fill(0, count($files), '?'));
        $stmt = $pdo->prepare("SELECT file, kind, width, height FROM pv_media WHERE account_id = ? AND file IN ($ph)");
        $stmt->execute(array_merge([$accountId], $files));
        $own = [];
        foreach ($stmt->fetchAll() as $r) {
            $own[$r['file']] = $r;
        }
        foreach ($files as $f) {
            if (isset($own[$f])) {
                $item = ['f' => $f, 'kind' => $own[$f]['kind'], 'w' => (int) $own[$f]['width'], 'h' => (int) $own[$f]['height']];
                if (isset($hidden[$f])) {
                    $item['hide'] = true; // kept in the post, left out of the preview
                }
                $out['media'][] = $item;
            }
        }
    }
    return $out;
}

/** Post as the browser sees it (media with URLs). For the client link
 *  ($forClient) hidden images and videos are left out completely. */
function pv_post_public(array $row, $forClient = false)
{
    $d = json_decode((string) $row['data'], true) ?: [];
    $media = [];
    foreach ((array) ($d['media'] ?? []) as $m) {
        if (pv_file_valid($m['f'] ?? null)) {
            if (!empty($m['hide']) && $forClient) {
                continue;
            }
            $item = ['f' => $m['f'], 'url' => pv_media_url($m['f']), 'kind' => $m['kind'] === 'video' ? 'video' : 'image', 'w' => (int) $m['w'], 'h' => (int) $m['h']];
            if (!empty($m['hide'])) {
                $item['hide'] = true;
            }
            $media[] = $item;
        }
    }
    $d['media'] = $media;
    return [
        'id' => (int) $row['id'],
        'brand_id' => (int) $row['brand_id'],
        'token' => (string) $row['token'],
        'name' => (string) $row['name'],
        'share' => pv_share_url($row['token']),
        'views' => (int) ($row['views'] ?? 0),
        'created' => strtotime($row['created_at']) * 1000,
        'data' => $d,
    ];
}

function pv_storage_used(PDO $pdo, $accountId)
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(bytes), 0) FROM pv_media WHERE account_id = ?");
    $stmt->execute([$accountId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Stores one uploaded file for an account. Returns the pv_media row as an
 * array, or a string with the reason it was refused.
 */
function pv_store_upload(PDO $pdo, array $account, $file, $w = 0, $h = 0)
{
    if (!isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'That file is larger than the server allows.' : 'The upload failed. Please try again.';
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $types = pv_types();
    if (!isset($types[$mime])) {
        return 'Use JPG, PNG, WebP or GIF images, or MP4, MOV or WebM videos.';
    }
    [$kind, $ext] = $types[$mime];
    $lim = pv_limits();
    $max = ($kind === 'video' ? $lim['video_mb'] : $lim['image_mb']) * 1024 * 1024;
    $size = (int) $file['size'];
    if ($size <= 0 || $size > $max) {
        return ucfirst($kind) . 's must be smaller than ' . ($kind === 'video' ? $lim['video_mb'] : $lim['image_mb']) . ' MB.';
    }
    if (pv_storage_used($pdo, $account['id']) + $size > $lim['storage_mb'] * 1024 * 1024) {
        return 'Your ' . $lim['storage_mb'] . ' MB of storage is full. Delete old posts to make room.';
    }
    if ($kind === 'image') {
        $info = @getimagesize($file['tmp_name']);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
            return 'That file is not a valid image.';
        }
        [$w, $h] = [$info[0], $info[1]];
    } else {
        $w = max(0, min(10000, (int) $w));
        $h = max(0, min(10000, (int) $h));
    }
    $dir = pv_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        error_log('Preview: cannot create ' . $dir);
        return 'The server could not save the file.';
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return 'The server could not save the file.';
    }
    @chmod($dir . '/' . $name, 0644);
    $pdo->prepare("INSERT INTO pv_media (account_id, file, kind, width, height, bytes) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$account['id'], $name, $kind, $w, $h, $size]);
    return ['f' => $name, 'url' => pv_media_url($name), 'kind' => $kind, 'w' => (int) $w, 'h' => (int) $h];
}

/**
 * Deletes this account's uploads that no post or brand uses any more
 * (older than an hour, so a file uploaded a moment ago and not yet saved
 * into a post is kept).
 */
function pv_clean_unused_media(PDO $pdo, $accountId)
{
    $used = [];
    $stmt = $pdo->prepare("SELECT data FROM pv_posts WHERE account_id = ?");
    $stmt->execute([$accountId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
        foreach ((array) (json_decode($json, true)['media'] ?? []) as $m) {
            $used[$m['f'] ?? ''] = true;
        }
    }
    foreach (pv_brands($pdo, $accountId) as $b) {
        $used[$b['avatar']] = true;
    }
    $stmt = $pdo->prepare("SELECT id, file FROM pv_media WHERE account_id = ? AND created_at < (NOW() - INTERVAL 1 HOUR)");
    $stmt->execute([$accountId]);
    $del = $pdo->prepare("DELETE FROM pv_media WHERE id = ?");
    foreach ($stmt->fetchAll() as $r) {
        if (!isset($used[$r['file']]) && pv_file_valid($r['file'])) {
            @unlink(pv_dir() . '/' . $r['file']);
            $del->execute([$r['id']]);
        }
    }
}

/* --------------------------------------------------------------------------
 * Page layout for the sign-in pages and the app (not the marketing site)
 * ------------------------------------------------------------------------ */

/** A file of preview/assets/, with a version so browsers fetch changes. */
function pv_asset($name)
{
    $file = SP_ROOT . '/assets/' . $name;
    return pv_url('assets/' . $name) . '?v=' . (is_file($file) ? filemtime($file) : 1);
}

function pv_head($title, $bodyClass = '', $extraHead = '')
{
    send_security_headers();
    if ($extraHead === '') {
        header('Cache-Control: no-store');
    }
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($extraHead === ''): ?><meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<title><?php echo e($title); ?></title>
<?php echo $extraHead; ?>
<link rel="icon" href="<?php echo e(pv_url('assets/icon.svg')); ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo e(pv_asset('preview.css')); ?>">
</head>
<body class="pv <?php echo e($bodyClass); ?>">
<?php
}

function pv_foot()
{
    echo '</body></html>';
}

/** The narrow card used by sign-up, sign-in and the code pages. */
function pv_auth_open($heading, $sub = '')
{
    pv_head($heading . ' · ' . PV_FULL, 'pv-auth');
    echo '<main class="auth-wrap"><a class="auth-logo" href="' . e(pv_url()) . '">' . e(PV_NAME) . ' <small>by ' . e(sp_config()['company_name']) . '</small></a>'
        . '<div class="auth-card"><h1>' . e($heading) . '</h1>' . ($sub !== '' ? '<p class="muted">' . $sub . '</p>' : '');
}

function pv_auth_close($below = '')
{
    echo '</div>' . $below . '</main>';
    pv_foot();
}

function pv_alert($msg, $type = 'err')
{
    return $msg === '' ? '' : '<div class="alert ' . ($type === 'ok' ? 'ok' : 'err') . '" role="alert">' . e($msg) . '</div>';
}
