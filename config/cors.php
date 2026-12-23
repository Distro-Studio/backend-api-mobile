<?php

return [

  /*
  |--------------------------------------------------------------------------
  | Cross-Origin Resource Sharing (CORS) Configuration
  |--------------------------------------------------------------------------
  |
  | Here you may configure your settings for cross-origin resource sharing
  | or "CORS". This determines what cross-origin operations may execute
  | in web browsers. You are free to adjust these settings as needed.
  |
  | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
  |
  */

  // Header CORS sudah dikirim oleh public/.htaccess. Dua header membuat browser menolak semua respons,
  // jadi Laravel baru ikut mengirim bila CORS_ALLOWED_ORIGINS diisi (untuk server tanpa .htaccess).
  'paths' => env('CORS_ALLOWED_ORIGINS') ? ['api/*', 'sanctum/csrf-cookie'] : [],

  'allowed_methods' => ['*'],

  // Origin tidak boleh berakhiran garis miring. Pisahkan dengan koma bila lebih dari satu
  'allowed_origins' => array_map(
    fn ($origin) => rtrim(trim($origin), '/'),
    explode(',', env('CORS_ALLOWED_ORIGINS', ''))
  ),

  'allowed_origins_patterns' => [],

  'allowed_headers' => ['*'],

  'exposed_headers' => [],

  'max_age' => 0,

  'supports_credentials' => true,

];
