<?php
// ============================================================================
// WashFlow PHP backend - ortak yardimcilar.
// Node/Express + Prisma backend'inin birebir karsiligi.
// ============================================================================

// --- Tiplenmis API hatasi (Express ApiError karsiligi) ---
class ApiException extends Exception
{
    public $status;
    public $details;
    public function __construct($status, $message, $details = null)
    {
        parent::__construct($message);
        $this->status = $status;
        $this->details = $details;
    }
}

function fail($status, $message, $details = null)
{
    throw new ApiException($status, $message, $details);
}

// --- Cikti ---
function json_out($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Istek govdesi (JSON).
function body()
{
    static $cache = null;
    if ($cache === null) {
        $raw = file_get_contents('php://input');
        $cache = $raw ? (json_decode($raw, true) ?: []) : [];
    }
    return $cache;
}

function now_str()
{
    return date('Y-m-d H:i:s');
}

// MySQL DATETIME -> ISO 8601 (yerel offset'li, or. 2026-12-02T10:00:00+03:00).
function iso($dt)
{
    if ($dt === null || $dt === '') return null;
    return date('c', strtotime($dt));
}

// ---------------------------------------------------------------------------
// Metin yardimcilari (utils/text.ts karsiligi)
// ---------------------------------------------------------------------------
function to_ascii($input)
{
    $map = [
        'ç' => 'c', 'Ç' => 'C', 'ğ' => 'g', 'Ğ' => 'G', 'ı' => 'i', 'İ' => 'I',
        'ö' => 'o', 'Ö' => 'O', 'ş' => 's', 'Ş' => 'S', 'ü' => 'u', 'Ü' => 'U',
        'â' => 'a', 'Â' => 'A', 'î' => 'i', 'Î' => 'I', 'û' => 'u', 'Û' => 'U',
    ];
    $out = strtr($input, $map);
    // Kalan diakritikleri temizle (é, ñ ...).
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $out);
        if ($t !== false) $out = $t;
    }
    return $out;
}

function normalize_plate($input)
{
    $s = strtoupper(to_ascii((string)$input));
    return preg_replace('/[^A-Z0-9]/', '', $s);
}

function normalize_phone($input)
{
    $digits = preg_replace('/\D/', '', (string)$input);
    if (strpos($digits, '90') === 0) $digits = substr($digits, 2);
    if (strlen($digits) === 10 && $digits[0] === '5') $digits = '0' . $digits;
    return $digits;
}

function to_whatsapp_number($input, $countryCode = '90')
{
    $digits = preg_replace('/\D/', '', (string)$input);
    if (strpos($digits, '00') === 0) $digits = substr($digits, 2);
    if (strpos($digits, $countryCode) === 0) return $digits;
    if (strlen($digits) && $digits[0] === '0') $digits = substr($digits, 1);
    return $countryCode . $digits;
}

// "1.234,56 ₺" (tr-TR).
function fmt_try($n)
{
    return number_format((float)$n, 2, ',', '.') . ' ₺';
}

// {ad}{plaka}{hizmetler} yer tutucularini doldurur.
function render_template($template, $vars)
{
    return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
        return array_key_exists($m[1], $vars) ? $vars[$m[1]] : $m[0];
    }, (string)$template);
}

// ---------------------------------------------------------------------------
// JWT (HS256) - jsonwebtoken karsiligi (ic tutarli)
// ---------------------------------------------------------------------------
function b64url($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
function b64url_decode($data)
{
    return base64_decode(strtr($data, '-_', '+/'));
}

function jwt_sign($payload)
{
    $cfg = $GLOBALS['CONFIG'];
    $now = time();
    $payload['iat'] = $now;
    $payload['exp'] = $now + (int)$cfg['jwt_expires_hours'] * 3600;
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $seg = b64url(json_encode($header)) . '.' . b64url(json_encode($payload, JSON_UNESCAPED_UNICODE));
    $sig = hash_hmac('sha256', $seg, $cfg['jwt_secret'], true);
    return $seg . '.' . b64url($sig);
}

function jwt_verify($token)
{
    $cfg = $GLOBALS['CONFIG'];
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    list($h, $p, $s) = $parts;
    $expected = b64url(hash_hmac('sha256', "$h.$p", $cfg['jwt_secret'], true));
    if (!hash_equals($expected, $s)) return null;
    $payload = json_decode(b64url_decode($p), true);
    if (!is_array($payload)) return null;
    if (isset($payload['exp']) && time() >= $payload['exp']) return null;
    return $payload;
}

// ---------------------------------------------------------------------------
// Auth guard'lari
// ---------------------------------------------------------------------------
function auth_header_token()
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$h && function_exists('apache_request_headers')) {
        $hs = apache_request_headers();
        $h = $hs['Authorization'] ?? ($hs['authorization'] ?? '');
    }
    if (strpos($h, 'Bearer ') !== 0) return null;
    return substr($h, 7);
}

