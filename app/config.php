<?php
/**
 * Copy this file to app/config.php and fill in your values.
 * app/config.php must NEVER be committed or shared.
 */
defined('APP_ROOT') || exit;

return [
    'app' => [
        'name'        => 'BookBazaar',
        'tagline'     => 'Your neighbourhood bookshops, online',
        // 'production' hides errors from visitors; 'development' shows them.
        'env'         => 'production',
        'timezone'    => 'Asia/Kolkata',
        // Leave empty to auto-detect. Set e.g. '/bookstore' if auto-detect fails.
        'base_path'   => '',
        // Redirect every http:// request to https:// (turn on once SSL works).
        'force_https' => false,
        // Long random string. Generate one with:  php -r "echo bin2hex(random_bytes(32));"
        'secret'      => 'CHANGE_ME_TO_A_LONG_RANDOM_STRING',
    ],

    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'onlinestore_new',
        'user'    => 'root',
        'pass'    => 'root',
    ],

    'session' => [
        'admin_idle_minutes'    => 30,   // super admin / store admin auto-logout
        'customer_idle_minutes' => 60 * 24 * 7,
    ],

    'security' => [
        // Only set if your host sits behind a proxy/CDN that sends the real IP,
        // e.g. 'HTTP_CF_CONNECTING_IP' for Cloudflare. Otherwise leave ''.
        'client_ip_header'    => '',
        'login_max_attempts'  => 5,      // per username+IP …
        'login_window_min'    => 15,     // … within this many minutes
    ],

    'uploads' => [
        'max_mb'         => 5,     // per image
        'max_images'     => 5,     // per product (files + URLs together)
        'max_dimension'  => 1600,  // larger images are resized down
    ],

    'sms' => [
        // 'basundhara' = the Assam govt SMS gateway used in v1
        // 'log'        = no SMS; codes are written to app/storage/logs/otp.log (testing only!)
        'driver'      => 'basundhara',
        'endpoint'    => 'https://basundhara.assam.gov.in/rtpsmb/SmsApiController/sendSms',
        'template'    => 'mobileno_verify',
        'verify_ssl'  => true,   // set false ONLY if the gateway's certificate is broken
    ],

    'logs' => [
        'track_page_views'  => true,
        'retention_days'    => 180,  // page views / access logs older than this are purged
        'activity_days'     => 730,
    ],

    // Used only by install/create_admin.php. Set a random value, use it once, then blank it.
    'setup_key' => 'setup_keysetup_keysetup_keysetup_key',
];
