<?php
define('APP_BOOT', 1);
require __DIR__ . '/_lib/db.php';
require __DIR__ . '/_lib/functions.php';
require __DIR__ . '/_lib/auth.php';
require __DIR__ . '/_lib/partials.php';
require __DIR__ . '/_lib/layout.php';
require_auth();

$cars = cars_all();
if (!$cars) {
    redirect('cars.php');
}
$carId = (int)($_GET['car'] ?? 0);
$car = $carId ? car_get($carId) : null;
if (!$car) {
    $carId = current_car_id();
    $car = car_get($carId);
    if (!$car) {
        $car = $cars[0];
        $carId = (int)$car['id'];
    }
}

$records = records_all($carId);
$stats = fuel_stats($records);
$grade = cons_grade($stats['avg_cons']);
$cons = $stats['avg_cons'];
$pos = $cons > 0 ? max(2, min(98, ($cons - 2) / 10 * 100)) : 2;
$hasData = $stats['count'] > 0;
$hasTrend = count($stats['intervals']) >= 1;

// 首页「最近」列表：加油 + 充电（保养登记不占位置）
$homeRecords = array_values(array_filter($records, fn($r) => record_kind($r) !== 'maintenance'));
$chargeStats = charge_stats($records);
$carIsCharge = (string)($car['fuel_type'] ?? '') === '充电';
$recentMeta = (int)$stats['count'] > 0
    ? (int)$stats['count'] . ' 条加油' . ($chargeStats['count'] > 0 ? ' · ' . (int)$chargeStats['count'] . ' 条充电' : '')
    : ((int)$chargeStats['count'] > 0 ? (int)$chargeStats['count'] . ' 条充电' : '共 0 条');

// 最新里程：保养也会记里程表，取所有记录里最大的读数更准
$lastOdoAny = 0.0;
foreach ($records as $r) {
    $lastOdoAny = max($lastOdoAny, (float)$r['odo']);
}

// 顺风车收入：累计、本月、与油费对比
$allIncomes = incomes_all($carId);
$incomeStats = income_stats($allIncomes);
$otherPaid = other_cost_total($records);                  // 不计油耗的费用：保养、其他费用、充电
$netIncome = (float)$incomeStats['total'] - $otherPaid;   // 收入先扣掉这些费用，再看能不能覆盖油费
$coverRatio = (float)$stats['total_amount'] > 0 ? max(0.0, $netIncome) / (float)$stats['total_amount'] : 0.0;
$cycles = fuel_cycles($records, $allIncomes);
$cycSum = cycles_cover_summary($cycles);
$inMonth = date('Y-m');
$monthIncome = 0.0;
foreach ($allIncomes as $i) {
    if (substr((string)$i['rdate'], 0, 7) === $inMonth) $monthIncome += (float)$i['amount'];
}
$lastCycle = $cycles ? $cycles[0] : null;

page_start('首页', 'home', $car, $cars);
?>
<div class="hero-wrap">
    <div class="hero-fog"><i class="hero-aurora a1"></i><i class="hero-aurora a2"></i><i class="hero-aurora a3"></i></div>
    <div class="hero-ring" aria-hidden="true"><i></i></div>
    <div class="hero-glow" aria-hidden="true"><i></i></div>
<section class="hero">
    <div class="hero-top">
        <span>综合油耗 · <?= $hasData ? '全部 ' . $stats['count'] . ' 次记录' : ($homeRecords ? '还没有加油记录，先记充电' : '等待第一条记录') ?></span>
        <span class="grade grade-<?= h($grade['tone']) ?>"><?= h($grade['label']) ?></span>
    </div>

    <div class="hero-main">
        <div class="hero-num">
            <b><?= $cons > 0 ? nfmt($cons, 2) : '0.00' ?></b>
            <span>升 / 百公里</span>
        </div>
        <div class="hero-side">
            <span>最近一次</span>
            <b><?= $stats['last_cons'] > 0 ? nfmt($stats['last_cons'], 2) : '—' ?></b>
            <span>升 / 百公里</span>
        </div>
    </div>

    <div class="scale">
        <div class="scale-track"><i style="left: <?= nfmt($pos, 1) ?>%"></i></div>
        <div class="scale-labels">
            <span>2.0 很省</span><span>5.3 适中</span><span>8.7 偏高</span><span>12.0 很费</span>
        </div>
    </div>

    <div class="hero-foot">
        <div>
            <span>平均油费</span>
            <b><?= $stats['cost_per_km'] > 0 ? nfmt($stats['cost_per_km'], 2) : '0.00' ?><em>元/公里</em></b>
        </div>
        <div>
            <span>平均行程</span>
            <b><?= $stats['km_per_day'] > 0 ? nfmt($stats['km_per_day'], 0) : '0' ?><em>公里/天</em></b>
        </div>
        <div>
            <span>累计油费（实付）</span>
            <b><?= $stats['total_amount'] > 0 ? money($stats['total_amount']) : '0.00' ?><em>元</em></b>
        </div>
    </div>
