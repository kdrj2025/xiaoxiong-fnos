<?php
/**
 * 小熊油耗 · 业务函数（车辆、加油记录、油耗计算）
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

/**
 * 静态资源版本键：取文件修改时间，文件一更新就自动打破浏览器缓存。
 * 与对外展示的 APP_VERSION 解耦，不占用版本号。
 */
function asset_ver(string $rel): string
{
    $f = APP_ROOT . '/' . ltrim($rel, '/');
    $t = @filemtime($f);
    return $t ? (string)$t : APP_VERSION;
}

/* ================= 车辆 ================= */
function cars_all(): array
{
    return db()->query("SELECT * FROM cars ORDER BY id ASC")->fetchAll();
}

function car_get(int $id): ?array
{
    $st = db()->prepare("SELECT * FROM cars WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function current_car_id(): int
{
    $st = db()->query("SELECT sval FROM settings WHERE skey = 'current_car'");
    $val = $st->fetchColumn();
    $id = (int)$val;
    if ($id > 0 && car_get($id)) {
        return $id;
    }
    $first = db()->query("SELECT id FROM cars ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($first === false) {
        db()->prepare("INSERT INTO cars (name, created_at) VALUES (?, ?)")
            ->execute(['我的车', date('Y-m-d H:i:s')]);
        $first = db()->lastInsertId();
    }
    set_current_car((int)$first);
    return (int)$first;
}

function set_current_car(int $id): void
{
    setting_set('current_car', (string)$id);
}

function car_save(?int $id, array $d): int
{
    $battery = (float)($d['battery'] ?? 0);
    if ($id) {
        db()->prepare("UPDATE cars SET name=?, model=?, fuel_type=?, tank=?, battery=?, note=? WHERE id=?")
            ->execute([$d['name'], $d['model'], $d['fuel_type'], $d['tank'], $battery, $d['note'], $id]);
        return $id;
    }
    db()->prepare("INSERT INTO cars (name, model, fuel_type, tank, battery, note, created_at) VALUES (?,?,?,?,?,?,?)")
        ->execute([$d['name'], $d['model'], $d['fuel_type'], $d['tank'], $battery, $d['note'], date('Y-m-d H:i:s')]);
    $newId = (int)db()->lastInsertId();
    set_current_car($newId);
    return $newId;
}

function car_delete(int $id): void
{
    db()->prepare("DELETE FROM cars WHERE id = ?")->execute([$id]);
    $remain = db()->query("SELECT id FROM cars ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($remain !== false) {
        set_current_car((int)$remain);
    }
}

/* ================= 加油 / 保养 / 充电 / 其他费用记录 ================= */
/** 记录类型：fuel=加油（默认），maintenance=保养登记，charge=充电登记，extra=其他费用登记（停车费、高速通行费、违章罚款等） */
function record_kind(array $r): string
{
    $k = (string)($r['kind'] ?? 'fuel');
    if (in_array($k, ['maintenance', 'charge', 'extra'], true)) return $k;
    // 兼容没写 kind 的老记录：油品字段标着「其他费用」或旧称「停车&违章」的，一律按其他费用算
    $ft = (string)($r['fuel_type'] ?? '');
    if ($ft === '其他费用' || $ft === '停车&违章') return 'extra';
    return 'fuel';
}

function record_is_maint(array $r): bool
{
    return record_kind($r) === 'maintenance';
}

function record_is_charge(array $r): bool
{
    return record_kind($r) === 'charge';
}

function record_is_extra(array $r): bool
{
    return record_kind($r) === 'extra';
}

/** 其他费用登记的展示文案（停车费、高速通行费、违章罚款等都归这一类，不分子类） */
function extra_label(array $r): string
{
    return '其他费用';
}

/** 只保留加油记录。所有油耗 / 油费 / 加油站统计都必须用这个口径，保养和充电不参与。 */
function records_fuel(array $records): array
{
    return array_values(array_filter($records, fn($r) => record_kind($r) === 'fuel'));
}

/** 只保留充电记录。 */
function records_charge(array $records): array
{
    return array_values(array_filter($records, fn($r) => record_kind($r) === 'charge'));
}

/**
 * 充电统计。充电记录的 liters 字段存 kWh、price 存元/kWh。
 * 电耗按相邻两次充电的里程差算（首笔无区间，不计）。
 */
function charge_stats(array $records): array
{
    $out = [
        'count' => 0, 'kwh' => 0.0, 'amount' => 0.0, 'avg_price' => 0.0,
        'km' => 0.0, 'cons' => 0.0, 'last_cons' => 0.0,
    ];
    $recs = records_charge($records);
    if (!$recs) return $out;

    usort($recs, function ($a, $b) {
        $c = strcmp((string)$a['rdate'], (string)$b['rdate']);
        if ($c !== 0) return $c;
        $c = (float)$a['odo'] <=> (float)$b['odo'];
        return $c !== 0 ? $c : ((int)$a['id'] <=> (int)$b['id']);
    });

    $prev = null;
    $ivKwh = 0.0;
    $ivKm = 0.0;
    foreach ($recs as $r) {
        $kwh = (float)$r['liters'];
        $out['count']++;
        $out['kwh'] += $kwh;
        $out['amount'] += (float)$r['amount'] - (float)($r['discount'] ?? 0);
        $odo = (float)$r['odo'];
        if ($prev !== null && $odo > $prev) {
            $d = $odo - $prev;
            $ivKm += $d;
            $ivKwh += $kwh;
            if ($d > 0) $out['last_cons'] = $kwh / $d * 100;
        }
        $prev = $odo;
    }
    $out['km'] = $ivKm;
    $out['cons'] = $ivKm > 0 ? $ivKwh / $ivKm * 100 : 0.0;
    $out['avg_price'] = $out['kwh'] > 0 ? $out['amount'] / $out['kwh'] : 0.0;
    return $out;
}

/** 充电站统计（只有填了充电站的记录才计数） */
function charge_station_stats(array $records): array
{
    $out = [];
    foreach (records_charge($records) as $r) {
        $name = trim((string)$r['station']);
        if ($name === '') continue;
        if (!isset($out[$name])) {
            $out[$name] = ['name' => $name, 'count' => 0, 'kwh' => 0.0, 'amount' => 0.0, 'last' => ''];
        }
        $out[$name]['count']++;
        $out[$name]['kwh'] += (float)$r['liters'];
        $out[$name]['amount'] += (float)$r['amount'] - (float)($r['discount'] ?? 0);
        if ((string)$r['rdate'] > $out[$name]['last']) $out[$name]['last'] = (string)$r['rdate'];
    }
    $out = array_values($out);
    usort($out, function ($a, $b) {
        if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
        return strcmp($b['last'], $a['last']);
    });
    return $out;
}

/** 全部记录（加油/充电/保养）的里程跨度，用于综合每公里成本 */
function records_odo_span(array $records): float
{
    $mn = null;
    $mx = null;
    foreach ($records as $r) {
        $odo = (float)$r['odo'];
        if ($odo <= 0) continue;
        if ($mn === null || $odo < $mn) $mn = $odo;
        if ($mx === null || $odo > $mx) $mx = $odo;
    }
    return ($mn !== null && $mx !== null && $mx > $mn) ? $mx - $mn : 0.0;
}

/** 里程概览：最早 / 最新表显里程与跨度。
 *  只有一条记录时跨度必然是 0，此时界面应显示「最新里程」而不是「累计里程 0」。
 */
function odo_overview(array $records): array
{
    $mn = null;
    $mx = null;
    foreach ($records as $r) {
        $odo = (float)($r['odo'] ?? 0);
        if ($odo <= 0) continue;
        if ($mn === null || $odo < $mn) $mn = $odo;
        if ($mx === null || $odo > $mx) $mx = $odo;
    }
    return [
        'first' => $mn ?? 0.0,
        'last'  => $mx ?? 0.0,
        'span'  => ($mn !== null && $mx !== null && $mx > $mn) ? $mx - $mn : 0.0,
        'has'   => $mn !== null,
    ];
}

function records_all(int $carId, ?string $month = null, ?int $limit = null): array
{
    $sql = "SELECT * FROM records WHERE car_id = ?";
    $args = [$carId];
    if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $sql .= " AND substr(rdate, 1, 7) = ?";
        $args[] = $month;
    }
    $sql .= " ORDER BY rdate DESC, rtime DESC, odo DESC, id DESC";
    if ($limit) {
        $sql .= " LIMIT " . (int)$limit;
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function record_get(int $id): ?array
{
    $st = db()->prepare("SELECT * FROM records WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function record_save(?int $id, array $d): int
{
    $fields = ['car_id', 'kind', 'rdate', 'rtime', 'odo', 'liters', 'price', 'amount', 'discount', 'is_full', 'low_light', 'station', 'fuel_type', 'note'];
    if ($id) {
        $set = implode(', ', array_map(fn($f) => "$f = ?", $fields));
        $args = array_map(fn($f) => $d[$f], $fields);
        $args[] = $id;
        db()->prepare("UPDATE records SET $set WHERE id = ?")->execute($args);
        return $id;
    }
    $cols = implode(', ', $fields) . ', created_at';
    $ph = implode(', ', array_fill(0, count($fields) + 1, '?'));
    $args = array_map(fn($f) => $d[$f], $fields);
    $args[] = date('Y-m-d H:i:s');
    db()->prepare("INSERT INTO records ($cols) VALUES ($ph)")->execute($args);
    return (int)db()->lastInsertId();
}

function record_delete(int $id): void
{
    db()->prepare("DELETE FROM records WHERE id = ?")->execute([$id]);
}

function record_prev_odo(int $carId, string $date, int $excludeId = 0): ?float
{
    $st = db()->prepare("SELECT odo FROM records WHERE car_id = ? AND rdate <= ? AND id <> ? ORDER BY rdate DESC, odo DESC LIMIT 1");
    $st->execute([$carId, $date, $excludeId]);
    $v = $st->fetchColumn();
    return $v === false ? null : (float)$v;
}

/** 找该车最早/最晚里程，用于校验 */
function record_odo_range(int $carId, int $excludeId = 0): array
{
    $st = db()->prepare("SELECT MIN(odo) AS mn, MAX(odo) AS mx, COUNT(*) AS n FROM records WHERE car_id = ? AND id <> ?");
    $st->execute([$carId, $excludeId]);
    return $st->fetch() ?: ['mn' => null, 'mx' => null, 'n' => 0];
}

/* ================= 油耗计算 ================= */
/**
 * 满箱法计算油耗：
 * 两次“加满”之间消耗的油量 = 期间所有加油量（含本次加满量），
 * 里程 = 本次里程表 - 上次加满里程表。
 * 区间油耗 = 油量 / 里程 × 100
 */
function fuel_stats(array $records): array
{
    // 保养登记不参与油耗/油费统计
    $records = records_fuel($records);

    // 按里程升序计算区间
    $sorted = $records;
    usort($sorted, function ($a, $b) {
        return [$a['rdate'], (float)$a['odo'], (int)$a['id']] <=> [$b['rdate'], (float)$b['odo'], (int)$b['id']];
    });

    // 里程相关的计算单独按「表显里程」排序：
    // 补记（日期在早但里程更大）或漏填里程都不会把区间和统计里程算歪
    $odoSorted = array_values(array_filter($sorted, function ($r) {
        return (float)$r['odo'] > 0;
    }));
    usort($odoSorted, function ($a, $b) {
        return [(float)$a['odo'], $a['rdate'], (int)$a['id']] <=> [(float)$b['odo'], $b['rdate'], (int)$b['id']];
    });

    $intervals = [];
    $prevFullOdo = null;
    $poured = 0.0;
    $baseOdo = null;
    $lastCons = 0.0;   // 最近一次可算出的油耗（循环内按里程升序覆盖，最后留下的就是最新的）
    $estMode = false;  // 一笔「加满」都没有，区间油耗按相邻两次加油估算

    foreach ($odoSorted as $r) {
        $liters = (float)$r['liters'];
        $odo = (float)$r['odo'];
        $isFull = !empty($r['is_full']);
        $poured += $liters;

        if ($isFull) {
            if ($prevFullOdo !== null) {
                $km = $odo - $prevFullOdo;
                if ($km > 0) {
                    $cons = $poured / $km * 100;
                    $intervals[(int)$r['id']] = [
                        'km'     => $km,
                        'liters' => $poured,
                        'cons'   => $cons,
                    ];
                    $lastCons = $cons;
                }
            }
            $prevFullOdo = $odo;
            $poured = 0.0;
        }
        if ($baseOdo === null) {
            $baseOdo = $odo;
        }
    }

    $n = count($sorted);
    $nOdo = count($odoSorted);
    $totalLiters = 0.0;
    $totalGross = 0.0;   // 挂牌价合计（加油金额）
    $totalDiscount = 0.0;
    foreach ($sorted as $r) {
        $totalLiters += (float)$r['liters'];
        $totalGross += (float)$r['amount'];
        $totalDiscount += (float)$r['discount'];
    }
    $totalAmount = $totalGross - $totalDiscount;  // 实付合计

    $firstOdo = $nOdo ? (float)$odoSorted[0]['odo'] : 0.0;
    $lastOdo = $nOdo ? (float)$odoSorted[$nOdo - 1]['odo'] : 0.0;
    $totalKm = max(0.0, $lastOdo - $firstOdo);

    // 平均油耗：扣掉建立基准的第一次加油量（里程最小那条）
    $avgLiters = $totalLiters - ($nOdo ? (float)$odoSorted[0]['liters'] : 0.0);
    $avgCons = $totalKm > 0 ? $avgLiters / $totalKm * 100 : 0.0;

    // 一笔「加满」都没有时（比如整本账都没勾「已跳枪」），
    // 退一步按「相邻两次加油」估区间油耗：本次加油量 ÷ 与上次的里程差。
    // 这样油耗走势、月度里程、最近一次都不会因为没勾「已跳枪」而整块空掉。
    if (!$intervals && $nOdo > 1) {
        $estMode = true;
        for ($i = 1; $i < $nOdo; $i++) {
            $km = (float)$odoSorted[$i]['odo'] - (float)$odoSorted[$i - 1]['odo'];
            if ($km <= 0) continue;
            $liters = (float)$odoSorted[$i]['liters'];
            if ($liters <= 0) continue;
            $intervals[(int)$odoSorted[$i]['id']] = [
                'km'     => $km,
                'liters' => $liters,
                'cons'   => $liters / $km * 100,
                'est'    => true,
            ];
            $lastCons = $liters / $km * 100;
        }
    }

    // 平均行程（公里/天）
    $firstDate = $n ? $sorted[0]['rdate'] : null;
    $lastDate = $n ? $sorted[$n - 1]['rdate'] : null;
    $days = 0;
    $kmPerDay = 0.0;
    if ($firstDate && $lastDate) {
        $d1 = strtotime($firstDate);
        $d2 = strtotime($lastDate);
        $days = max(1, (int)round(($d2 - $d1) / 86400) + 1);
        $kmPerDay = $totalKm / $days;
    }

    return [
        'count'        => $n,
        'total_km'     => $totalKm,
        'total_liters' => $totalLiters,
        'total_amount' => $totalAmount,
        'total_gross'  => $totalGross,
        'total_discount' => $totalDiscount,
        'avg_cons'     => $avgCons,
        'last_cons'    => $lastCons,
        'cost_per_km'  => $totalKm > 0 ? $totalAmount / $totalKm : 0.0,
        'km_per_day'   => $kmPerDay,
        'days'         => $days,
        'avg_price'    => $totalLiters > 0 ? $totalAmount / $totalLiters : 0.0,
        'intervals'    => $intervals,
        'intervals_est'=> $estMode,
        'first_odo'    => $firstOdo,
        'last_odo'     => $lastOdo,
        'first_date'   => $firstDate,
        'last_date'    => $lastDate,
    ];
}

/** 油耗评级：按百公里升数给出直观标签 */
function cons_grade(float $cons): array
{
    if ($cons <= 0) {
        return ['label' => '暂无数据', 'tone' => 'muted'];
    }
    if ($cons < 6.5) {
        return ['label' => '非常省油', 'tone' => 'great'];
    }
    if ($cons < 8) {
        return ['label' => '比较省油', 'tone' => 'good'];
    }
    if ($cons < 10) {
        return ['label' => '中等水平', 'tone' => 'ok'];
    }
    if ($cons < 13) {
        return ['label' => '油耗偏高', 'tone' => 'warn'];
    }
    return ['label' => '油耗很高', 'tone' => 'bad'];
}

/** 按月汇总：花费按实际账单，里程/油耗按加满区间归属到“本次加满所在月” */
function monthly_stats(array $records, int $maxMonths = 12): array
{
    // 月度油费/油量只算加油记录
    $records = records_fuel($records);
    $stats = fuel_stats($records);
    $byMonth = [];
    foreach ($records as $r) {
        $m = substr($r['rdate'], 0, 7);
        if (!isset($byMonth[$m])) {
            $byMonth[$m] = [
                'month' => $m, 'liters' => 0.0, 'amount' => 0.0, 'count' => 0,
                'iv_km' => 0.0, 'iv_liters' => 0.0, 'iv_count' => 0,
                'last_odo' => 0.0, 'last_rdate' => '0000-00-00',
            ];
        }
        $byMonth[$m]['liters'] += (float)$r['liters'];
        $byMonth[$m]['amount'] += (float)$r['amount'] - (float)$r['discount'];
        $byMonth[$m]['count']++;
        $iv = $stats['intervals'][(int)$r['id']] ?? null;
        if ($iv) {
            $byMonth[$m]['iv_km'] += $iv['km'];
            $byMonth[$m]['iv_liters'] += $iv['liters'];
            $byMonth[$m]['iv_count']++;
        }
        // 该月内最晚一笔（日期最大，同日取里程大）的表显里程，供无区间时兜底展示
        $o = (float)$r['odo'];
        if ($o > 0) {
            if ($r['rdate'] > $byMonth[$m]['last_rdate'] || ($r['rdate'] === $byMonth[$m]['last_rdate'] && $o >= $byMonth[$m]['last_odo'])) {
                $byMonth[$m]['last_rdate'] = $r['rdate'];
                $byMonth[$m]['last_odo'] = $o;
            }
        }
    }
    ksort($byMonth);
    $out = [];
    foreach ($byMonth as $m) {
        $out[] = [
            'month'    => $m['month'],
            'count'    => $m['count'],
            'amount'   => $m['amount'],
            'liters'   => $m['liters'],
            'km'       => $m['iv_km'],
            'avg_cons' => $m['iv_km'] > 0 ? $m['iv_liters'] / $m['iv_km'] * 100 : 0.0,
            'iv_count' => $m['iv_count'],
            'odo'      => $m['last_odo'],
        ];
    }
    if (count($out) > $maxMonths) {
        $out = array_slice($out, -$maxMonths);
    }
    return $out;
}

function weekday_cn(string $d): string
{
    $t = strtotime($d);
    $w = ['日', '一', '二', '三', '四', '五', '六'];
    return '周' . $w[(int)date('w', $t)];
}

/* ================= 设置项 ================= */
function setting_get(string $key, string $default = ''): string
{
    $st = db()->prepare("SELECT sval FROM settings WHERE skey = ?");
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return ($v === false || $v === null) ? $default : (string)$v;
}

function setting_set(string $key, string $val): void
{
    if (db_is_mysql()) {
        // MariaDB / MySQL：按主键 upsert
        db()->prepare("INSERT INTO settings (skey, sval) VALUES (?, ?) ON DUPLICATE KEY UPDATE sval = VALUES(sval)")
            ->execute([$key, $val]);
        return;
    }
    db()->prepare("INSERT OR REPLACE INTO settings (skey, sval) VALUES (?, ?)")
        ->execute([$key, $val]);
}

/* 取 https：优先 PHP 的 curl 扩展，其次内置 openssl 的 file_get_contents，
   最后用系统 curl 命令兜底（都不依赖 Node） */
function https_fetch(string $url, int $timeout = 10): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'xiaoxiong-youhao/1.0',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if (is_string($body) && $body !== '' && $code >= 200 && $code < 400) return $body;
    }

    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true]]);
    $out = @file_get_contents($url, false, $ctx);
    if (is_string($out) && $out !== '') return $out;

    if (function_exists('exec')) {
        foreach (['/usr/bin/curl', '/usr/local/bin/curl', '/bin/curl'] as $bin) {
            if (!is_executable($bin)) continue;
            $cmd = escapeshellcmd($bin) . ' -sS -k --max-time ' . (int)$timeout . ' '
                 . escapeshellarg($url) . ' 2>/dev/null';
            $lines = [];
            $rc = 1;
            @exec($cmd, $lines, $rc);
            if ($rc === 0 && $lines) return implode("\n", $lines);
        }
    }
    return null;
}

