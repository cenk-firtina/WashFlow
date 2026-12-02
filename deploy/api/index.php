<?php
// ============================================================================
// WashFlow / Palms Garage - PHP API on controller (router).
// Tum /api/* istekleri buraya duser (bkz. api/.htaccess).
// ============================================================================

$cfgFile = __DIR__ . '/config.php';
if (!file_exists($cfgFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'config.php yok. config.example.php dosyasini config.php olarak kopyalayip doldurun.']);
    exit;
}
$CONFIG = require $cfgFile;
date_default_timezone_set($CONFIG['timezone'] ?? 'Europe/Istanbul');

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';

// --- Yol + metot ---
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// /api onekini ayikla.
$path = preg_replace('#^.*?/api#', '', $uri);
$path = '/' . trim($path, '/');

// --- Yardimci: gun araligi ---
function day_range($dateStr)
{
    $base = $dateStr ? strtotime($dateStr . ' 00:00:00') : strtotime('today');
    if ($base === false) $base = strtotime('today');
    $start = date('Y-m-d 00:00:00', $base);
    $end = date('Y-m-d 00:00:00', strtotime($start . ' +1 day'));
    return [$start, $end];
}

function customer_with_vehicles($id)
{
    $c = q('SELECT * FROM customers WHERE id=?', [$id])->fetch();
    if (!$c) return null;
    $vs = q('SELECT * FROM vehicles WHERE customer_id=? ORDER BY id ASC', [$id])->fetchAll();
    $vehicles = array_map('ser_vehicle', $vs);
    return ser_customer($c, $vehicles);
}

