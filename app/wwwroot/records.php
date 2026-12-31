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
$carId = (int)($_GET['car'] ?? $_POST['car'] ?? 0);
$car = $carId ? car_get($carId) : null;
if (!$car) {
    $carId = current_car_id();
    $car = car_get($carId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'delete' && $id) {
        $rec = record_get($id);
        if ($rec && (int)$rec['car_id'] === $carId) {
            record_delete($id);
            flash_set('ok', '已删除 ' . $rec['rdate'] . (record_is_maint($rec) ? ' 的保养记录' : (record_is_charge($rec) ? ' 的充电记录' : (record_is_extra($rec) ? ' 的' . extra_label($rec) . '记录' : ' 的加油记录'))));
        }
    }
    $backMonth = trim((string)($_POST['month'] ?? ''));
    $backPage = max(1, (int)($_POST['p'] ?? 1));
    $back = ['car' => $carId];
    if ($backMonth !== '') $back['month'] = $backMonth;
    if ($backPage > 1) $back['p'] = $backPage;
    redirect('records.php?' . http_build_query($back));
}

$month = q('month');
$allRecords = records_all($carId);
$allStats = fuel_stats($allRecords);
$records = $month ? records_all($carId, $month) : $allRecords;
$stats = $month ? fuel_stats($records) : $allStats;

$perPage = 50;
$totalRecords = count($records);
$totalPages = max(1, (int)ceil($totalRecords / $perPage));
$page = min(max(1, (int)q('p')), $totalPages);
$pageRecords = array_slice($records, ($page - 1) * $perPage, $perPage);

// 区间油耗始终基于全量记录，筛月不打断“上次加满”的基准
$shownCons = [];
foreach ($records as $r) {
    $rid = (int)$r['id'];
    if (isset($allStats['intervals'][$rid])) {
        $shownCons[] = $allStats['intervals'][$rid]['cons'];
    }
}
$shownAvgCons = $shownCons ? array_sum($shownCons) / count($shownCons) : 0;

// 可选月份
$months = [];
foreach ($allRecords as $r) {
    $m = substr($r['rdate'], 0, 7);
    if (!isset($months[$m])) $months[$m] = 0;
    $months[$m]++;
}
arsort($months);

// 顺风车收入覆盖：始终基于全量记录，和月份筛选无关
$allIncomes = incomes_all($carId);
$cycles = fuel_cycles($allRecords, $allIncomes);
$cycSum = cycles_cover_summary($cycles);

page_start('加油、充电与保养', 'records', $car, $cars);
?>
<div class="card">
    <div class="section-head list-head">
        <h2>加油、充电、保养与其他费用<small><?= count($records) ?> 条<?= $month ? ' · ' . h($month) : '' ?></small></h2>
        <div class="tools">
            <form method="get" action="records.php" class="seg" style="align-items:center">
                <input type="hidden" name="car" value="<?= $carId ?>">
                <select name="month" data-autosubmit
                        style="border:0;background:transparent;font-family:inherit;font-size:12.5px;color:var(--ink-2);padding:4px 8px;cursor:pointer">
                    <option value="">全部月份</option>
                    <?php foreach ($months as $m => $cnt): ?>
                        <option value="<?= h($m) ?>" <?= $month === $m ? 'selected' : '' ?>><?= h($m) ?>（<?= $cnt ?> 次）</option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a class="btn btn-ghost btn-sm" href="export.php?car=<?= $carId ?><?= $month ? '&month=' . h($month) : '' ?>">
                <?= icon('download') ?>导出
            </a>
        </div>
    </div>

    <?php if ($records): ?>
        <?php $odoOv = odo_overview($records); ?>
        <div class="stat-grid" style="margin:0 0 14px">
            <div class="stat stat-flat">
                <span><?= $odoOv['span'] > 0 ? '里程' : ($odoOv['last'] > 0 ? '最新表显' : '里程') ?></span><b><?= nfmt($odoOv['span'] > 0 ? $odoOv['span'] : $odoOv['last'], 0) ?><em>公里</em></b>
            </div>
            <div class="stat stat-flat">
                <span>加油量</span><b><?= nfmt($stats['total_liters'], 1) ?><em>升</em></b>
            </div>
            <div class="stat stat-flat">
                <span>实付油费</span><b><?= money($stats['total_amount']) ?><em>元</em></b>
            </div>
            <div class="stat stat-flat">
                <span><?= $month ? '区间均值' : '最近油耗' ?></span><b><?= $month ? ($shownAvgCons > 0 ? nfmt($shownAvgCons, 2) : '—') : ($stats['last_cons'] > 0 ? nfmt($stats['last_cons'], 2) : '—') ?><em>升/百公里</em></b>
            </div>
        </div>

        <div class="loglist">
            <?= log_list($pageRecords, $allStats['intervals'], 0, true, ['p' => $page > 1 ? $page : '', 'month' => $month]) ?>
        </div>
        <?= pager('records.php', 'p', $page, $totalRecords, $perPage, ['car' => $carId, 'month' => $month]) ?>
    <?php else: ?>
        <?= empty_state(
            $month ? '这个月还没有记录' : '还没有记录',
            $month ? '换个月份看看，或者记一笔新的加油。' : '从第一笔加油开始，油耗曲线和月度开销会自动长出来；保养费用可以单独记一笔保养。',
            '记一笔加油',
            'record.php?car=' . $carId
        ) ?>
    <?php endif; ?>