/* 高德周边搜站点（服务端 http 直连，不依赖浏览器定位） */
function amap_stations(float $lng, float $lat, int $radius = 3000, int $limit = 6): array
{
    $key = setting_get('amap_key', 'bc419f7cbd2e3d8eb9dec19eac965d3e');
    if ($key === '') {
        return ['ok' => false, 'error' => 'no_key',
            'message' => '还没有填写高德 Key，去「车辆管理」页填一下就能按位置找加油站'];
    }
    // 高德 Web 服务只认 https；用关键词搜「加油站」比按分类码更准
    $url = 'https://restapi.amap.com/v3/place/around?key=' . rawurlencode($key)
         . '&location=' . rawurlencode(sprintf('%.6f,%.6f', $lng, $lat))
         . '&keywords=' . rawurlencode('加油站') . '&radius=' . $radius . '&offset=25&page=1&extensions=base';
    $raw = https_fetch($url, 10);
    if ($raw === false || $raw === '') {
        return ['ok' => false, 'error' => 'network',
            'message' => '这台 NAS 连不上高德接口：外网不通，或 PHP 没有 curl/openssl 且系统没有 curl 命令'];
    }
    $j = json_decode($raw, true);
    if (!is_array($j) || ($j['status'] ?? '0') !== '1') {
        $info = is_array($j) ? ($j['info'] ?? '未知错误') : '返回内容异常';
        return ['ok' => false, 'error' => 'amap', 'message' => '高德接口返回：' . $info];
    }
    $out = [];
    foreach (($j['pois'] ?? []) as $poi) {
        $name = trim((string)($poi['name'] ?? ''));
        if ($name === '') continue;
        $out[] = ['name' => $name, 'dist' => (int)($poi['distance'] ?? 0),
                  'address' => trim((string)($poi['address'] ?? ''))];
    }
    usort($out, fn($a, $b) => $a['dist'] <=> $b['dist']);
    return ['ok' => true, 'stations' => array_slice($out, 0, $limit)];
}

