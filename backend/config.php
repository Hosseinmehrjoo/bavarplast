<?php
/**
 * تنظیمات محلی توسعه — روی سرور واقعی از این فایل استفاده نکنید.
 */
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'bavarplast',
    'db_user' => 'bavarplast',
    'db_pass' => 'bavarplast_local_2026',
    'db_charset' => 'utf8mb4',

    'upload_url_prefix' => 'assets/images/uploads/',
    'upload_dir' => dirname(__DIR__) . '/assets/images/uploads/',

    'site_name' => 'باور پلاست',
    'site_url' => 'http://127.0.0.1:8765',
    'timezone' => 'Asia/Tehran',

    'auto_translate' => false,
    'translate_provider' => 'auto',
    'translate_source_lang' => 'fa',
    'libretranslate_url' => 'http://127.0.0.1:5000',
    'libretranslate_api_key' => '',
    'mymemory_email' => '',

    'login_max_attempts' => 8,
    'login_lockout_seconds' => 900,
];