</div>

<?php if ($cycles): ?>
<div class="card" style="margin-top:16px">
    <div class="section-head">
        <?php
        $hasEst = false; $hasExact = false;
        foreach ($cycles as $c) { if (!empty($c['est'])) $hasEst = true; else $hasExact = true; }
        $modeText = $hasEst && $hasExact ? '加满区间精确 · 其余估算' : ($hasEst ? '按相邻两次加油估算' : '上个加满 → 本次加满');
        ?>
        <h2>加油区间 · 收入覆盖<small><?= $modeText ?></small></h2>
        <a class="section-link" href="income.php?car=<?= $carId ?>"><?= icon('cash') ?>收入明细</a>
    </div>
    <div class="mlist mob-only">
        <?php foreach (array_slice($cycles, 0, 5) as $c): ?>
            <div class="mrow">
                <div class="mrow-top">
                    <b><?= h(substr($c['from_date'], 5)) ?> → <?= h(substr($c['to_date'], 5)) ?></b>
                    <span class="amt <?= $c['diff'] >= 0 ? 'is-good' : 'is-bad' ?>"><?= $c['diff'] >= 0 ? '+' : '−' ?>¥<?= money(abs($c['diff'])) ?></span>
                </div>
                <div class="mrow-sub">
                    <span><?= $c['km'] > 0 ? nfmt($c['km'], 0) . ' km' : '无里程' ?></span>
                    <span>油费 ¥<?= money($c['cost']) ?></span>
                    <?php if ($c['other'] > 0): ?><span>杂费 ¥<?= money($c['other']) ?></span><?php endif; ?>
                    <span>收入 ¥<?= money($c['income']) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="table-wrap desk-only">
        <table class="grid wide">
            <colgroup>
                <col style="width:20%"><col style="width:11%"><col style="width:14%">
                <col style="width:11%"><col style="width:14%"><col style="width:18%"><col style="width:12%">
            </colgroup>
            <thead>
                <tr><th>区间</th><th>里程</th><th>油费</th><th>杂费</th><th>收入</th><th>结余</th><th>覆盖率</th></tr>
            </thead>
            <tbody>
            <?php foreach (array_slice($cycles, 0, 5) as $c): ?>
                <tr>
                    <td><?= h(substr($c['from_date'], 5)) ?> → <?= h(substr($c['to_date'], 5)) ?></td>
                    <td class="num"><?= $c['km'] > 0 ? nfmt($c['km'], 0) . ' km' : '—' ?></td>
                    <td class="num">¥<?= money($c['cost']) ?></td>
                    <td class="num">¥<?= money($c['other']) ?></td>
                    <td class="num">¥<?= money($c['income']) ?></td>
                    <td class="num <?= $c['diff'] >= 0 ? 'hl' : 'danger-text' ?>"><?= $c['diff'] >= 0 ? '+' : '−' ?>¥<?= money(abs($c['diff'])) ?></td>
                    <td class="num"><?= $c['cost'] > 0 ? pct_text($c['cover']) . '%' : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="hint" style="margin-top:10px;line-height:1.8">
        近 <?= min(5, count($cycles)) ?> 个区间：油费合计 <b>¥<?= money(array_sum(array_column(array_slice($cycles, 0, 5), 'cost'))) ?></b>，
        <?php $other5 = array_sum(array_column(array_slice($cycles, 0, 5), 'other')); if ($other5 > 0): ?>杂费 <b>¥<?= money($other5) ?></b>，<?php endif; ?>
        顺风车收入 <b>¥<?= money(array_sum(array_column(array_slice($cycles, 0, 5), 'income'))) ?></b>。
        <?php if ($allIncomes): ?>
            全部 <?= count($cycles) ?> 个区间累计覆盖率 <b><?= $cycSum['cost'] > 0 ? pct_text($cycSum['ratio']) . '%' : '—' ?></b>（收入先扣掉保养、充电、其他费用等不计油耗的费用）。
        <?php else: ?>
            还没有收入记录，<a href="income.php?car=<?= $carId ?>">记一笔顺风车收入</a> 就能看出油钱有没有被覆盖。
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card" style="margin-top:16px">
    <div class="section-head"><h2>说明</h2></div>
    <div class="hint" style="line-height:1.8;font-size:12.5px">
        区间油耗按“满箱法”计算：<b>本次加满的油量 + 期间未加满的油量</b> ÷ 两次加满之间的行驶里程 × 100。
        标为“未加满”的记录会计入下一次加满的油耗，不单独出数。删除记录后所有区间会自动重算。<br>
        标“保养”“其他费用”的记录只占一行流水，<b>不计入加油量、油费、油耗和加油站统计</b>；保养的里程表读数仍会参与下次加油的里程校验。
    </div>
</div>
<?php page_end(); ?>
