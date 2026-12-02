<?php
// ============================================================================
// Cron worker: gonderilemeyip tekrar denenecek PENDING mesajlari yollar.
// Mesajlar normalde kabulden/panodan ANLIK gider; bu sadece retry icindir.
// cPanel Cron ornegi (15 dk'da bir):
//   /usr/local/bin/php /home/palmsgar/public_html/api/cron.php >> /home/palmsgar/cron.log 2>&1
// ============================================================================
$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($CONFIG['timezone'] ?? 'Europe/Istanbul');
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';

echo "\n===== [cron] " . date('c') . " =====\n";
$limit = (int)$CONFIG['whatsapp']['batch_size'];
$pending = q('SELECT * FROM message_queue WHERE status=? AND scheduled_at <= ? ORDER BY scheduled_at ASC LIMIT ' . $limit,
    ['PENDING', now_str()])->fetchAll();

$sent = 0; $failed = 0;
foreach ($pending as $item) {
    $r = deliver_message($item);
    if (!empty($r['sent'])) $sent++; else $failed++;
}
echo "[cron] islenen:" . count($pending) . " basarili:$sent basarisiz:$failed\n";
