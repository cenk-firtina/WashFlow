<?php
// Kopyala -> config.php , gercek degerleri gir.
// config.php git'e girmez ve .htaccess ile web'den gizlenir (PHP zaten kaynak servis etmez).
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'palmsgar_washflow',   // cPanel > MySQL Databases'te olusturdugun DB
        'user'    => 'palmsgar_wf',          // DB kullanicisi
        'pass'    => 'DEGISTIR',
        'charset' => 'utf8mb4',
    ],
    'jwt_secret'        => 'BURAYA-32-KARAKTERDEN-UZUN-RASTGELE-BIR-ANAHTAR',
    'jwt_expires_hours' => 12,
    // Sonunda / olmadan. WhatsApp header gorseli ve takip linki bununla kurulur.
    'public_base_url'   => 'https://palmsgaragemersin.com',
    'whatsapp' => [
        'provider'         => 'cloud',   // 'cloud' = gercek Meta API | 'mock' = gondermez, sadece loglar
        'api_version'      => 'v21.0',
        'phone_number_id'  => '',         // Meta > WhatsApp > API Setup
        'access_token'     => '',         // Kalici (System User) token onerilir
        'country_code'     => '90',
        'header_image_url' => '',         // bos ise public_base_url + /wp-image.jpeg
        'max_retries'      => 3,
        'batch_size'       => 100,
    ],
    'timezone' => 'Europe/Istanbul',
];