function require_auth()
{
    static $user = null;
    if ($user !== null) return $user;
    $token = auth_header_token();
    if (!$token) fail(401, 'Yetkilendirme gerekli.');
    $payload = jwt_verify($token);
    if (!$payload) fail(401, 'Oturum gecersiz veya suresi dolmus.');
    $user = [
        'id'    => (int)$payload['id'],
        'email' => $payload['email'],
        'role'  => $payload['role'],
        'name'  => $payload['name'],
    ];
    return $user;
}

function require_role($role)
{
    $u = require_auth();
    if ($u['role'] !== $role) fail(403, 'Bu islem icin yetkiniz yok.');
    return $u;
}

// ---------------------------------------------------------------------------
// Ayarlar (services/settings.service.ts karsiligi)
// ---------------------------------------------------------------------------
function setting_keys()
{
    return [
        'intakeEnabled' => 'intake_wa_enabled',
        'readyEnabled' => 'ready_wa_enabled',
        'retentionEnabled' => 'retention_wa_enabled',
        'retentionDaysThreshold' => 'retention_days_threshold',
        'retentionCooldownDays' => 'retention_cooldown_days',
        'waLang' => 'wa_lang',
        'waTplIntake' => 'wa_tpl_intake',
        'waTplReady' => 'wa_tpl_ready',
        'waTplRetention' => 'wa_tpl_retention',
        'tplIntake' => 'tpl_intake',
        'tplReady' => 'tpl_ready',
        'tplRetention' => 'tpl_retention',
        'waHeaderImageUrl' => 'wa_header_image_url',
    ];
}

function setting_defaults()
{
    return [
        'intake_wa_enabled' => 'true',
        'ready_wa_enabled' => 'true',
        'retention_wa_enabled' => 'true',
        'retention_days_threshold' => '25',
        'retention_cooldown_days' => '30',
        'wa_lang' => 'tr',
        'wa_tpl_intake' => 'intake_notification',
        'wa_tpl_ready' => 'ready_notification',
        'wa_tpl_retention' => 'retention_notification',
        'tpl_intake' => "Sn. {ad}, {plaka} plakali araciniz teslim alinmistir.\n\n{hizmetler}\n\nIslemler tamamlaninca bilgilendirilirsiniz.",
        'tpl_ready' => 'Sn. {ad}, {plaka} plakali aracinizin islemleri tamamlanmistir, teslime hazirdir. Keyifli surusler dileriz.',
        'tpl_retention' => '{plaka} temizligi ozledi! Bu haftaya ozel indirim kodunuz: TEMIZ15. Bekleriz.',
        'wa_header_image_url' => '',
    ];
}

function get_all_settings()
{
    $map = setting_defaults();
    foreach (q('SELECT `key`, value FROM system_settings')->fetchAll() as $row) {
        $map[$row['key']] = $row['value'];
    }
    return $map;
}

function get_setting($key)
{
    $row = q('SELECT value FROM system_settings WHERE `key` = ?', [$key])->fetch();
    if ($row) return $row['value'];
    $d = setting_defaults();
    return $d[$key] ?? '';
}

function get_bool_setting($key)
{
    return get_setting($key) === 'true';
}

function update_settings($patch)
{
    foreach ($patch as $key => $value) {
        if ($value === null) continue;
        q(
            'INSERT INTO system_settings (`key`, value, updated_at) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
            [$key, $value, now_str()]
        );
    }
}