/* 用地名（省市区/街道/站名）反查坐标，再找附近加油站。web http 环境下最可靠的办法。 */
function stations_by_place(string $q, int $limit = 6): array
{
    $q = trim($q);
    if ($q === '') return ['ok' => false, 'error' => 'empty', 'message' => '先填一个地名，例如「温岭市城东街道」'];
    $id  = setting_get('apihz_id', '10024031');
    $key = setting_get('apihz_key', '4c49f8e51ff14fada2164abf98324fe3');
    $url = 'http://cn.apihz.cn/api/other/jwjuhe.php?id=' . rawurlencode($id)
         . '&key=' . rawurlencode($key) . '&address=' . rawurlencode($q);
    $ctx = stream_context_create(['http' => ['timeout' => 8]]);
    $raw = @file_get_contents($url, false, $ctx);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j) || (int)($j['code'] ?? 0) !== 200 || empty($j['lng']) || empty($j['lat'])) {
        return ['ok' => false, 'error' => 'geocode',
            'message' => '没查到「' . $q . '」的位置，换个更具体的写法试试（例如加油加「温岭市」）'];
    }
    $r = amap_stations((float)$j['lng'], (float)$j['lat'], 3000, $limit);
    if ($r['ok']) {
        $r['place'] = ['lng' => (float)$j['lng'], 'lat' => (float)$j['lat'],
                       'level' => (string)($j['level'] ?? '')];
    }
    return $r;
}

