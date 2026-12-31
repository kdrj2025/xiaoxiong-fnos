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
}

$records = records_all($carId);
$stats = fuel_stats($records);
$months = monthly_stats($records, 12);
$hasTrend = count($stats['intervals']) >= 1;

// 最佳 / 最差区间
$best = null;
$worst = null;
$byId = [];
foreach ($records as $r) $byId[(int)$r['id']] = $r;
foreach ($stats['intervals'] as $rid => $iv) {
    if (!isset($byId[$rid])) continue;
    $row = ['date' => $byId[$rid]['rdate'], 'cons' => $iv['cons'], 'km' => $iv['km'], 'liters' => $iv['liters'], 'odo' => $byId[$rid]['odo']];
    if ($best === null || $row['cons'] < $best['cons']) $best = $row;
    if ($worst === null || $row['cons'] > $worst['cons']) $worst = $row;
}

$annualAmount = 0.0;
$annualLiters = 0.0;
$annualKm = 0.0;
foreach ($months as $m) {
    $annualAmount += (float)$m['amount'];
    $annualLiters += (float)$m['liters'];
    $annualKm += (float)$m['km'];
}

$charge = charge_stats($records);
$chargeStations = charge_station_stats($records);
$odoSpan = records_odo_span($records);
$spendAll = (float)$stats['total_amount'] + (float)$charge['amount'];
$costAll = $odoSpan > 0 ? $spendAll / $odoSpan : 0.0;

// 纯电车（车辆油品选「充电」）且已有充电记录、没有任何加油记录时，页面上只留充电相关统计，避免满屏加油空态
$evLite = (string)($car['fuel_type'] ?? '') === '充电' && (int)$stats['count'] === 0 && (int)$charge['count'] > 0;

// 顺风车收入（与月份筛选无关，始终全量）
$incomes = incomes_all($carId);
$iStats = income_stats($incomes);
$otherPaid = other_cost_total($records);   // 不计油耗的费用：保养、其他费用、充电
$netIncome = (float)$iStats['total'] - $otherPaid;
$cycles = fuel_cycles($records, $incomes);
$cycSum = cycles_cover_summary($cycles);
$inMonth = date('Y-m');
$monthIncome = 0.0;
foreach ($incomes as $i) {
    if (substr((string)$i['rdate'], 0, 7) === $inMonth) $monthIncome += (float)$i['amount'];
}

page_start('统计报表', 'stats', $car, $cars);
?>
<?php if (!$evLite): ?>
<?php $odoOv = odo_overview($records); ?>
<div class="stat-grid" style="margin-top:0">
    <div class="stat">
        <span><?= icon('gauge') ?>平均油耗</span>
        <b><?= $stats['avg_cons'] > 0 ? nfmt($stats['avg_cons'], 2) : '0.00' ?><em>升/百公里</em></b>
    </div>
    <div class="stat">
        <span><?= icon('wallet') ?>每公里油费</span>
        <b><?= $stats['cost_per_km'] > 0 ? nfmt($stats['cost_per_km'], 2) : '0.00' ?><em>元</em></b>
    </div>
    <div class="stat">
        <span><?= icon('road') ?><?= $stats['total_km'] > 0 ? '统计里程' : ($odoOv['last'] > 0 ? '最新表显' : '统计里程') ?></span>
        <b><?= nfmt($stats['total_km'] > 0 ? $stats['total_km'] : $odoOv['last'], 0) ?><em>公里</em></b>
    </div>
    <div class="stat">
        <span><?= icon('fuel') ?>统计实付油费</span>
        <b><?= money($stats['total_amount']) ?><em>元</em></b>
    </div>
</div>
<?php endif; ?>