// ---------------------------------------------------------------------------
// WhatsApp Cloud API gonderimi (CloudProvider.ts karsiligi)
// ---------------------------------------------------------------------------
function whatsapp_send($to, $templateName, $languageCode, $params, $headerImageUrl = null)
{
    $wa = $GLOBALS['CONFIG']['whatsapp'];

    if ($wa['provider'] === 'mock') {
        return ['success' => true, 'providerRef' => 'MOCK'];
    }
    if (empty($wa['phone_number_id']) || empty($wa['access_token'])) {
        return ['success' => false, 'error' => 'WhatsApp Cloud kimlik bilgileri (config) eksik.'];
    }

    $url = "https://graph.facebook.com/{$wa['api_version']}/{$wa['phone_number_id']}/messages";

    $components = [];
    $defaultHeader = $wa['header_image_url'] !== ''
        ? $wa['header_image_url']
        : ($GLOBALS['CONFIG']['public_base_url'] . '/wp-image.jpeg');
    $headerImg = $headerImageUrl ?: $defaultHeader;
    if ($headerImg) {
        $components[] = ['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['link' => $headerImg]]]];
    }
    if (count($params)) {
        $bodyParams = array_map(function ($t) {
            return ['type' => 'text', 'text' => (string)$t];
        }, $params);
        $components[] = ['type' => 'body', 'parameters' => $bodyParams];
    }

    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'template',
        'template' => [
            'name' => $templateName,
            'language' => ['code' => $languageCode],
            'components' => $components,
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $wa['access_token'],
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $res = curl_exec($ch);
    if ($res === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['success' => false, 'error' => "WhatsApp baglanti hatasi: $err"];
    }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = json_decode($res, true) ?: [];

    if ($code >= 200 && $code < 300 && !empty($data['messages'][0]['id'])) {
        return ['success' => true, 'providerRef' => $data['messages'][0]['id']];
    }
    if (!empty($data['error']['message'])) {
        $c = $data['error']['code'] ?? '';
        return ['success' => false, 'error' => "WhatsApp $c: {$data['error']['message']}"];
    }
    return ['success' => false, 'error' => "WhatsApp gonderim hatasi (HTTP $code)"];
}

// ---------------------------------------------------------------------------
// Mesaj kuyrugu (messageQueue.service.ts karsiligi)
// ---------------------------------------------------------------------------
function enqueue_message($phone, $type, $templateName, $languageCode, $params, $preview, $scheduledAt = null)
{
    $scheduledAt = $scheduledAt ?: now_str();
    q(
        'INSERT INTO message_queue (phone, type, template_name, language_code, params, preview, status, retries, scheduled_at, created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$phone, $type, $templateName, $languageCode, json_encode($params, JSON_UNESCAPED_UNICODE), $preview, 'PENDING', 0, $scheduledAt, now_str()]
    );
    return (int)db()->lastInsertId();
}

// INTAKE: alinan hizmetler + toplam. services = [['name'=>,'price'=>], ...]
function enqueue_intake_message($phone, $ad, $plaka, $services, $total)
{
    $K = setting_keys();
    if (!get_bool_setting($K['intakeEnabled'])) return null;
    $s = get_all_settings();
    $lines = [];
    foreach ($services as $i => $x) {
        $lines[] = ($i + 1) . '. ' . $x['name'] . ' — ' . fmt_try($x['price']);
    }
    $hizmetler = implode("\n", $lines) . "\nTOPLAM: " . fmt_try($total);
    $params = [$ad, $plaka, $hizmetler];
    $preview = render_template($s[$K['tplIntake']], ['ad' => $ad, 'plaka' => $plaka, 'hizmetler' => $hizmetler]);
    return enqueue_message($phone, 'INTAKE', $s[$K['waTplIntake']], $s[$K['waLang']], $params, $preview);
}

function enqueue_ready_message($phone, $ad, $plaka)
{
    $K = setting_keys();
    if (!get_bool_setting($K['readyEnabled'])) return null;
    $s = get_all_settings();
    $params = [$ad, $plaka];
    $preview = render_template($s[$K['tplReady']], ['ad' => $ad, 'plaka' => $plaka]);
    return enqueue_message($phone, 'READY', $s[$K['waTplReady']], $s[$K['waLang']], $params, $preview);
}

function enqueue_retention_message($phone, $ad, $plaka)
{
    $K = setting_keys();
    $s = get_all_settings();
    $params = [$plaka];
    $preview = render_template($s[$K['tplRetention']], ['ad' => $ad, 'plaka' => $plaka]);
    return enqueue_message($phone, 'RETENTION', $s[$K['waTplRetention']], $s[$K['waLang']], $params, $preview);
}

// Tek kuyruk kaydini gonderir, durumu gunceller.
function deliver_message($item)
{
    $K = setting_keys();
    $params = $item['params'] ? (json_decode($item['params'], true) ?: []) : [];
    $s = get_all_settings();
    $headerImageUrl = $s[$K['waHeaderImageUrl']] !== '' ? $s[$K['waHeaderImageUrl']] : null;
    // WhatsApp'a uluslararasi formatta numara gider.
    $to = to_whatsapp_number($item['phone'], $GLOBALS['CONFIG']['whatsapp']['country_code']);
    $res = whatsapp_send($to, $item['template_name'] ?? '', $item['language_code'], $params, $headerImageUrl);

    if ($res['success']) {
        q('UPDATE message_queue SET status=?, sent_at=?, error_log=? WHERE id=?',
            ['SENT', now_str(), $res['providerRef'] ?? null, $item['id']]);
        return ['sent' => true];
    }

    $retries = (int)$item['retries'] + 1;
    $giveUp = $retries >= (int)$GLOBALS['CONFIG']['whatsapp']['max_retries'];
    $sched = $giveUp ? $item['scheduled_at'] : date('Y-m-d H:i:s', time() + 15 * 60);
    q('UPDATE message_queue SET status=?, retries=?, error_log=?, scheduled_at=? WHERE id=?',
        [$giveUp ? 'FAILED' : 'PENDING', $retries, $res['error'] ?? 'Bilinmeyen hata', $sched, $item['id']]);
    return ['sent' => false, 'error' => $res['error'] ?? null];
}

// Anlik gonderim: tek PENDING kaydi hemen yollar.
function send_queued_message($id)
{
    if (!$id) return ['sent' => false, 'error' => 'Gonderilecek mesaj bulunamadi.'];
    $item = q('SELECT * FROM message_queue WHERE id=?', [$id])->fetch();
    if (!$item || $item['status'] !== 'PENDING') return ['sent' => false, 'error' => 'Gonderilecek mesaj bulunamadi.'];
    return deliver_message($item);
}

// ---------------------------------------------------------------------------
// Serilestiriciler (Prisma JSON ciktisiyla ayni anahtarlar/sekil)
// ---------------------------------------------------------------------------
function ser_customer($r, $vehicles = null)
{
    $o = [
        'id' => (int)$r['id'],
        'name' => $r['name'],
        'phone' => $r['phone'],
        'allowMarketingSms' => (bool)$r['allow_marketing_sms'],
        'createdAt' => iso($r['created_at']),
    ];
    if ($vehicles !== null) $o['vehicles'] = $vehicles;
    return $o;
}

function ser_vehicle($r, $customer = null)
{
    $o = [
        'id' => (int)$r['id'],
        'customerId' => (int)$r['customer_id'],
        'plate' => $r['plate'],
        'brandModel' => $r['brand_model'],
        'segment' => $r['segment'],
        'lastVisitAt' => iso($r['last_visit_at']),
    ];
    if ($customer !== null) $o['customer'] = $customer;
    return $o;
}

function ser_service($r)
{
    return [
        'id' => (int)$r['id'],
        'name' => $r['name'],
        'category' => $r['category'],
        'price' => (float)$r['price'],
        'durationMinutes' => (int)$r['duration_minutes'],
        'active' => (bool)$r['active'],
    ];
}

function ser_brand($r)
{
    return [
        'id' => (int)$r['id'],
        'name' => $r['name'],
        'isPopular' => (bool)$r['is_popular'],
        'active' => (bool)$r['active'],
        'createdAt' => iso($r['created_at']),
    ];
}

function ser_segment($r)
{
    return [
        'id' => (int)$r['id'],
        'code' => $r['code'],
        'label' => $r['label'],
        'sortOrder' => (int)$r['sort_order'],
        'active' => (bool)$r['active'],
        'createdAt' => iso($r['created_at']),
    ];
}

function ser_message_log($r)
{
    return [
        'id' => (int)$r['id'],
        'phone' => $r['phone'],
        'type' => $r['type'],
        'templateName' => $r['template_name'],
        'languageCode' => $r['language_code'],
        'params' => $r['params'] ? (json_decode($r['params'], true) ?: null) : null,
        'preview' => $r['preview'],
        'status' => $r['status'],
        'retries' => (int)$r['retries'],
        'errorLog' => $r['error_log'],
        'scheduledAt' => iso($r['scheduled_at']),
        'sentAt' => iso($r['sent_at']),
        'createdAt' => iso($r['created_at']),
    ];
}

// Tam bilet (vehicle+customer + services[].service) - Prisma ticketInclude karsiligi.
function ticket_full($id)
{
    $t = q('SELECT * FROM job_tickets WHERE id=?', [$id])->fetch();
    if (!$t) return null;
    return ser_ticket_row($t);
}

function ser_ticket_row($t)
{
    $v = q('SELECT * FROM vehicles WHERE id=?', [$t['vehicle_id']])->fetch();
    $c = q('SELECT * FROM customers WHERE id=?', [$v['customer_id']])->fetch();
    $vehicle = ser_vehicle($v, ser_customer($c));

    $rows = q(
        'SELECT jts.id, jts.service_id, jts.price,
                s.id s_id, s.name s_name, s.category s_category, s.price s_price,
                s.duration_minutes s_dur, s.active s_active
         FROM job_ticket_services jts JOIN services s ON s.id = jts.service_id
         WHERE jts.ticket_id = ? ORDER BY jts.id ASC',
        [$t['id']]
    )->fetchAll();
    $services = array_map(function ($r) {
        return [
            'id' => (int)$r['id'],
            'serviceId' => (int)$r['service_id'],
            'price' => (float)$r['price'],
            'service' => [
                'id' => (int)$r['s_id'],
                'name' => $r['s_name'],
                'category' => $r['s_category'],
                'price' => (float)$r['s_price'],
                'durationMinutes' => (int)$r['s_dur'],
                'active' => (bool)$r['s_active'],
            ],
        ];
    }, $rows);

    return [
        'id' => (int)$t['id'],
        'ticketCode' => $t['ticket_code'],
        'status' => $t['status'],
        'totalPrice' => (float)$t['total_price'],
        'notes' => $t['notes'],
        'trackingToken' => $t['tracking_token'],
        'estimatedReadyAt' => iso($t['estimated_ready_at']),
        'createdAt' => iso($t['created_at']),
        'completedAt' => iso($t['completed_at']),
        'vehicle' => $vehicle,
        'services' => $services,
    ];
}

// ---------------------------------------------------------------------------
// Kod uretimi (utils/codes.ts karsiligi)
// ---------------------------------------------------------------------------
function generate_tracking_token($length = 5)
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $max = strlen($alphabet) - 1;
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $token = '';
        for ($i = 0; $i < $length; $i++) $token .= $alphabet[random_int(0, $max)];
        $exists = q('SELECT 1 FROM job_tickets WHERE tracking_token=?', [$token])->fetch();
        if (!$exists) return $token;
    }
    return generate_tracking_token($length + 1);
}

function generate_ticket_code()
{
    $row = q("SELECT ticket_code FROM job_tickets WHERE ticket_code LIKE 'WO-%' ORDER BY id DESC LIMIT 1")->fetch();
    $next = 1000;
    if ($row) {
        $parsed = (int)str_replace('WO-', '', $row['ticket_code']);
        if ($parsed) $next = $parsed + 1;
    }
    return 'WO-' . $next;
}