/* 车辆常用油品的展示名 */
function fuel_label(string $t): string
{
    if ($t === '充电') return '充电（纯电）';
    if ($t === '油电混合') return '油电混合';
    if ($t === '停车&违章' || $t === '其他费用') return '其他费用';
    return $t;
}

/* 最近用过的加油站，用于没定位时的快捷选择 */
function recent_stations(int $carId, int $limit = 6): array
{
    $st = db()->prepare("SELECT station FROM records
        WHERE car_id = ? AND station <> '' AND (kind IS NULL OR kind = 'fuel') AND fuel_type <> '充电'
        GROUP BY station ORDER BY MAX(rdate) DESC, MAX(id) DESC LIMIT ?");
    $st->execute([$carId, $limit]);
    return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/* 最近用过的充电站，写充电登记时快速选择 */
function recent_charge_stations(int $carId, int $limit = 6): array
{
    $st = db()->prepare("SELECT station FROM records
        WHERE car_id = ? AND station <> '' AND (kind = 'charge' OR fuel_type = '充电')
        GROUP BY station ORDER BY MAX(rdate) DESC, MAX(id) DESC LIMIT ?");
    $st->execute([$carId, $limit]);
    return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/* 按加油站汇总：次数、累计升数、累计实付 */
function station_stats(array $records): array
{
    $records = records_fuel($records);
    $out = [];
    foreach ($records as $r) {
        $name = trim((string)($r['station'] ?? ''));
        if ($name === '') $name = '未填写';
        if (!isset($out[$name])) {
            $out[$name] = ['name' => $name, 'count' => 0, 'liters' => 0.0, 'amount' => 0.0, 'last' => ''];
        }
        $out[$name]['count']++;
        $out[$name]['liters'] += (float)$r['liters'];
        $out[$name]['amount'] += (float)$r['amount'] - (float)($r['discount'] ?? 0);
        if ((string)$r['rdate'] > $out[$name]['last']) $out[$name]['last'] = (string)$r['rdate'];
    }
    usort($out, function ($a, $b) {
        if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
        return $b['liters'] <=> $a['liters'];
    });
    return array_values($out);
}

/* ================= 浙江油价（取自汽油价格网，同步浙江最高零售价） ================= */
/* 接口盒子：结构化油价（http，绕过 NAS 没有 TLS 的限制） */
function apihz_oil_prices(): array
{
    $id  = setting_get('apihz_id', '10024031');
    $key = setting_get('apihz_key', '4c49f8e51ff14fada2164abf98324fe3');
    $url = 'http://cn.apihz.cn/api/jinrong/youjia.php?id=' . rawurlencode($id)
         . '&key=' . rawurlencode($key) . '&sheng=' . rawurlencode('浙江');
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => "User-Agent: Mozilla/5.0\r\n"]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false || $raw === '') {
        return ['ok' => false, 'error' => 'network', 'items' => []];
    }
    $j = json_decode($raw, true);
    if (!is_array($j) || (int)($j['code'] ?? 0) !== 200) {
        return ['ok' => false, 'error' => 'api', 'items' => [],
            'message' => is_array($j) ? (string)($j['msg'] ?? '接口返回异常') : '返回内容异常'];
    }
    $d = $j['data']['data1'] ?? [];
    $items = [];
    if (!empty($d['92'])) $items['92#汽油'] = (float)$d['92'];
    if (!empty($d['95'])) $items['95#汽油'] = (float)$d['95'];
    if (!empty($d['98'])) $items['98#汽油'] = (float)$d['98'];
    elseif (!empty($d['ap98'])) $items['98#汽油'] = (float)$d['ap98'];
    if (!empty($d['0h'])) $items['0#柴油'] = (float)$d['0h'];
    if (!$items) {
        return ['ok' => false, 'error' => 'empty', 'items' => []];
    }
    $note = '';
    if (!empty($j['date'])) {
        $note = preg_replace('/^\d{4}年/', '', (string)$j['date']) . ' 调价';
        if (isset($d['92bd']) && $d['92bd'] != 0) {
            $note .= '，92# ' . ((float)$d['92bd'] > 0 ? '涨' : '降') . abs((float)$d['92bd']);
        }
    }
    return ['ok' => true, 'items' => $items, 'note' => $note, 'ts' => time(),
        'source' => '接口盒子 · 浙江发改委价', 'price_date' => (string)($j['date'] ?? '')];
}

function zj_oil_prices(bool $force = false): array
{
    $cache = setting_get('oil_price_cache');
    $data = $cache !== '' ? json_decode($cache, true) : null;
    $ttl = (($data['source'] ?? '') === '接口盒子 · 浙江发改委价') ? 6 * 3600 : 1800;
    if (!$force && is_array($data) && !empty($data['ts']) && time() - (int)$data['ts'] < $ttl && !empty($data['items'])) {
        return $data;
    }
    // 先用接口盒子（结构化 JSON），失败再退回抓页面
    $api = apihz_oil_prices();
    if ($api['ok'] && !empty($api['items'])) {
        setting_set('oil_price_cache', json_encode($api, JSON_UNESCAPED_UNICODE));
        return $api;
    }

    $url = 'http://www.qiyoujiage.com/zhejiang.shtml';
    $ctx = stream_context_create(['http' => [
        'timeout' => 6,
        'header'  => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\n",
    ]]);
    $html = @file_get_contents($url, false, $ctx);
    if ($html === false || $html === '') {
        if (is_array($data) && !empty($data['items'])) {
            $data['stale'] = true;
            return $data;
        }
        return ['ok' => false, 'error' => 'network', 'items' => [], 'ts' => 0,
            'message' => '连不上油价接口（需要 NAS 能访问外网 http）'];
    }
    $items = [];
    if (preg_match_all('/<dt>\s*[^<]*?浙江\s*(92|95|98|0)\s*#?\s*[^<]*<\/dt>\s*<dd>\s*([0-9.]+)\s*<\/dd>/u', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $map = ['92' => '92#汽油', '95' => '95#汽油', '98' => '98#汽油', '0' => '0#柴油'];
            $items[$map[$row[1]]] = (float)$row[2];
        }
    }
    $note = '';
    if (preg_match('/油价\s*(\d{1,2}月\d{1,2}日)\s*24\s*时调整/u', $html, $mm)) {
        $note = $mm[1] . ' 24 时调整';
    }
    if (!$items) {
        return ['ok' => false, 'error' => 'parse', 'items' => [], 'ts' => 0,
            'message' => '油价页面结构变了，暂时解析不到价格'];
    }
    $data = ['ok' => true, 'items' => $items, 'note' => $note, 'ts' => time(), 'source' => '汽油价格网 · 浙江（备用源）'];
    setting_set('oil_price_cache', json_encode($data, JSON_UNESCAPED_UNICODE));
    return $data;
}

/* ================= 顺风车收入 =================
 * 收入独立成表，只用于衡量“跑车的钱能不能覆盖油钱”，不参与油耗计算。
 */
function income_platforms(): array
{
    return ['高德', '哈啰', '嘀嗒', '现金'];
}

function income_platform(string $p): string
{
    $p = trim($p);
    return in_array($p, income_platforms(), true) ? $p : '其他';
}

function incomes_all(int $carId, ?string $month = null, ?int $limit = null): array
{
    $sql = "SELECT * FROM incomes WHERE car_id = ?";
    $args = [$carId];
    if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $sql .= " AND substr(rdate, 1, 7) = ?";
        $args[] = $month;
    }
    $sql .= " ORDER BY rdate DESC, rtime DESC, id DESC";
    if ($limit) {
        $sql .= " LIMIT " . (int)$limit;
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function income_get(int $id): ?array
{
    $st = db()->prepare("SELECT * FROM incomes WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function income_save(?int $id, array $d): int
{
    $platform = income_platform((string)($d['platform'] ?? ''));
    $rtime = (string)($d['rtime'] ?? '');
    if ($id) {
        db()->prepare("UPDATE incomes SET rdate = ?, rtime = ?, platform = ?, amount = ?, note = ? WHERE id = ?")
            ->execute([$d['rdate'], $rtime, $platform, (float)$d['amount'], (string)$d['note'], $id]);
        return $id;
    }
    db()->prepare("INSERT INTO incomes (car_id, rdate, rtime, platform, amount, note, created_at) VALUES (?,?,?,?,?,?,?)")
        ->execute([(int)$d['car_id'], $d['rdate'], $rtime, $platform, (float)$d['amount'], (string)$d['note'], date('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}

function income_delete(int $id): void
{
    db()->prepare("DELETE FROM incomes WHERE id = ?")->execute([$id]);
}

/** 收入汇总：总金额、笔数、各平台占比、首末日期 */
function income_stats(array $incomes): array
{
    $out = [
        'count' => 0, 'total' => 0.0, 'avg' => 0.0,
        'first_date' => null, 'last_date' => null, 'by_platform' => [],
    ];
    if (!$incomes) return $out;

    $by = [];
    foreach ($incomes as $i) {
        $p = income_platform((string)($i['platform'] ?? ''));
        $amt = (float)$i['amount'];
        if (!isset($by[$p])) $by[$p] = ['name' => $p, 'count' => 0, 'amount' => 0.0];
        $by[$p]['count']++;
        $by[$p]['amount'] += $amt;
        $out['count']++;
        $out['total'] += $amt;
        $d = (string)$i['rdate'];
        if ($out['first_date'] === null || $d < $out['first_date']) $out['first_date'] = $d;
        if ($out['last_date'] === null || $d > $out['last_date']) $out['last_date'] = $d;
    }
    $out['avg'] = $out['count'] > 0 ? $out['total'] / $out['count'] : 0.0;
    usort($by, function ($a, $b) {
        if ($a['amount'] !== $b['amount']) return $b['amount'] <=> $a['amount'];
        return $a['name'] <=> $b['name'];
    });
    $out['by_platform'] = array_values($by);
    return $out;
}

/** 区间收入合计：$fromDate < 日期 ≤ $toDate（左开右闭，与“本次加满的油算本区间”一致） */
function income_sum_between(array $incomes, string $fromDate, string $toDate): float
{
    $sum = 0.0;
    foreach ($incomes as $i) {
        $d = (string)$i['rdate'];
        if ($d > $fromDate && $d <= $toDate) {
            $sum += (float)$i['amount'];
        }
    }
    return $sum;
}

/**
 * 区间内「不计油耗」的费用合计（保养、其他费用、充电），日期口径同收入：(from, to]。
 * 这些费用不进油耗/油费统计，但要先从顺风车收入里扣掉，再看收入能不能覆盖油费。
 */
function other_cost_between(array $records, string $fromDate, string $toDate): float
{
    $sum = 0.0;
    foreach ($records as $r) {
        if (record_kind($r) === 'fuel') continue;
        $d = (string)$r['rdate'];
        if ($d > $fromDate && $d <= $toDate) {
            $sum += max(0.0, (float)$r['amount'] - (float)($r['discount'] ?? 0));
        }
    }
    return $sum;
}

/** 全部「不计油耗」的费用合计（保养、其他费用、充电），不分区间。 */
function other_cost_total(array $records): float
{
    $sum = 0.0;
    foreach ($records as $r) {
        if (record_kind($r) === 'fuel') continue;
        $sum += max(0.0, (float)$r['amount'] - (float)($r['discount'] ?? 0));
    }
    return $sum;
}

/**
 * 油费覆盖区间（最近在前）。
 * 「加满」只用来划出精确段（两次加满之间买的油 = 烧掉的油，油费精确）；
 * 第一笔加满之前、最后一笔加满之后，有里程的加油照样按「相邻两次加油」闭合区间，
 * 油费按上一笔算（带 est 标记）。只要有两笔带里程的加油就能出区间。
 */
function fuel_cycles(array $records, array $incomes = []): array
{
    $odoSorted = array_values(array_filter(records_fuel($records), function ($r) {
        return (float)$r['odo'] > 0;
    }));
    usort($odoSorted, function ($a, $b) {
        return [(float)$a['odo'], $a['rdate'], (int)$a['id']] <=> [(float)$b['odo'], $b['rdate'], (int)$b['id']];
    });

    // 口径说明：
    // · 「加满」只是精确段的分界：两次加满之间油箱都见底再加满，这一段烧掉的油
    //   正好等于期间买的全部油（含终点那笔加满），油费精确。
    // · 其他有里程的加油照样成段：按「上次加油 → 本次加油」估算，这段路烧的是
    //   上次加的那箱油，油费按上次那笔算。最后一笔加满之后的第一段烧的是加满那箱油，
    //   那笔油费已经记在上一个精确段里，不能重复算。
    // 这样只要有两笔带里程的加油记录就能出区间，不会因为勾了一笔「加满」反而变空。
    $estCycle = function ($a, $b) use ($records, $incomes) {
        $km = (float)$b['odo'] - (float)$a['odo'];
        if ($km <= 0) return null;
        $liters = (float)$a['liters'];
        $cost = (float)$a['amount'] - (float)($a['discount'] ?? 0);
        $income = income_sum_between($incomes, (string)$a['rdate'], (string)$b['rdate']);
        $other = other_cost_between($records, (string)$a['rdate'], (string)$b['rdate']);
        $net = $income - $other;   // 收入先扣不计油耗的费用
        return [
            'id'         => (int)$b['id'],
            'from_date'  => (string)$a['rdate'],
            'to_date'    => (string)$b['rdate'],
            'from_odo'   => (float)$a['odo'],
            'to_odo'     => (float)$b['odo'],
            'km'         => $km,
            'liters'     => $liters,
            'cost'       => $cost,
            'other'      => $other,
            'cons'       => $liters > 0 ? $liters / $km * 100 : 0.0,
            'income'     => $income,
            'diff'       => $net - $cost,
            'cover'      => $cost > 0 ? max(0.0, $net) / $cost : 0.0,
            'est'        => true,
        ];
    };

    $cycles = [];
    $n = count($odoSorted);
    $lastFull = null;   // 最近一笔「加满」的下标；null = 还没遇到过
    $poured = 0.0;
    $cost = 0.0;

    for ($i = 0; $i < $n; $i++) {
        $r = $odoSorted[$i];
        if ($lastFull === null) {
            // 第一笔加满之前：逐段估算
            if ($i > 0) {
                $c = $estCycle($odoSorted[$i - 1], $r);
                if ($c) $cycles[] = $c;
            }
        } else {
            // 加满之后到下一笔加满之间买的油，都记到这个精确段
            $poured += (float)$r['liters'];
            $cost += (float)$r['amount'] - (float)($r['discount'] ?? 0);
        }
        if (!empty($r['is_full'])) {
            if ($lastFull !== null) {
                $p = $odoSorted[$lastFull];
                $km = (float)$r['odo'] - (float)$p['odo'];
                $income = income_sum_between($incomes, (string)$p['rdate'], (string)$r['rdate']);
                $other = other_cost_between($records, (string)$p['rdate'], (string)$r['rdate']);
                $net = $income - $other;   // 收入先扣不计油耗的费用
                $cycles[] = [
                    'id'         => (int)$r['id'],
                    'from_date'  => (string)$p['rdate'],
                    'to_date'    => (string)$r['rdate'],
                    'from_odo'   => (float)$p['odo'],
                    'to_odo'     => (float)$r['odo'],
                    'km'         => $km > 0 ? $km : 0.0,
                    'liters'     => $poured,
                    'cost'       => $cost,
                    'other'      => $other,
                    'cons'       => $km > 0 && $poured > 0 ? $poured / $km * 100 : 0.0,
                    'income'     => $income,
                    'diff'       => $net - $cost,
                    'cover'      => $cost > 0 ? max(0.0, $net) / $cost : 0.0,
                    'est'        => false,
                ];
            }
            $lastFull = $i;
            $poured = 0.0;
            $cost = 0.0;
        }
    }

    // 最后一笔加满之后：跳过紧挨着的第一段（烧的是加满那箱油），其余逐段估算
    if ($lastFull !== null) {
        for ($i = $lastFull + 2; $i < $n; $i++) {
            $c = $estCycle($odoSorted[$i - 1], $odoSorted[$i]);
            if ($c) $cycles[] = $c;
        }
    }
    return array_reverse($cycles);
}

/** 百分比文案：小于 10% 时保留一位小数，避免只剩「0%」「1%」看不出差别 */
function pct_text(float $ratio): string
{
    $p = $ratio * 100;
    if ($p <= 0) return '0';
    return nfmt($p, $p < 10 ? 1 : 0);
}

/** 从区间列表里汇总覆盖率：只统计有油费的区间；覆盖率按「收入 − 不计油耗费用」÷ 油费计算 */
function cycles_cover_summary(array $cycles): array
{
    $cost = 0.0;      // 油费
    $other = 0.0;     // 不计油耗的费用（保养、其他费用、充电）
    $income = 0.0;
    $covered = 0;
    foreach ($cycles as $c) {
        $cost += (float)$c['cost'];
        $other += (float)($c['other'] ?? 0);
        $income += (float)$c['income'];
        if ((float)$c['cost'] > 0 && (float)$c['income'] - (float)($c['other'] ?? 0) >= (float)$c['cost']) $covered++;
    }
    $net = $income - $other;
    return [
        'count'   => count($cycles),
        'cost'    => $cost,
        'other'   => $other,
        'income'  => $income,
        'net'     => $net,
        'diff'    => $net - $cost,
        'ratio'   => $cost > 0 ? max(0.0, $net) / $cost : 0.0,
        'covered' => $covered,
    ];
}