<div class="card" style="margin-top:16px">
    <div class="section-head">
        <h2>顺风车收入<small>共 <?= (int)$iStats['count'] ?> 笔 · 与加油分开算</small></h2>
        <a class="section-link" href="income.php?car=<?= $carId ?>">记账<?= icon('chev') ?></a>
    </div>
    <?php if ($iStats['count'] > 0): ?>
        <div class="stat-grid" style="margin-top:0">
            <div class="stat">
                <span><?= icon('cash') ?>累计收入</span>
                <b><?= money($iStats['total']) ?><em>元</em></b>
            </div>
            <div class="stat">
                <span><?= icon('calendar') ?>本月收入</span>
                <b><?= money($monthIncome) ?><em>元</em></b>
            </div>
            <div class="stat">
                <span><?= icon('list') ?>收入笔数</span>
                <b><?= (int)$iStats['count'] ?><em>笔</em></b>
            </div>
            <div class="stat">
                <span><?= icon('gauge') ?>油费覆盖率</span>
                <b><?= (float)$stats['total_amount'] > 0 ? pct_text(max(0.0, $netIncome) / (float)$stats['total_amount']) : '—' ?><em>%</em></b>
            </div>
        </div>
        <?php if ($iStats['by_platform']): ?>
        <div class="hint" style="margin-top:12px;line-height:1.8">
            按平台：
            <?php $seg = []; foreach ($iStats['by_platform'] as $p) { $seg[] = h($p['name']) . ' ¥' . money($p['amount']) . '（' . (int)$p['count'] . ' 笔）'; } ?>
            <?= implode(' · ', $seg) ?>。
            <?php if ($cycles): ?>
                <br>最近 <?= min(12, count($cycles)) ?> 个区间：油费 ¥<?= money(array_sum(array_column(array_slice($cycles, 0, 12), 'cost'))) ?>，
                <?php $o12 = array_sum(array_column(array_slice($cycles, 0, 12), 'other')); if ($o12 > 0): ?>杂费 ¥<?= money($o12) ?>，<?php endif; ?>
                收入 ¥<?= money(array_sum(array_column(array_slice($cycles, 0, 12), 'income'))) ?>，
                整体覆盖率 <b><?= $cycSum['cost'] > 0 ? pct_text($cycSum['ratio']) . '%' : '—' ?></b>（收入先扣不计油耗费用）。
            <?php endif; ?>
        </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="hint" style="line-height:1.8">
            跑高德、哈啰、嘀嗒顺风车和现金收入都可以记在这里，记了以后就能看出油费被覆盖了多少。
            <a href="income.php?car=<?= $carId ?>">去记一笔收入<?= icon('chev') ?></a>
        </div>
    <?php endif; ?>
</div>

<?php if ($charge['count'] > 0): ?>
<div class="section-head" style="margin:20px 0 10px">
    <h2>充电统计<small>只算充电记录，不混进油耗<?= (int)$stats['count'] === 0 ? ' · 这辆车还没有加油记录' : '' ?></small></h2>
</div>
<div class="stat-grid" style="margin-top:0">
    <div class="stat">
        <span><?= icon('drop') ?>充电次数</span>
        <b><?= (int)$charge['count'] ?><em>次</em></b>
    </div>
    <div class="stat">
        <span><?= icon('gauge') ?>充电度数</span>
        <b><?= nfmt($charge['kwh'], 1) ?><em>kWh</em></b>
    </div>
    <div class="stat">
        <span><?= icon('wallet') ?>充电花费</span>
        <b><?= money($charge['amount']) ?><em>元</em></b>
    </div>
    <div class="stat">
        <span><?= icon('road') ?>电耗</span>
        <b><?= $charge['cons'] > 0 ? nfmt($charge['cons'], 2) : '—' ?><em>kWh/百公里</em></b>
    </div>
</div>
<div class="hint" style="margin-top:10px">
    <?php if ($charge['avg_price'] > 0): ?>平均电价 <?= nfmt($charge['avg_price'], 2) ?> 元/kWh · <?php endif; ?>
    <?php if ($costAll > 0): ?>油 + 电合计 <?= money($spendAll) ?> 元，按总里程 <?= nfmt($odoSpan, 0) ?> 公里算，综合每公里 <b><?= nfmt($costAll, 2) ?></b> 元。<?php else: ?>记录两次充电后就能算出电耗。<?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$evLite): ?>
<div class="cols stats-cols" style="margin-top:16px">
    <div class="card chart-card" style="margin-top:0">
        <div class="section-head">
            <h2>月度油费<small>近 12 个月 · 悬停看油耗</small></h2>
        </div>
        <?php if ($months): ?>
            <div class="chart" data-chart="monthly" data-car="<?= $carId ?>"></div>
        <?php else: ?>
            <div class="chart-empty"><?= icon('calendar') ?><span>记录加油后，这里按月汇总油费和油耗</span></div>
        <?php endif; ?>
    </div>

    <div class="card chart-card" style="margin-top:0">
        <div class="section-head">
            <h2>油耗走势<small><?= $stats['intervals_est'] ? '未勾「已跳枪」，按相邻两次加油估算' : '每个加满区间' ?></small></h2>
        </div>
        <?php if ($hasTrend): ?>
            <div class="chart" data-chart="trend" data-car="<?= $carId ?>"></div>
        <?php else: ?>
            <div class="chart-empty"><?= icon('chart') ?><span>至少要有两笔带里程的加油记录才能画出曲线</span></div>
        <?php endif; ?>
    </div>
