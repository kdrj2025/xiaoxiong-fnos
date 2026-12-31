<?php
define('APP_BOOT', 1);
require __DIR__ . '/_lib/db.php';
require __DIR__ . '/_lib/functions.php';
require __DIR__ . '/_lib/auth.php';
require_auth(true);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$type = q('type', 'summary');
$carId = (int)($_GET['car'] ?? current_car_id());
$car = car_get($carId);
if (!$car) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => '车辆不存在']);
    exit;
}

if ($type === 'oil_price') {
    $force = !empty($_GET['force']);
    $d = zj_oil_prices($force);
    $fuel = q('fuel', '92#汽油');
    $price = $d['ok'] && isset($d['items'][$fuel]) ? $d['items'][$fuel] : null;
    echo json_encode([
        'ok'      => $d['ok'] ?? false,
        'price'   => $price,
        'items'   => $d['items'] ?? [],
        'note'    => $d['note'] ?? '',
        'updated' => !empty($d['ts']) ? date('Y-m-d H:i', (int)$d['ts']) : '',
        'stale'   => !empty($d['stale']),
        'source'  => $d['source'] ?? '汽油价格网 · 浙江',
        'message' => $d['message'] ?? '',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($type === 'fuel_nearby') {
    $lat = (float)($_GET['lat'] ?? 0);
    $lng = (float)($_GET['lng'] ?? 0);
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0 && $lng == 0)) {
        echo json_encode(['ok' => false, 'error' => 'bad_coords', 'message' => '位置参数不正确'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(amap_stations($lng, $lat), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($type === 'diag') {
    $key = setting_get('amap_key', 'bc419f7cbd2e3d8eb9dec19eac965d3e');
    $probe = https_fetch('https://restapi.amap.com/v3/place/around?key=' . rawurlencode($key)
        . '&location=' . rawurlencode('121.385,28.373') . '&keywords=' . rawurlencode('加油站') . '&radius=3000&offset=5', 8);
    $pj = is_string($probe) ? json_decode($probe, true) : null;
    $curlBin = '';
    foreach (['/usr/bin/curl', '/usr/local/bin/curl', '/bin/curl'] as $b) {
        if (is_executable($b)) { $curlBin = $b; break; }
    }
    echo json_encode([
        'ok'                => true,
        'php'               => PHP_VERSION,
        'ext'               => [
            'openssl'   => extension_loaded('openssl'),
            'curl'      => extension_loaded('curl'),
            'pdo_sqlite'=> extension_loaded('pdo_sqlite'),
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'mysqlnd'   => extension_loaded('mysqlnd'),
        ],
        'db_driver'         => db_is_mysql() ? 'mysql' : 'sqlite',
        'app_version'       => APP_VERSION,
        'allow_url_fopen'   => (bool)ini_get('allow_url_fopen'),
        'exec'              => function_exists('exec'),
        'curl_bin'          => $curlBin,
        'https_probe'       => [
            'got_body' => is_string($probe) && $probe !== '',
            'amap_info'=> is_array($pj) ? ($pj['info'] ?? '') : '',
            'amap_count' => is_array($pj) ? (int)($pj['count'] ?? -1) : -1,
        ],
        'data_dir'          => DATA_DIR,
        'db'                => db_is_mysql() ? ('MariaDB/MySQL 库 ' . db_config()['name']) : (is_file(DB_FILE) ? basename(DB_FILE) : '未创建'),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($type === 'station_by_place') {
    echo json_encode(stations_by_place(q('q')), JSON_UNESCAPED_UNICODE);
    exit;
}

$records = records_all($carId);
$stats = fuel_stats($records);
$byId = [];
foreach ($records as $r) $byId[(int)$r['id']] = $r;

if ($type === 'trend') {
    $limit = (int)($_GET['limit'] ?? 30);
    $limit = max(1, min(120, $limit));
    $points = [];
    foreach ($records as $r) {
        $rid = (int)$r['id'];
        if (!isset($stats['intervals'][$rid])) continue;
        $points[] = [
            'id'     => $rid,
            'date'   => $r['rdate'],
            'odo'    => (float)$r['odo'],
            'cons'   => round($stats['intervals'][$rid]['cons'], 2),
            'km'     => round($stats['intervals'][$rid]['km'], 0),
            'liters' => round((float)$r['liters'], 2),
            'amount' => round((float)$r['amount'], 2),
        ];
    }
    $points = array_reverse($points);          // 时间正序
    if ($limit < count($points)) {
        $points = array_slice($points, -$limit);
    }
    echo json_encode([
        'ok'    => true,
        'avg'   => round($stats['avg_cons'], 2),
        'points' => $points,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($type === 'monthly') {
    $months = monthly_stats($records, 12);
    echo json_encode([
        'ok' => true,
        'months' => array_map(function ($m) {
            return [
                'month'    => $m['month'],
                'count'    => (int)$m['count'],
                'km'       => round($m['km'], 0),
                'liters'   => round($m['liters'], 1),
                'amount'   => round($m['amount'], 2),
                'avg_cons' => round($m['avg_cons'], 2),
            ];
        }, $months),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($type === 'price') {
    $points = [];
    $recordsAsc = array_reverse(records_fuel($records));
    foreach ($recordsAsc as $r) {
        $price = (float)$r['price'];
        if ($price <= 0 && (float)$r['liters'] > 0) {
            $price = (float)$r['amount'] / (float)$r['liters'];
        }
        if ($price <= 0) continue;
        $points[] = ['date' => $r['rdate'], 'price' => round($price, 2)];
    }
    echo json_encode(['ok' => true, 'points' => $points], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'summary' => [
        'count'        => (int)$stats['count'],
        'total_km'     => round($stats['total_km'], 1),
        'total_liters' => round($stats['total_liters'], 1),
        'total_amount' => round($stats['total_amount'], 2),
        'total_gross'  => round($stats['total_gross'], 2),
        'avg_cons'     => round($stats['avg_cons'], 2),
        'last_cons'    => round($stats['last_cons'], 2),
        'cost_per_km'  => round($stats['cost_per_km'], 3),
        'km_per_day'   => round($stats['km_per_day'], 1),
    ],
], JSON_UNESCAPED_UNICODE);
