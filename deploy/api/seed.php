<?php
// ============================================================================
// Seed: baslangic verisi (kullanicilar, hizmetler, ayarlar, markalar, segmentler).
// Calistirma:
//   - cPanel Terminal:  php seed.php
//   - Tarayici:         https://site/api/seed.php?key=<jwt_secret>
// Idempotent: tekrar calistirmak guvenlidir.
// ============================================================================
$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($CONFIG['timezone'] ?? 'Europe/Istanbul');
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';

// Guvenlik: CLI'den serbest; web'den jwt_secret anahtari gerekir.
if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    if (($_GET['key'] ?? '') !== $CONFIG['jwt_secret']) {
        http_response_code(403);
        echo "Yetkisiz. ?key=<jwt_secret> gerekli.\n";
        exit;
    }
}

function out($m) { echo $m . "\n"; }

// --- Kullanicilar --- (giris kullanici adi veya e-posta ile; email kolonunda saklanir)
$admin = password_hash('PalmsGar.33', PASSWORD_BCRYPT);
$op = password_hash('operator123', PASSWORD_BCRYPT);
q('INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?,?,?,?,?)
   ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), role=VALUES(role)', ['Yonetici', 'admin', $admin, 'ADMIN', now_str()]);
q('INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?,?,?,?,?)
   ON DUPLICATE KEY UPDATE name=VALUES(name)', ['Operator', 'operator@washflow.local', $op, 'OPERATOR', now_str()]);
out('Kullanicilar hazir.');

// --- Hizmetler ---
$services = [
    ['Ic-Dis Yikama', 'Yikama', 350, 40],
    ['Detayli Yikama', 'Yikama', 750, 90],
    ['Motor Yikama', 'Yikama', 250, 30],
    ['Cila & Koruma', 'Koruma', 1500, 150],
    ['Ic Temizlik (Koltuk)', 'Ic Temizlik', 900, 120],
];
foreach ($services as $s) {
    $ex = q('SELECT id FROM services WHERE name=?', [$s[0]])->fetch();
    if ($ex) q('UPDATE services SET category=? WHERE id=?', [$s[1], $ex['id']]);
    else q('INSERT INTO services (name, category, price, duration_minutes, active) VALUES (?,?,?,?,1)', [$s[0], $s[1], $s[2], $s[3]]);
}
out(count($services) . ' hizmet hazir.');

// --- Sistem ayarlari ---
foreach (setting_defaults() as $key => $value) {
    q('INSERT INTO system_settings (`key`, value, updated_at) VALUES (?,?,?)
       ON DUPLICATE KEY UPDATE value=value', [$key, $value, now_str()]);
}
out('Ayarlar hazir.');

// --- Markalar ---
$popular = ['Renault', 'Fiat', 'Volkswagen', 'Ford', 'Opel', 'Toyota', 'Hyundai', 'Peugeot', 'Dacia', 'Mercedes-Benz', 'BMW', 'Audi', 'Honda', 'Citroen', 'Togg'];
$others = ['Alfa Romeo', 'BYD', 'Chery', 'Chevrolet', 'Cupra', 'DS Automobiles', 'Isuzu', 'Jaguar', 'Jeep', 'Kia', 'Land Rover', 'Lexus', 'Mazda', 'MG', 'MINI', 'Mitsubishi', 'Nissan', 'Porsche', 'Seat', 'Skoda', 'Smart', 'SsangYong', 'Subaru', 'Suzuki', 'Tesla', 'Volvo', 'Alpine', 'Maserati', 'Ferrari', 'Lamborghini', 'Bentley', 'Mahindra'];
foreach ($popular as $n) q('INSERT INTO vehicle_brands (name, is_popular, active, created_at) VALUES (?,?,1,?)
   ON DUPLICATE KEY UPDATE is_popular=VALUES(is_popular)', [$n, 1, now_str()]);
foreach ($others as $n) q('INSERT INTO vehicle_brands (name, is_popular, active, created_at) VALUES (?,?,1,?)
   ON DUPLICATE KEY UPDATE is_popular=VALUES(is_popular)', [$n, 0, now_str()]);
out((count($popular) + count($others)) . ' marka hazir.');

// --- Segmentler ---
$segments = [['HATCHBACK', 'Hatchback', 1], ['SEDAN', 'Sedan', 2], ['SUV', 'SUV', 3], ['VAN', 'Van', 4]];
foreach ($segments as $s) q('INSERT INTO vehicle_segments (code, label, sort_order, active, created_at) VALUES (?,?,?,1,?)
   ON DUPLICATE KEY UPDATE label=VALUES(label), sort_order=VALUES(sort_order)', [$s[0], $s[1], $s[2], now_str()]);
out(count($segments) . ' segment hazir.');

// --- Demo musteri + arac ---
$ex = q('SELECT id FROM customers WHERE phone=?', ['05551112233'])->fetch();
if (!$ex) {
    q('INSERT INTO customers (name, phone, allow_marketing_sms, created_at) VALUES (?,?,1,?)', ['Ahmet Demir', '05551112233', now_str()]);
    $cid = db()->lastInsertId();
    q('INSERT INTO vehicles (customer_id, plate, brand_model, segment) VALUES (?,?,?,?)', [$cid, '34ABC123', 'VW Passat', 'SEDAN']);
}
out('Demo musteri hazir.');

out('');
out('Seed tamamlandi.');
out('  ADMIN    -> kullanici adi: admin');
out('  OPERATOR -> operator@washflow.local / operator123');
