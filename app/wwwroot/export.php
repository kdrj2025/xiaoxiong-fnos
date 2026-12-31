<?php
define('APP_BOOT', 1);
require __DIR__ . '/_lib/db.php';
require __DIR__ . '/_lib/functions.php';
require __DIR__ . '/_lib/auth.php';
require_auth(true);

$carId = (int)($_GET['car'] ?? current_car_id());
$car = car_get($carId);
if (!$car) {
    http_response_code(404);
    exit('车辆不存在');
}

$month = q('month');
$type = q('type');
$out = null;

if ($type === 'income') {
    $incomes = incomes_all($carId, $month);
    $filename = 'xiaoxiong-income-' . ($month ?: date('Ymd')) . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $fp = fopen('php://output', 'w');
    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv($fp, ['日期', '时间', '平台', '收入金额(元)', '备注'], ',', '"', '');
    foreach (array_reverse($incomes) as $i) {   // 时间正序
        fputcsv($fp, [
            $i['rdate'],
            (string)($i['rtime'] ?? ''),
            income_platform((string)$i['platform']),
            number_format((float)$i['amount'], 2, '.', ''),
            $i['note'],
        ], ',', '"', '');
    }
    fclose($fp);
    exit;
}

$records = records_all($carId, $month);
$stats = fuel_stats($records);

$filename = 'xiaoxiong-' . ($month ?: date('Ymd')) . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
// Excel 打开中文不乱码
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['日期', '时间', '类型', '里程表(公里)', '加油量(升)/充电量(kWh)', '单价(元/升)/电价(元/kWh)', '加油金额/充电金额(元)', '优惠(元)', '实付金额(元)', '是否加满', '油灯亮', '油品', '加油站/充电站', '区间里程(公里)', '区间油耗(升/百公里)', '备注'], ',', '"', '');

foreach (array_reverse($records) as $r) {   // 时间正序
    $isMaint = record_is_maint($r);
    $isCharge = record_is_charge($r);
    $isExtra = record_is_extra($r);
    $isOther = $isMaint || $isCharge || $isExtra;
    $iv = $stats['intervals'][(int)$r['id']] ?? null;
    $price = (float)$r['price'];
    if ($price <= 0 && (float)$r['liters'] > 0) {
        $price = (float)$r['amount'] / (float)$r['liters'];
    }
    fputcsv($out, [
        $r['rdate'],
        (string)($r['rtime'] ?? ''),
        $isMaint ? '保养' : ($isCharge ? '充电' : ($isExtra ? extra_label($r) : '加油')),
        number_format((float)$r['odo'], 0, '.', ''),
        ($isMaint || $isExtra) ? '' : slim($r['liters'], 2),
        ($isMaint || $isExtra) ? '' : ($price > 0 ? number_format($price, 2, '.', '') : ''),
        number_format((float)$r['amount'], 2, '.', ''),
        ($isMaint || $isExtra) ? '' : number_format((float)$r['discount'], 2, '.', ''),
        ($isMaint || $isExtra) ? '' : number_format((float)$r['amount'] - (float)$r['discount'], 2, '.', ''),
        ($isMaint || $isCharge || $isExtra) ? '' : ((int)$r['is_full'] === 1 ? '加满' : '未加满'),
        ($isMaint || $isCharge || $isExtra) ? '' : (!empty($r['low_light']) ? '是' : '否'),
        $isExtra ? extra_label($r) : $r['fuel_type'],
        $r['station'],
        $iv ? number_format($iv['km'], 0, '.', '') : '',
        $iv ? number_format($iv['cons'], 2, '.', '') : '',
        $r['note'],
    ], ',', '"', '');
}
fclose($out);