</section>
</div>

<?php $odoOv = odo_overview($records); ?>
<div class="stat-grid">
    <div class="stat">
        <span><?= icon('road') ?><?= $odoOv['span'] > 0 ? '累计行程' : ($odoOv['last'] > 0 ? '最新表显' : '累计行程') ?></span>
        <b><?= nfmt($odoOv['span'] > 0 ? $odoOv['span'] : $odoOv['last'], 0) ?><em>公里</em></b>
    </div>
    <div class="stat">
        <span><?= icon('drop') ?>累计加油</span>
        <b><?= nfmt($stats['total_liters'], 0) ?><em>升</em></b>
    </div>
    <div class="stat">
        <span><?= icon('fuel') ?>加油次数</span>
        <b><?= (int)$stats['count'] ?><em>次</em></b>
    </div>
    <div class="stat">
        <span><?= icon('wallet') ?>平均油价</span>
        <b><?= $stats['avg_price'] > 0 ? nfmt($stats['avg_price'], 2) : '0.00' ?><em>元/升</em></b>
    </div>
</div>

<div class="cols">
    <div class="stack">
        <div class="card chart-card" style="margin-top:0">
            <div class="section-head">
                <h2>油耗趋势<small><?= !empty($stats['intervals_est']) ? '按相邻两次加油估算' : '按加满区间计算' ?></small></h2>
                <a class="section-link" href="stats.php?car=<?= $carId ?>">详细统计<?= icon('chev') ?></a>
            </div>
            <?php if ($hasTrend): ?>
                <div class="chart" data-chart="trend" data-car="<?= $carId ?>"></div>
            <?php else: ?>
                <div class="chart-empty">
                    <?= icon('chart') ?>
                    <span><?= $hasData ? '再记一次“加满”，就能算出这段路的油耗' : '记录两次加满后的加油数据，这里就会出现油耗曲线' ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="section-head">
                <h2>最近记录<small><?= $recentMeta ?></small></h2>
                <a class="section-link" href="records.php?car=<?= $carId ?>">全部记录<?= icon('chev') ?></a>
            </div>
            <?php if ($homeRecords): ?>
                <div class="loglist">
                    <?= log_list($homeRecords, $stats['intervals'], 5) ?>
                </div>
            <?php else: ?>
                <?= empty_state('还没有记录', $carIsCharge ? '这是纯电车，记一笔充电，电耗会在统计页单独算。' : '记下第一笔加油，平均油耗、每公里油费会自动算出来。', $carIsCharge ? '记一笔充电' : '记一笔加油', 'record.php?car=' . $carId) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="section-head"><h2>这辆车的账本</h2></div>
            <div class="table-wrap">
                <table class="grid">
                    <colgroup><col style="width:52%"><col style="width:48%"></colgroup>
                    <tbody>
                        <tr><td>百公里油费</td><td class="num hl">¥<?= $cons > 0 ? money($stats['avg_price'] * $cons) : '0.00' ?></td></tr>
                        <tr><td>累计实付</td><td class="num hl">¥<?= money($stats['total_amount']) ?></td></tr>
                        <tr><td>单次平均花费</td><td class="num">¥<?= $stats['count'] > 0 ? money($stats['total_amount'] / $stats['count']) : '0.00' ?></td></tr>
                        <tr><td>总优惠</td><td class="num">¥<?= money($stats['total_discount']) ?></td></tr>
                        <tr><td>单次平均加油</td><td class="num"><?= $stats['count'] > 0 ? slim($stats['total_liters'] / $stats['count'], 1) : '0' ?> 升</td></tr>
                        <tr><td>统计区间</td><td class="num"><?= $stats['first_date'] ? h($stats['first_date']) . ' 起' : '—' ?></td></tr>
                        <tr><td>已记录天数</td><td class="num"><?= (int)$stats['days'] ?> 天</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="section-head">
                <h2>顺风车收入<small><?= (int)$incomeStats['count'] ?> 笔</small></h2>
                <a class="section-link" href="income.php?car=<?= $carId ?>">记账<?= icon('chev') ?></a>
            </div>
            <div class="table-wrap">
                <table class="grid">
                    <colgroup><col style="width:52%"><col style="width:48%"></colgroup>
                    <tbody>
                        <tr><td>累计收入</td><td class="num hl">¥<?= money($incomeStats['total']) ?></td></tr>
                        <tr><td>本月收入</td><td class="num">¥<?= money($monthIncome) ?></td></tr>
                        <tr><td>不计油耗费用</td><td class="num">¥<?= money($otherPaid) ?></td></tr>
                        <tr><td>加油实付</td><td class="num">¥<?= money($stats['total_amount']) ?></td></tr>
                        <tr><td>油费覆盖率</td><td class="num <?= $stats['total_amount'] > 0 && $netIncome >= $stats['total_amount'] ? 'hl' : '' ?>">
                            <?= $stats['total_amount'] > 0 ? pct_text($coverRatio) . '%' : '—' ?></td></tr>
                        <?php if ($lastCycle): ?>
                        <tr><td>最近区间结余</td><td class="num <?= $lastCycle['diff'] >= 0 ? 'hl' : 'danger-text' ?>">
                            <?= $lastCycle['diff'] >= 0 ? '+' : '−' ?>¥<?= money(abs($lastCycle['diff'])) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="hint" style="margin-top:12px;line-height:1.75">
                <?php if (!$incomeStats['count']): ?>
                    跑顺风车的钱记进来，就能看出收入够不够覆盖油费。
                <?php elseif ($stats['total_amount'] > 0): ?>
                    <?php if ($netIncome >= 0): ?>
                        收入先扣掉不计油耗的费用 ¥<?= money($otherPaid) ?>，剩 ¥<?= money($netIncome) ?>；
                        <?php if ($netIncome >= $stats['total_amount']): ?>
                            已经覆盖全部油费，还多出 ¥<?= money($netIncome - $stats['total_amount']) ?>。
                        <?php else: ?>
                            还差 ¥<?= money($stats['total_amount'] - $netIncome) ?> 才能覆盖全部油费。
                        <?php endif; ?>
                    <?php else: ?>
                        不计油耗的费用 ¥<?= money($otherPaid) ?> 已经超出收入 ¥<?= money(-$netIncome) ?>，再算上加油实付 ¥<?= money($stats['total_amount']) ?>，共差 ¥<?= money($stats['total_amount'] - $netIncome) ?>。
                    <?php endif; ?>
                <?php else: ?>
                    还没有加油记录，暂时算不出覆盖率。
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="section-head"><h2>车辆档案</h2></div>
            <div class="table-wrap">
                <table class="grid">
                    <colgroup><col style="width:52%"><col style="width:48%"></colgroup>
                    <tbody>
                        <tr><td>名称</td><td class="num"><?= h($car['name']) ?></td></tr>
                        <tr><td>车型</td><td class="num"><?= $car['model'] !== '' ? h($car['model']) : '未填写' ?></td></tr>
                        <tr><td>油品</td><td class="num"><?= h(fuel_label($car['fuel_type'])) ?></td></tr>
                        <tr><td>油箱容量</td><td class="num"><?= (float)$car['tank'] > 0 ? slim($car['tank'], 1) . ' 升' : '未填写' ?></td></tr>
                        <?php if ((float)($car['battery'] ?? 0) > 0): ?>
                        <tr><td>电池容量</td><td class="num"><?= slim($car['battery'], 1) ?> kWh</td></tr>
                        <?php endif; ?>
                        <tr><td>最新里程</td><td class="num"><?= $lastOdoAny > 0 ? nfmt($lastOdoAny, 0) . ' 公里' : '—' ?></td></tr>
                    </tbody>
                </table>
            </div>
            <div style="display:flex;gap:9px;margin-top:14px">
                <a class="btn btn-ghost btn-sm" href="cars.php?car=<?= $carId ?>">编辑车辆</a>
                <a class="btn btn-ghost btn-sm" href="export.php?car=<?= $carId ?>"><?= icon('download') ?>导出 CSV</a>
            </div>
        </div>
    </div>
</div>
<?php page_end(); ?>