// --- Router ---
try {
    // ===================== HEALTH =====================
    if ($method === 'GET' && $path === '/health') {
        json_out(['ok' => true, 'time' => date('c')]);
    }

    // ===================== AUTH =====================
    if ($method === 'POST' && $path === '/auth/login') {
        $b = body();
        // Kimlik: kullanici adi veya e-posta (users.email kolonunda saklanir).
        $email = trim(strtolower($b['email'] ?? ''));
        $password = (string)($b['password'] ?? '');
        if ($email === '') fail(422, 'Gecersiz veri.', [['path' => 'email', 'message' => 'Kullanici adi zorunlu.']]);
        if ($password === '') fail(422, 'Gecersiz veri.', [['path' => 'password', 'message' => 'Sifre zorunlu.']]);

        $user = q('SELECT * FROM users WHERE email=?', [$email])->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) fail(401, 'Kullanici adi veya sifre hatali.');
        $authUser = ['id' => (int)$user['id'], 'email' => $user['email'], 'role' => $user['role'], 'name' => $user['name']];
        json_out(['token' => jwt_sign($authUser), 'user' => $authUser]);
    }

    if ($method === 'GET' && $path === '/auth/me') {
        json_out(['user' => require_auth()]);
    }

    // ===================== CUSTOMERS =====================
    if ($path === '/customers' || preg_match('#^/customers/(\d+)$#', $path, $cm)) {
        require_auth();

        if ($method === 'GET' && $path === '/customers') {
            $query = isset($_GET['query']) ? trim($_GET['query']) : '';
            if ($query !== '') {
                $phoneTerm = normalize_phone($query) ?: $query;
                $rows = q(
                    'SELECT * FROM customers WHERE name LIKE ? OR phone LIKE ? ORDER BY created_at DESC LIMIT 20',
                    ['%' . $query . '%', '%' . $phoneTerm . '%']
                )->fetchAll();
            } else {
                $rows = q('SELECT * FROM customers ORDER BY created_at DESC LIMIT 20')->fetchAll();
            }
            $out = array_map(function ($c) {
                $vs = q('SELECT * FROM vehicles WHERE customer_id=? ORDER BY id ASC', [$c['id']])->fetchAll();
                return ser_customer($c, array_map('ser_vehicle', $vs));
            }, $rows);
            json_out($out);
        }

        if ($method === 'POST' && $path === '/customers') {
            $b = body();
            $name = trim($b['name'] ?? '');
            $phone = $b['phone'] ?? '';
            if (mb_strlen($name) < 2) fail(422, 'Gecersiz veri.', [['path' => 'name', 'message' => 'Ad en az 2 karakter.']]);
            if (strlen(preg_replace('/\D/', '', $phone)) < 10) fail(422, 'Gecersiz veri.', [['path' => 'phone', 'message' => 'Gecerli bir telefon girin.']]);

            db()->beginTransaction();
            q('INSERT INTO customers (name, phone, allow_marketing_sms, created_at) VALUES (?,?,?,?)',
                [$name, normalize_phone($phone), array_key_exists('allowMarketingSms', $b) ? (int)(bool)$b['allowMarketingSms'] : 1, now_str()]);
            $cid = (int)db()->lastInsertId();
            if (!empty($b['vehicle']) && !empty($b['vehicle']['plate'])) {
                $v = $b['vehicle'];
                q('INSERT INTO vehicles (customer_id, plate, brand_model, segment) VALUES (?,?,?,?)',
                    [$cid, normalize_plate($v['plate']), isset($v['brandModel']) && trim($v['brandModel']) !== '' ? trim($v['brandModel']) : null, $v['segment'] ?? 'SEDAN']);
            }
            db()->commit();
            json_out(customer_with_vehicles($cid), 201);
        }

        if ($method === 'GET' && isset($cm)) {
            $c = customer_with_vehicles((int)$cm[1]);
            if (!$c) fail(404, 'Musteri bulunamadi.');
            json_out($c);
        }

        if ($method === 'PATCH' && isset($cm)) {
            $b = body();
            $sets = [];
            $args = [];
            if (array_key_exists('name', $b)) { $sets[] = 'name=?'; $args[] = trim($b['name']); }
            if (array_key_exists('phone', $b)) { $sets[] = 'phone=?'; $args[] = normalize_phone($b['phone']); }
            if (array_key_exists('allowMarketingSms', $b)) { $sets[] = 'allow_marketing_sms=?'; $args[] = (int)(bool)$b['allowMarketingSms']; }
            if ($sets) {
                $args[] = (int)$cm[1];
                q('UPDATE customers SET ' . implode(',', $sets) . ' WHERE id=?', $args);
            }
            $c = customer_with_vehicles((int)$cm[1]);
            if (!$c) fail(404, 'Musteri bulunamadi.');
            json_out($c);
        }
    }

    // ===================== VEHICLES =====================
    if ($method === 'GET' && $path === '/vehicles/lookup') {
        require_auth();
        $plate = normalize_plate($_GET['plate'] ?? '');
        if (!$plate) json_out(['found' => false, 'vehicle' => null]);
        $v = q('SELECT * FROM vehicles WHERE plate=?', [$plate])->fetch();
        if (!$v) json_out(['found' => false, 'vehicle' => null]);
        $c = q('SELECT * FROM customers WHERE id=?', [$v['customer_id']])->fetch();
        json_out(['found' => true, 'vehicle' => ser_vehicle($v, ser_customer($c))]);
    }

    if ($method === 'GET' && $path === '/vehicles/history') {
        require_auth();
        $plate = normalize_plate($_GET['plate'] ?? '');
        if (!$plate) json_out(['found' => false, 'report' => null]);
        $v = q('SELECT * FROM vehicles WHERE plate=?', [$plate])->fetch();
        if (!$v) json_out(['found' => false, 'report' => null]);
        $c = q('SELECT * FROM customers WHERE id=?', [$v['customer_id']])->fetch();

        $tickets = q("SELECT * FROM job_tickets WHERE vehicle_id=? AND status<>'CANCELLED' ORDER BY created_at ASC", [$v['id']])->fetchAll();
        $DAY = 86400;
        $visitsAsc = [];
        foreach ($tickets as $i => $t) {
            $prev = $i > 0 ? $tickets[$i - 1] : null;
            $interval = $prev ? (int)round((strtotime($t['created_at']) - strtotime($prev['created_at'])) / $DAY) : null;
            $svc = q('SELECT s.name FROM job_ticket_services jts JOIN services s ON s.id=jts.service_id WHERE jts.ticket_id=?', [$t['id']])->fetchAll();
            $visitsAsc[] = [
                'id' => (int)$t['id'],
                'ticketCode' => $t['ticket_code'],
                'date' => iso($t['created_at']),
                'completedAt' => iso($t['completed_at']),
                'status' => $t['status'],
                'services' => array_map(function ($r) { return $r['name']; }, $svc),
                'totalPrice' => (float)$t['total_price'],
                'intervalDays' => $interval,
            ];
        }
        $intervals = array_values(array_filter(array_map(function ($v) { return $v['intervalDays']; }, $visitsAsc), function ($x) { return $x !== null; }));
        $avg = count($intervals) ? (int)round(array_sum($intervals) / count($intervals)) : null;
        $totalSpent = array_sum(array_map(function ($t) { return (float)$t['total_price']; }, $tickets));
        $report = [
            'vehicle' => ['id' => (int)$v['id'], 'plate' => $v['plate'], 'brandModel' => $v['brand_model'], 'segment' => $v['segment']],
            'customer' => ['id' => (int)$c['id'], 'name' => $c['name'], 'phone' => $c['phone']],
            'visitCount' => count($tickets),
            'firstVisit' => $tickets ? iso($tickets[0]['created_at']) : null,
            'lastVisit' => $tickets ? iso($tickets[count($tickets) - 1]['created_at']) : null,
            'totalSpent' => $totalSpent,
            'avgIntervalDays' => $avg,
            'visits' => array_reverse($visitsAsc),
        ];
        json_out(['found' => true, 'report' => $report]);
    }

    if ($method === 'GET' && $path === '/vehicles') {
        require_auth();
        $query = isset($_GET['query']) ? normalize_plate($_GET['query']) : '';
        if ($query !== '') {
            $rows = q('SELECT * FROM vehicles WHERE plate LIKE ? ORDER BY last_visit_at DESC LIMIT 50', ['%' . $query . '%'])->fetchAll();
        } else {
            $rows = q('SELECT * FROM vehicles ORDER BY last_visit_at DESC LIMIT 50')->fetchAll();
        }
        $out = array_map(function ($v) {
            $c = q('SELECT * FROM customers WHERE id=?', [$v['customer_id']])->fetch();
            return ser_vehicle($v, ser_customer($c));
        }, $rows);
        json_out($out);
    }

    // ===================== SERVICES =====================
    if ($path === '/services' || preg_match('#^/services/(\d+)$#', $path, $sm)) {
        require_auth();

        if ($method === 'GET' && $path === '/services') {
            $where = (isset($_GET['all']) && $_GET['all'] === 'true') ? '' : 'WHERE active=1';
            $rows = q("SELECT * FROM services $where ORDER BY name ASC")->fetchAll();
            json_out(array_map('ser_service', $rows));
        }
        if ($method === 'POST' && $path === '/services') {
            require_role('ADMIN');
            $b = body();
            if (mb_strlen(trim($b['name'] ?? '')) < 2) fail(422, 'Gecersiz veri.', [['path' => 'name', 'message' => 'Hizmet adi en az 2 karakter.']]);
            if (!isset($b['price']) || $b['price'] < 0) fail(422, 'Gecersiz veri.', [['path' => 'price', 'message' => 'Fiyat negatif olamaz.']]);
            if (!isset($b['durationMinutes']) || (int)$b['durationMinutes'] <= 0) fail(422, 'Gecersiz veri.', [['path' => 'durationMinutes', 'message' => 'Sure pozitif olmali.']]);
            q('INSERT INTO services (name, category, price, duration_minutes, active) VALUES (?,?,?,?,?)',
                [trim($b['name']), trim($b['category'] ?? 'Genel') ?: 'Genel', (float)$b['price'], (int)$b['durationMinutes'], array_key_exists('active', $b) ? (int)(bool)$b['active'] : 1]);
            json_out(ser_service(q('SELECT * FROM services WHERE id=?', [db()->lastInsertId()])->fetch()), 201);
        }
        if ($method === 'PATCH' && isset($sm)) {
            require_role('ADMIN');
            $b = body();
            $sets = []; $args = [];
            if (array_key_exists('name', $b)) { $sets[] = 'name=?'; $args[] = trim($b['name']); }
            if (array_key_exists('category', $b)) { $sets[] = 'category=?'; $args[] = trim($b['category']); }
            if (array_key_exists('price', $b)) { $sets[] = 'price=?'; $args[] = (float)$b['price']; }
            if (array_key_exists('durationMinutes', $b)) { $sets[] = 'duration_minutes=?'; $args[] = (int)$b['durationMinutes']; }
            if (array_key_exists('active', $b)) { $sets[] = 'active=?'; $args[] = (int)(bool)$b['active']; }
            if ($sets) { $args[] = (int)$sm[1]; q('UPDATE services SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
            $r = q('SELECT * FROM services WHERE id=?', [(int)$sm[1]])->fetch();
            if (!$r) fail(404, 'Kayit bulunamadi.');
            json_out(ser_service($r));
        }
        if ($method === 'DELETE' && isset($sm)) {
            require_role('ADMIN');
            q('UPDATE services SET active=0 WHERE id=?', [(int)$sm[1]]);
            http_response_code(204);
            exit;
        }
    }

    // ===================== BRANDS =====================
    if ($path === '/brands' || preg_match('#^/brands/(\d+)$#', $path, $bm)) {
        require_auth();
        if ($method === 'GET' && $path === '/brands') {
            $where = (isset($_GET['all']) && $_GET['all'] === 'true') ? '' : 'WHERE active=1';
            $rows = q("SELECT * FROM vehicle_brands $where ORDER BY is_popular DESC, name ASC")->fetchAll();
            json_out(array_map('ser_brand', $rows));
        }
        if ($method === 'POST' && $path === '/brands') {
            require_role('ADMIN');
            $b = body();
            if (trim($b['name'] ?? '') === '') fail(422, 'Gecersiz veri.', [['path' => 'name', 'message' => 'Marka adi zorunlu.']]);
            q('INSERT INTO vehicle_brands (name, is_popular, active, created_at) VALUES (?,?,?,?)',
                [trim($b['name']), array_key_exists('isPopular', $b) ? (int)(bool)$b['isPopular'] : 0, array_key_exists('active', $b) ? (int)(bool)$b['active'] : 1, now_str()]);
            json_out(ser_brand(q('SELECT * FROM vehicle_brands WHERE id=?', [db()->lastInsertId()])->fetch()), 201);
        }
        if ($method === 'PATCH' && isset($bm)) {
            require_role('ADMIN');
            $b = body();
            $sets = []; $args = [];
            if (array_key_exists('name', $b)) { $sets[] = 'name=?'; $args[] = trim($b['name']); }
            if (array_key_exists('isPopular', $b)) { $sets[] = 'is_popular=?'; $args[] = (int)(bool)$b['isPopular']; }
            if (array_key_exists('active', $b)) { $sets[] = 'active=?'; $args[] = (int)(bool)$b['active']; }
            if ($sets) { $args[] = (int)$bm[1]; q('UPDATE vehicle_brands SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
            $r = q('SELECT * FROM vehicle_brands WHERE id=?', [(int)$bm[1]])->fetch();
            if (!$r) fail(404, 'Kayit bulunamadi.');
            json_out(ser_brand($r));
        }
        if ($method === 'DELETE' && isset($bm)) {
            require_role('ADMIN');
            q('UPDATE vehicle_brands SET active=0 WHERE id=?', [(int)$bm[1]]);
            http_response_code(204);
            exit;
        }
    }

    // ===================== SEGMENTS =====================
    if ($path === '/segments' || preg_match('#^/segments/(\d+)$#', $path, $gm)) {
        require_auth();
        if ($method === 'GET' && $path === '/segments') {
            $where = (isset($_GET['all']) && $_GET['all'] === 'true') ? '' : 'WHERE active=1';
            $rows = q("SELECT * FROM vehicle_segments $where ORDER BY sort_order ASC, code ASC")->fetchAll();
            json_out(array_map('ser_segment', $rows));
        }
        if ($method === 'POST' && $path === '/segments') {
            require_role('ADMIN');
            $b = body();
            $code = strtoupper(trim($b['code'] ?? ''));
            if ($code === '') fail(422, 'Gecersiz veri.', [['path' => 'code', 'message' => 'Kod zorunlu.']]);
            if (trim($b['label'] ?? '') === '') fail(422, 'Gecersiz veri.', [['path' => 'label', 'message' => 'Etiket zorunlu.']]);
            q('INSERT INTO vehicle_segments (code, label, sort_order, active, created_at) VALUES (?,?,?,?,?)',
                [$code, trim($b['label']), array_key_exists('sortOrder', $b) ? (int)$b['sortOrder'] : 0, array_key_exists('active', $b) ? (int)(bool)$b['active'] : 1, now_str()]);
            json_out(ser_segment(q('SELECT * FROM vehicle_segments WHERE id=?', [db()->lastInsertId()])->fetch()), 201);
        }
        if ($method === 'PATCH' && isset($gm)) {
            require_role('ADMIN');
            $b = body();
            $sets = []; $args = [];
            if (array_key_exists('code', $b)) { $sets[] = 'code=?'; $args[] = strtoupper(trim($b['code'])); }
            if (array_key_exists('label', $b)) { $sets[] = 'label=?'; $args[] = trim($b['label']); }
            if (array_key_exists('sortOrder', $b)) { $sets[] = 'sort_order=?'; $args[] = (int)$b['sortOrder']; }
            if (array_key_exists('active', $b)) { $sets[] = 'active=?'; $args[] = (int)(bool)$b['active']; }
            if ($sets) { $args[] = (int)$gm[1]; q('UPDATE vehicle_segments SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
            $r = q('SELECT * FROM vehicle_segments WHERE id=?', [(int)$gm[1]])->fetch();
            if (!$r) fail(404, 'Kayit bulunamadi.');
            json_out(ser_segment($r));
        }
        if ($method === 'DELETE' && isset($gm)) {
            require_role('ADMIN');
            $id = (int)$gm[1];
            $seg = q('SELECT * FROM vehicle_segments WHERE id=?', [$id])->fetch();
            if (!$seg) fail(404, 'Segment bulunamadi.');
            $inUse = (int)q('SELECT COUNT(*) c FROM vehicles WHERE segment=?', [$seg['code']])->fetch()['c'];
            if ($inUse > 0) fail(409, "Bu segment $inUse araçta kullanılıyor; silmek yerine pasifleştirin.");
            q('DELETE FROM vehicle_segments WHERE id=?', [$id]);
            http_response_code(204);
            exit;
        }
    }

    // ===================== TICKETS =====================
    if ($method === 'GET' && $path === '/tickets/board') {
        require_auth();
        $rows = q("SELECT * FROM job_tickets WHERE status='QUEUED' ORDER BY created_at ASC")->fetchAll();
        json_out(array_map('ser_ticket_row', $rows));
    }

    if ($method === 'GET' && $path === '/tickets/completed') {
        require_auth();
        list($start, $end) = day_range(isset($_GET['date']) ? $_GET['date'] : null);
        $rows = q("SELECT * FROM job_tickets WHERE status='COMPLETED' AND completed_at >= ? AND completed_at < ? ORDER BY completed_at DESC", [$start, $end])->fetchAll();
        json_out(array_map('ser_ticket_row', $rows));
    }

    if ($method === 'POST' && $path === '/tickets') {
        require_auth();
        $b = body();
        $plate = normalize_plate($b['plate'] ?? '');
        if (!$plate) fail(422, 'Plaka gecersiz.');
        $serviceIds = $b['serviceIds'] ?? [];
        if (!is_array($serviceIds) || count($serviceIds) === 0) fail(422, 'En az bir hizmet secmelisiniz.');
        $serviceIds = array_values(array_unique(array_map('intval', $serviceIds)));

        $in = implode(',', array_fill(0, count($serviceIds), '?'));
        $services = q("SELECT * FROM services WHERE id IN ($in) AND active=1", $serviceIds)->fetchAll();
        if (count($services) !== count($serviceIds)) fail(422, 'Secilen hizmetlerden bazilari gecersiz.');

        $totalPrice = 0; $totalMinutes = 0;
        foreach ($services as $s) { $totalPrice += (float)$s['price']; $totalMinutes += (int)$s['duration_minutes']; }
        $estimatedReadyAt = date('Y-m-d H:i:s', time() + $totalMinutes * 60);
        $ticketCode = generate_ticket_code();
        $trackingToken = generate_tracking_token();

        $cust = $b['customer'] ?? [];
        db()->beginTransaction();

        $vehicle = q('SELECT * FROM vehicles WHERE plate=?', [$plate])->fetch();
        if ($vehicle) {
            $brand = (isset($b['brandModel']) && trim($b['brandModel']) !== '') ? trim($b['brandModel']) : $vehicle['brand_model'];
            $segment = $b['segment'] ?? $vehicle['segment'];
            q('UPDATE vehicles SET brand_model=?, segment=?, last_visit_at=? WHERE id=?', [$brand, $segment, now_str(), $vehicle['id']]);
            $vehicleId = (int)$vehicle['id'];
        } else {
            $customerId = isset($cust['id']) ? (int)$cust['id'] : null;
            if (!$customerId) {
                if (empty($cust['name']) || empty($cust['phone'])) { db()->rollBack(); fail(422, 'Yeni musteri icin ad ve telefon zorunlu.'); }
                q('INSERT INTO customers (name, phone, allow_marketing_sms, created_at) VALUES (?,?,?,?)',
                    [trim($cust['name']), normalize_phone($cust['phone']), array_key_exists('allowMarketingSms', $cust) ? (int)(bool)$cust['allowMarketingSms'] : 1, now_str()]);
                $customerId = (int)db()->lastInsertId();
            }
            q('INSERT INTO vehicles (customer_id, plate, brand_model, segment, last_visit_at) VALUES (?,?,?,?,?)',
                [$customerId, $plate, (isset($b['brandModel']) && trim($b['brandModel']) !== '') ? trim($b['brandModel']) : null, $b['segment'] ?? 'SEDAN', now_str()]);
            $vehicleId = (int)db()->lastInsertId();
        }

        q('INSERT INTO job_tickets (ticket_code, vehicle_id, status, total_price, notes, tracking_token, estimated_ready_at, created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$ticketCode, $vehicleId, 'QUEUED', $totalPrice, (isset($b['notes']) && trim($b['notes']) !== '') ? trim($b['notes']) : null, $trackingToken, $estimatedReadyAt, now_str()]);
        $ticketId = (int)db()->lastInsertId();
        foreach ($services as $s) {
            q('INSERT INTO job_ticket_services (ticket_id, service_id, price) VALUES (?,?,?)', [$ticketId, (int)$s['id'], (float)$s['price']]);
        }
        db()->commit();

        $full = ticket_full($ticketId);

        // INTAKE WhatsApp (toggle aciksa) kuyruga ekle + anlik gonder.
        $svcForMsg = array_map(function ($ts) { return ['name' => $ts['service']['name'], 'price' => $ts['price']]; }, $full['services']);
        $rowId = enqueue_intake_message($full['vehicle']['customer']['phone'], $full['vehicle']['customer']['name'], $full['vehicle']['plate'], $svcForMsg, $full['totalPrice']);
        if ($rowId) send_queued_message($rowId);

        json_out($full, 201);
    }

    if (preg_match('#^/tickets/(\d+)$#', $path, $tm) && $method === 'GET') {
        require_auth();
        $t = ticket_full((int)$tm[1]);
        if (!$t) fail(404, 'Bilet bulunamadi.');
        json_out($t);
    }

    if (preg_match('#^/tickets/(\d+)/status$#', $path, $tsm) && $method === 'PATCH') {
        require_auth();
        $b = body();
        $status = $b['status'] ?? '';
        $valid = ['QUEUED', 'WASHING', 'DETAILING', 'READY', 'COMPLETED', 'CANCELLED'];
        if (!in_array($status, $valid, true)) fail(422, 'Gecersiz veri.', [['path' => 'status', 'message' => 'Gecersiz durum.']]);
        $cur = q('SELECT * FROM job_tickets WHERE id=?', [(int)$tsm[1]])->fetch();
        if (!$cur) fail(404, 'Bilet bulunamadi.');
        $completedAt = $status === 'COMPLETED' ? now_str() : $cur['completed_at'];
        q('UPDATE job_tickets SET status=?, completed_at=? WHERE id=?', [$status, $completedAt, (int)$tsm[1]]);
        json_out(ticket_full((int)$tsm[1]));
    }

    if (preg_match('#^/tickets/(\d+)/notify$#', $path, $tnm) && $method === 'POST') {
        require_auth();
        $b = body();
        $kind = $b['kind'] ?? '';
        if (!in_array($kind, ['INTAKE', 'READY'], true)) fail(422, 'Gecersiz veri.', [['path' => 'kind', 'message' => 'Gecersiz tur.']]);
        $t = ticket_full((int)$tnm[1]);
        if (!$t) fail(404, 'Bilet bulunamadi.');
        $phone = $t['vehicle']['customer']['phone'];
        $ad = $t['vehicle']['customer']['name'];
        $plaka = $t['vehicle']['plate'];
        if ($kind === 'READY') {
            $rowId = enqueue_ready_message($phone, $ad, $plaka);
        } else {
            $svcForMsg = array_map(function ($ts) { return ['name' => $ts['service']['name'], 'price' => $ts['price']]; }, $t['services']);
            $rowId = enqueue_intake_message($phone, $ad, $plaka, $svcForMsg, $t['totalPrice']);
        }
        if (!$rowId) json_out(['queued' => false, 'sent' => false, 'error' => 'Bu bildirim türü ayarlardan kapalı.']);
        $r = send_queued_message($rowId);
        json_out(['queued' => true, 'sent' => $r['sent'], 'error' => $r['error'] ?? null]);
    }

    // ===================== TRACKING (PUBLIC) =====================
    if (preg_match('#^/tracking/([^/]+)$#', $path, $trm) && $method === 'GET') {
        $t = q('SELECT * FROM job_tickets WHERE tracking_token=?', [$trm[1]])->fetch();
        if (!$t) fail(404, 'Takip kaydi bulunamadi.');
        $v = q('SELECT * FROM vehicles WHERE id=?', [$t['vehicle_id']])->fetch();
        $c = q('SELECT * FROM customers WHERE id=?', [$v['customer_id']])->fetch();
        $svc = q('SELECT s.name FROM job_ticket_services jts JOIN services s ON s.id=jts.service_id WHERE jts.ticket_id=?', [$t['id']])->fetchAll();

        $STEP_ORDER = [['key' => 'QUEUED', 'label' => 'Kabul Edildi'], ['key' => 'READY', 'label' => 'Teslime Hazır']];
        $LABELS = ['QUEUED' => 'Sırada', 'WASHING' => 'Yıkamada', 'DETAILING' => 'Kurulama / Detay', 'READY' => 'Teslime Hazır', 'COMPLETED' => 'Teslim Edildi', 'CANCELLED' => 'İptal Edildi'];
        $activeIndex = -1;
        foreach ($STEP_ORDER as $i => $s) if ($s['key'] === $t['status']) { $activeIndex = $i; break; }
        $isCompleted = $t['status'] === 'COMPLETED';
        $isCancelled = $t['status'] === 'CANCELLED';
        $steps = [];
        foreach ($STEP_ORDER as $index => $step) {
            $steps[] = [
                'key' => $step['key'],
                'label' => $step['label'],
                'done' => $isCompleted ? true : $activeIndex > $index,
                'current' => !$isCompleted && !$isCancelled && $activeIndex === $index,
            ];
        }
        $remaining = null;
        if ($t['estimated_ready_at'] && !$isCompleted && !$isCancelled && $t['status'] !== 'READY') {
            $remaining = max(0, (int)round((strtotime($t['estimated_ready_at']) - time()) / 60));
        }
        // Ad maskeleme: "Mehmet Yilmaz" -> "Mehmet Y."
        $parts = preg_split('/\s+/', trim($c['name']));
        $masked = count($parts) === 1 ? $parts[0] : $parts[0] . ' ' . mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)) . '.';

        json_out([
            'ticketCode' => $t['ticket_code'],
            'customerName' => $masked,
            'plate' => $v['plate'],
            'brandModel' => $v['brand_model'],
            'status' => $t['status'],
            'statusLabel' => $LABELS[$t['status']],
            'isCompleted' => $isCompleted,
            'isCancelled' => $isCancelled,
            'services' => array_map(function ($r) { return $r['name']; }, $svc),
            'estimatedReadyAt' => iso($t['estimated_ready_at']),
            'remainingMinutes' => $remaining,
            'steps' => $steps,
            'createdAt' => iso($t['created_at']),
        ]);
    }

    // ===================== SETTINGS =====================
    if ($method === 'GET' && $path === '/settings/header-image') {
        // Public: yuklenen header gorselini servis eder.
        $dir = __DIR__ . '/uploads';
        $file = null;
        if (is_dir($dir)) {
            foreach (scandir($dir) as $f) if (strpos($f, 'header.') === 0) { $file = $dir . '/' . $f; break; }
        }
        if (!$file || !is_file($file)) fail(404, 'Gorsel yok.');
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=300');
        readfile($file);
        exit;
    }

    if ($path === '/settings/header-image' && in_array($method, ['POST', 'DELETE'], true)) {
        require_role('ADMIN');
        $K = setting_keys();
        $dir = __DIR__ . '/uploads';

        if ($method === 'DELETE') {
            if (is_dir($dir)) foreach (scandir($dir) as $f) if (strpos($f, 'header.') === 0) @unlink($dir . '/' . $f);
            update_settings([$K['waHeaderImageUrl'] => '']);
            json_out(['url' => '']);
        }

        $b = body();
        $dataUrl = $b['dataUrl'] ?? '';
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $dataUrl, $mm)) fail(400, 'Gecersiz gorsel (jpeg/png/webp olmali).');
        $extByMime = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
        $mime = 'image/' . $mm[1];
        $ext = $extByMime[$mime];
        $raw = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1));
        if ($raw === false || strlen($raw) === 0) fail(400, 'Bos gorsel.');
        if (strlen($raw) > 5 * 1024 * 1024) fail(400, 'Gorsel 5MB sinirini asiyor.');
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        foreach (scandir($dir) as $f) if (strpos($f, 'header.') === 0) @unlink($dir . '/' . $f);
        file_put_contents($dir . '/header' . $ext, $raw);
        $url = $CONFIG['public_base_url'] . '/api/settings/header-image?v=' . time();
        update_settings([$K['waHeaderImageUrl'] => $url]);
        json_out(['url' => $url]);
    }

    if ($method === 'GET' && $path === '/settings') {
        require_auth();
        json_out(get_all_settings());
    }

    if ($method === 'PATCH' && $path === '/settings') {
        require_role('ADMIN');
        $b = body();
        $allowed = array_values(setting_keys());
        // Header image anahtari PATCH ile degismez (ayri uclar yonetir).
        $allowed = array_filter($allowed, function ($k) { return $k !== 'wa_header_image_url'; });
        $patch = [];
        foreach ($allowed as $k) if (array_key_exists($k, $b)) $patch[$k] = (string)$b[$k];
        update_settings($patch);
        json_out(get_all_settings());
    }

    // ===================== DASHBOARD =====================
    if ($method === 'GET' && $path === '/dashboard/summary') {
        require_auth();
        list($start, $end) = day_range(isset($_GET['date']) ? $_GET['date'] : null);
        $revenue = (float)(q("SELECT COALESCE(SUM(total_price),0) s FROM job_tickets WHERE status='COMPLETED' AND completed_at >= ? AND completed_at < ?", [$start, $end])->fetch()['s']);
        $completedCount = (int)q("SELECT COUNT(*) c FROM job_tickets WHERE status='COMPLETED' AND completed_at >= ? AND completed_at < ?", [$start, $end])->fetch()['c'];
        $intakeCount = (int)q('SELECT COUNT(*) c FROM job_tickets WHERE created_at >= ? AND created_at < ?', [$start, $end])->fetch()['c'];
        $activeCount = (int)q("SELECT COUNT(*) c FROM job_tickets WHERE status='QUEUED'")->fetch()['c'];
        $counts = ['PENDING' => 0, 'SENT' => 0, 'FAILED' => 0];
        foreach (q('SELECT status, COUNT(*) c FROM message_queue WHERE created_at >= ? AND created_at < ? GROUP BY status', [$start, $end])->fetchAll() as $g) {
            $counts[$g['status']] = (int)$g['c'];
        }
        json_out([
            'date' => substr($start, 0, 10),
            'revenue' => $revenue,
            'completedCount' => $completedCount,
            'intakeCount' => $intakeCount,
            'activeCount' => $activeCount,
            'messages' => ['PENDING' => $counts['PENDING'], 'SENT' => $counts['SENT'], 'FAILED' => $counts['FAILED'], 'total' => $counts['PENDING'] + $counts['SENT'] + $counts['FAILED']],
        ]);
    }

    if ($method === 'GET' && $path === '/dashboard/messages') {
        require_auth();
        $where = []; $args = [];
        if (isset($_GET['status'])) { $where[] = 'status=?'; $args[] = $_GET['status']; }
        if (isset($_GET['type'])) { $where[] = 'type=?'; $args[] = $_GET['type']; }
        $limit = min((int)($_GET['limit'] ?? 100) ?: 100, 500);
        $sql = 'SELECT * FROM message_queue';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY created_at DESC LIMIT ' . $limit;
        $rows = q($sql, $args)->fetchAll();
        json_out(array_map('ser_message_log', $rows));
    }

    // --- Eslesme yok ---
    fail(404, 'Kaynak bulunamadi.');

} catch (ApiException $e) {
    $body = ['error' => $e->getMessage()];
    if ($e->details !== null) $body['details'] = $e->details;
    json_out($body, $e->status);
} catch (PDOException $e) {
    // Unique kisit ihlali -> 409 (Prisma P2002 karsiligi).
    if ($e->getCode() === '23000') {
        json_out(['error' => 'Bu kayit zaten mevcut.'], 409);
    }
    error_log('[washflow] DB: ' . $e->getMessage());
    json_out(['error' => 'Sunucu hatasi.'], 500);
} catch (Throwable $e) {
    error_log('[washflow] ' . $e->getMessage());
    json_out(['error' => 'Sunucu hatasi.'], 500);
}