</div>

<div class="cols stats-cols" style="margin-top:16px">
    <div class="card chart-card" style="margin-top:0">
        <div class="section-head">
            <h2>油价变化<small>每次加油单价</small></h2>
        </div>
        <?php if ($stats['count']): ?>
            <div class="chart" data-chart="price" data-car="<?= $carId ?>"></div>
        <?php else: ?>
            <div class="chart-empty"><?= icon('drop') ?><span>记录单价后显示油价走势</span></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="section-head"><h2>区间极值<small>最省与最费</small></h2></div>
        <?php if ($best && $worst): ?>
            <div class="table-wrap">
                <table class="grid">
                    <colgroup><col style="width:34%"><col style="width:33%"><col style="width:33%"></colgroup>
                    <thead>
                        <tr><th>类别</th><th>区间里程</th><th>油耗</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>最省油</td>
                            <td class="num"><?= nfmt($best['km'], 0) ?> 公里</td>
                            <td class="num hl"><?= nfmt($best['cons'], 2) ?></td>
                        </tr>
                        <tr>
                            <td>最费油</td>
                            <td class="num"><?= nfmt($worst['km'], 0) ?> 公里</td>
                            <td class="num danger-text"><?= nfmt($worst['cons'], 2) ?></td>
                        </tr>
                        <tr>
                            <td>平均区间</td>
                            <td class="num"><?= count($stats['intervals']) ?> 段</td>
                            <td class="num"><?= nfmt($stats['avg_cons'], 2) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="hint" style="line-height:1.75">
                最省：<?= h($best['date']) ?>，加满 <?= slim($best['liters'], 1) ?> 升跑了 <?= nfmt($best['km'], 0) ?> 公里。<br>
                最费：<?= h($worst['date']) ?>，加满 <?= slim($worst['liters'], 1) ?> 升跑了 <?= nfmt($worst['km'], 0) ?> 公里。
            </div>
        <?php else: ?>
            <?= empty_state('还没有足够的区间', '记录两次加满，就能比较不同路段、季节的油耗差异。') ?>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <div class="section-head">
        <h2>月度明细<small>近 12 个月合计 <?= money($annualAmount) ?> 元<?= $annualKm > 0 ? ' · ' . nfmt($annualKm, 0) . ' 公里' : '' ?></small></h2>
        <a class="section-link" href="export.php?car=<?= $carId ?>"><?= icon('download') ?>导出 CSV</a>
    </div>
    <?php if ($months): ?>
        <div class="mlist mob-only">
            <?php foreach (array_reverse($months) as $m): ?>
            <div class="mrow">
                <div class="mrow-top">
                    <b><?= h($m['month']) ?></b>
                    <span class="amt">¥<?= money($m['amount']) ?></span>
                </div>
                <div class="mrow-sub">
                    <span><?= (int)$m['count'] ?> 次</span>
                    <span><?= $m['km'] > 0 ? nfmt($m['km'], 0) . ' km' : ($m['odo'] > 0 ? '表显 ' . nfmt($m['odo'], 0) : '—') ?></span>
                    <span><?= nfmt($m['liters'], 1) ?> L</span>
                    <span class="hl"><?= $m['avg_cons'] > 0 ? nfmt($m['avg_cons'], 2) : '—' ?> L/100km</span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="table-wrap desk-only">
            <table class="grid wide">
                <colgroup>
                    <col style="width:16%"><col style="width:12%"><col style="width:16%">
                    <col style="width:16%"><col style="width:18%"><col style="width:18%">
                </colgroup>
                <thead>
                    <tr>
                        <th>月份</th><th>加油</th><th>里程</th><th>油量</th><th>平均油耗</th><th>油费</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach (array_reverse($months) as $m): ?>
                    <tr>
                        <td><?= h($m['month']) ?></td>
                        <td class="num"><?= (int)$m['count'] ?> 次</td>
                        <td class="num"><?= $m['km'] > 0 ? nfmt($m['km'], 0) . ' km' : ($m['odo'] > 0 ? '表显 ' . nfmt($m['odo'], 0) : '—') ?></td>
                        <td class="num"><?= nfmt($m['liters'], 1) ?> L</td>
                        <td class="num hl"><?= $m['avg_cons'] > 0 ? nfmt($m['avg_cons'], 2) : '—' ?></td>
                        <td class="num">¥<?= money($m['amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="hint" style="margin-top:10px">
            月度油耗按“加满区间”归属到本次加满所在月份计算；当月没有加满区间（只有一笔基准加油）时，「里程」显示该月最后一笔登记的表显里程、不参与区间合计，「平均油耗」显示为 —。
        </div>
    <?php else: ?>
        <?= empty_state('还没有月度数据', '记录几笔加油后，这里会按月汇总。', '记一笔加油', 'record.php?car=' . $carId) ?>
    <?php endif; ?>
</div>

<div class="card" style="margin-top:16px">
    <?php
    $stPerPage = 50;
    $stStations = station_stats($records);
    $stTotal = count($stStations);
    $stPages = max(1, (int)ceil($stTotal / $stPerPage));
    $stPage = min(max(1, (int)q('sp')), $stPages);
    $stRows = array_slice($stStations, ($stPage - 1) * $stPerPage, $stPerPage);
    $stMax = $stStations ? (int)$stStations[0]['count'] : 0;
    ?>
    <div class="section-head">
        <h2>加油站统计<small>按加油次数排序<?= $stTotal ? ' · 共 ' . $stTotal . ' 个站' : '' ?></small></h2>
    </div>
    <?php if ($stRows): ?>
        <div class="stlist">
            <?php foreach ($stRows as $st): $pct = $stMax > 0 ? $st['count'] / $stMax * 100 : 0; ?>
                <div class="strow">
                    <div class="strow-main">
                        <b><?= h($st['name']) ?></b>
                        <span><?= $st['count'] ?> 次 · 累计 <?= nfmt($st['liters'], 1) ?> 升 · ¥<?= money($st['amount']) ?> · 最近 <?= h(substr($st['last'], 5)) ?></span>
                        <i class="stbar"><em style="width:<?= max(4, round($pct)) ?>%"></em></i>
                    </div>
                    <div class="strow-count"><b><?= $st['count'] ?></b><small>次</small></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?= pager('stats.php', 'sp', $stPage, $stTotal, $stPerPage, ['car' => $carId], '个站') ?>
    <?php else: ?>
        <?= empty_state('还没有加油站记录', '记一笔时填写加油站，这里会按站汇总次数。', '记一笔加油', 'record.php?car=' . $carId) ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($chargeStations): ?>
<?php
$csPerPage = 50;
$csTotal = count($chargeStations);
$csPages = max(1, (int)ceil($csTotal / $csPerPage));
$csPage = min(max(1, (int)q('cp')), $csPages);
$csRows = array_slice($chargeStations, ($csPage - 1) * $csPerPage, $csPerPage);
$csMaxCount = (int)$chargeStations[0]['count'];
?>
<div class="card" style="margin-top:16px">
    <div class="section-head">
        <h2>充电站统计<small>按充电次数排序 · 共 <?= $csTotal ?> 个站</small></h2>
    </div>
    <div class="stlist">
        <?php foreach ($csRows as $st): $pct = $csMaxCount > 0 ? $st['count'] / $csMaxCount * 100 : 0; ?>
            <div class="strow">
                <div class="strow-main">
                    <b><?= h($st['name']) ?></b>
                    <span><?= $st['count'] ?> 次 · 累计 <?= nfmt($st['kwh'], 1) ?> kWh · ¥<?= money($st['amount']) ?> · 最近 <?= h(substr($st['last'], 5)) ?></span>
                    <i class="stbar"><em style="width:<?= max(4, round($pct)) ?>%"></em></i>
                </div>
                <div class="strow-count"><b><?= $st['count'] ?></b><small>次</small></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?= pager('stats.php', 'cp', $csPage, $csTotal, $csPerPage, ['car' => $carId], '个站') ?>
</div>
<?php endif; ?>
<?php page_end(); ?>
