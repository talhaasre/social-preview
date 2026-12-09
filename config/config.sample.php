<?php
/**
 * social-preview settings: SAMPLE.
 *
 * Copy this file and fill it in. Never commit the real copy.
 * Recommended place on Hostinger, outside public_html so it can never be
 * downloaded:
 *
 *   /home/<user>/domains/<domain>/private/social-preview-config.php
 *
 * (the "private" folder next to public_html). As a fallback the app also
 * reads config/config.php, which is git-ignored and blocked from the web.
 */
return [
    // Database (hPanel -> Databases). Tables start with pv_, so the app can
    // share a database with your main site.
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',

    // Public address of the app, without a trailing slash.
    'app_url' => 'https://preview.asresoft.com',

    // Names and links shown on the pages and in emails.
    'app_name' => 'Preview',          // shown as "Preview by Asresoft"
    'company_name' => 'Asresoft',
    'company_url' => 'https://asresoft.com',
    'contact_url' => 'https://asresoft.com/#contact',
    'contact_email' => 'info@asresoft.com',
    'more_tools_url' => 'https://asresoft.com/tools.php',

    // Uploads. Leave empty for private/social-preview-uploads next to
    // public_html (never inside the web root).
    'uploads_dir' => '',

    // Outgoing email for the 6-digit sign-up and password codes. Sign-up
    // does not work without it. Hostinger Mail: smtp.hostinger.com, 465, 'ssl'.
    'smtp_host' => 'smtp.hostinger.com',
    'smtp_port' => 465,
    'smtp_secure' => 'ssl',          // 'ssl' (465) or 'tls' (587)
    'smtp_user' => '',
    'smtp_pass' => '',
    'mail_from' => '',               // defaults to smtp_user
    'mail_from_name' => 'Preview by Asresoft',
    'mail_reply_to' => '',

    // Sign-up checks.
    'mx_check' => true,              // refuse email domains that can't receive mail
    'signups_per_ip_day' => 3,

    // Free plan. Raise max_brands for one account in the database
    // (pv_accounts.max_brands) or from the Asresoft ERP.
    'free_brands' => 1,
    'max_posts' => 50,               // per brand
    'storage_mb' => 300,             // per account
    'max_image_mb' => 10,
    'max_video_mb' => 50,            // also raise upload_max_filesize / post_max_size in hPanel
];
