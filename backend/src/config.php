<?php
// config.php
return [
  'db' => [
    'host' => '127.0.0.1',
    'name' => 'instaapp',
    'user' => 'dbuser',
    'pass' => 'dbpass',
    'charset' => 'utf8mb4'
  ],
  'jwt_secret' => 'GANTI_DENGAN_SECRET_PANJANG', // gunakan env var di production
  'upload_dir' => __DIR__ . '/../uploads'
];
