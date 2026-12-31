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

$editId = (int)($_GET['id'] ?? 0);
$editing = $editId ? income_get($editId) : null;
if ($editing && (int)$editing['car_id'] !== $carId) {
    $carId = (int)$editing['car_id'];
    $car = car_get($carId);
}

$errors = [];
$old = [
    'rdate'    => $editing['rdate'] ?? date('Y-m-d'),
    'rtime'    => $editing ? (string)($editing['rtime'] ?? '') : date('H:i'),
    'platform' => $editing['platform'] ?? '高德',
    'amount'   => $editing['amount'] ?? '',
    'note'     => $editing['note'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'save';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete' && $id) {
        $row = income_get($id);
        if ($row && (int)$row['car_id'] === $carId) {
            income_delete($id);
            flash_set('ok', '已删除 ' . $row['rdate'] . ' 的收入记录');
        }
        $backMonth = trim((string)($_POST['month'] ?? ''));
        redirect('income.php?car=' . $carId . ($backMonth !== '' ? '&month=' . rawurlencode($backMonth) : ''));
    }

    foreach (['rdate', 'rtime', 'platform', 'amount', 'note'] as $k) {
        if (isset($_POST[$k]) && is_string($_POST[$k])) {
            $old[$k] = trim($_POST[$k]);
        }
    }

    // 收入时间：和加油表单同一套规则（HH:MM，容错 4 位数字，非法则留空）
    $rtimeRaw = (string)($old['rtime'] ?? '');
    if ($rtimeRaw !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $rtimeRaw)) {
        $dg = preg_replace('/[^0-9]/', '', $rtimeRaw);
        if (strlen($dg) === 4) {
            $rtimeRaw = substr($dg, 0, 2) . ':' . substr($dg, 2, 2);
        } elseif (strlen($dg) === 3) {
            $rtimeRaw = '0' . substr($dg, 0, 1) . ':' . substr($dg, 1, 2);
        } else {
            $rtimeRaw = '';
        }
        if ($rtimeRaw !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $rtimeRaw)) {
            $rtimeRaw = '';
        }
    }
    $old['rtime'] = $rtimeRaw;

    // 收入日期不做“不能晚于今天”的限制：跑完再补记、提前记都可以
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $old['rdate']) || !strtotime($old['rdate'])) {
        $errors[] = '请填写正确的收入日期';
    }
    $amount = (float)str_replace(',', '', $old['amount']);
    if ($old['amount'] === '') {
        $errors[] = '请填写收入金额';
    } elseif ($amount <= 0) {
        $errors[] = '收入金额需要大于 0';
    }
    if (!in_array($old['platform'], income_platforms(), true)) {
        $errors[] = '请选择收入平台';
    }

    if (!$errors) {
        income_save($id ?: null, [
            'car_id'   => $carId,
            'rdate'    => $old['rdate'],
            'rtime'    => $old['rtime'],
            'platform' => $old['platform'],
            'amount'   => $amount,
            'note'     => $old['note'],
        ]);
        flash_set('ok', $id ? '收入记录已更新' : '收入已记账：' . $old['platform'] . ' ¥' . money($amount));
        redirect('income.php?car=' . $carId);
    }
}

$month = q('month');
$allIncomes = incomes_all($carId);
$incomes = $month ? incomes_all($carId, $month) : $allIncomes;
$iStats = income_stats($allIncomes);

$curMonth = date('Y-m');
$monthIncome = 0.0;
$monthCount = 0;
foreach ($allIncomes as $i) {
    if (substr((string)$i['rdate'], 0, 7) === $curMonth) {
        $monthIncome += (float)$i['amount'];
        $monthCount++;
    }
}

// 加油实付合计（用全量记录，和统计页口径一致）
$allRecords = records_all($carId);
$fuelStats = fuel_stats($allRecords);
$fuelPaid = (float)$fuelStats['total_amount'];
$otherPaid = other_cost_total($allRecords);              // 不计油耗的费用：保养、其他费用（停车费、高速通行费、违章罚款等）、充电
$netIncome = (float)$iStats['total'] - $otherPaid;       // 收入先扣掉这些费用，再看能不能覆盖油费
$coverRatio = $fuelPaid > 0 ? max(0.0, $netIncome) / $fuelPaid : 0.0;

$cycles = fuel_cycles($allRecords, $allIncomes);
$cycSum = cycles_cover_summary($cycles);

$perPage = 50;
$total = count($incomes);
$pages = max(1, (int)ceil($total / $perPage));
$page = min(max(1, (int)q('p')), $pages);
$pageRows = array_slice($incomes, ($page - 1) * $perPage, $perPage);

$months = [];
foreach ($allIncomes as $i) {
    $m = substr((string)$i['rdate'], 0, 7);
    if (!isset($months[$m])) $months[$m] = 0;
    $months[$m]++;
}
arsort($months);

$platMax = $iStats['by_platform'] ? (float)$iStats['by_platform'][0]['amount'] : 0.0;
$formTitle = $editing ? '编辑收入记录' : '记一笔收入';

page_start('顺风车收入', 'income', $car, $cars);
?>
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
        <span><?= icon('wallet') ?>加油实付</span>
        <b><?= money($fuelPaid) ?><em>元</em></b>
    </div>
    <div class="stat">
        <span><?= icon('gauge') ?>油费覆盖率</span>
        <b><?= $fuelPaid > 0 ? pct_text($coverRatio) : '—' ?><em>%</em></b>
    </div>
</div>

<div class="hint" style="margin-top:12px;line-height:1.8">
    <?php if ($iStats['count'] === 0): ?>
        还没有收入记录。把每天跑顺风车收到的钱记进来，就能看出油钱是不是被收入覆盖掉了。
    <?php elseif ($fuelPaid > 0): ?>
        累计收入 <b>¥<?= money($iStats['total']) ?></b>，先扣掉不计油耗的费用（保养、充电、其他费用等）<b>¥<?= money($otherPaid) ?></b>；
        <?php if ($netIncome >= 0): ?>
            剩 <b>¥<?= money($netIncome) ?></b>，同期加油实付 <b>¥<?= money($fuelPaid) ?></b>，
            <?php if ($coverRatio >= 1): ?>
                扣减后已经覆盖油费，还多出 <b>¥<?= money($netIncome - $fuelPaid) ?></b>。
            <?php else: ?>
                还差 <b>¥<?= money($fuelPaid - $netIncome) ?></b> 才能覆盖油费（覆盖率 <?= pct_text($coverRatio) ?>%）。
            <?php endif; ?>
        <?php else: ?>
            光这些费用就已经超出收入 <b>¥<?= money(-$netIncome) ?></b>，再加上加油实付 <b>¥<?= money($fuelPaid) ?></b>，一共差 <b>¥<?= money($fuelPaid - $netIncome) ?></b>。
        <?php endif; ?>
    <?php else: ?>
        累计收入 <b>¥<?= money($iStats['total']) ?></b>，共 <?= (int)$iStats['count'] ?> 笔；还没有加油记录，暂时算不了覆盖率。
    <?php endif; ?>
</div>

<div class="card form-card" style="margin-top:16px">
        <div class="form-head">
            <h1><?= h($formTitle) ?></h1>
            <p><?= h($car['name']) ?><?= $car['model'] !== '' ? ' · ' . h($car['model']) : '' ?> · 收入单独记账，不影响油耗</p>
        </div>

        <?php if ($errors): ?>
            <div class="alert">
                <b>还有几处需要修改：</b>
                <ul>
                    <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="income.php" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="car" value="<?= $carId ?>">
            <input type="hidden" name="id" value="<?= $editId ?>">

            <div class="field-grid">
                <div class="field">
                    <label for="i-when-box">收入时间</label>
                    <?php
                    $iText = (string)$old['rdate'] . ((string)($old['rtime'] ?? '') !== '' ? ' ' . $old['rtime'] : '');
                    ?>
                    <button type="button" class="when-box" id="i-when-box" aria-haspopup="dialog" aria-label="选择日期和时间">
                        <span class="when-ic"><?= icon('calendar') ?></span>
                        <span class="when-text" id="i-when-text"><?= h($iText) ?></span>
                        <span class="when-edit">修改</span>
                    </button>
                    <input type="hidden" id="i-date" name="rdate" value="<?= h($old['rdate']) ?>">
                    <input type="hidden" id="i-rtime" name="rtime" value="<?= h((string)($old['rtime'] ?? '')) ?>">
                </div>
                <div class="field">
                    <label for="i-platform">平台</label>
                    <select id="i-platform" name="platform">
                        <?php foreach (income_platforms() as $p): ?>
                            <option value="<?= h($p) ?>" <?= $old['platform'] === $p ? 'selected' : '' ?>><?= h($p) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="i-amount">收入金额 <i>必填</i></label>
                    <div class="input-wrap">
                        <input type="number" class="with-unit" id="i-amount" name="amount" value="<?= h($old['amount']) ?>" step="0.01" min="0" inputmode="decimal" placeholder="例如 42.5" required>
                        <span class="unit">元</span>
                    </div>
                </div>
                <div class="field">
                    <label for="i-note">备注</label>
                    <input type="text" id="i-note" name="note" value="<?= h($old['note']) ?>" maxlength="60" placeholder="例如 温岭→椒江 两单">
                </div>
            </div>

            <div class="form-actions">
                <?php if ($editId): ?>
                    <button class="btn btn-danger" type="submit" name="action" value="delete" formnovalidate
                            data-confirm="删除 <?= h($old['rdate']) ?> 这条收入记录？">删除</button>
                <?php endif; ?>
                <?php if ($editId): ?>
                    <a class="btn btn-ghost" href="income.php?car=<?= $carId ?>">取消</a>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit" name="action" value="save"><?= $editId ? '保存修改' : '保存收入' ?></button>
            </div>
        </form>
</div>

<div class="card" style="margin-top:16px">
    <div class="section-head">
        <?php
        $hasEst = false; $hasExact = false;
        foreach ($cycles as $c) { if (!empty($c['est'])) $hasEst = true; else $hasExact = true; }
        $modeText = $hasEst && $hasExact ? '加满区间精确 · 其余按相邻加油估算' : ($hasEst ? '按相邻两次加油估算' : '上个加满 → 本次加满');
        ?>
        <h2>油费覆盖<small><?= $modeText ?></small></h2>
        <?php if ($cycles): ?>
            <span class="cover-line <?= $cycSum['ratio'] >= 1 ? 'is-good' : 'is-bad' ?>">
                区间合计 ¥<?= money($cycSum['income']) ?> / 油费 ¥<?= money($cycSum['cost']) ?><?php if ($cycSum['other'] > 0): ?> + 杂费 ¥<?= money($cycSum['other']) ?><?php endif; ?>
                · <?= $cycSum['ratio'] >= 1 ? '已覆盖' : '差 ¥' . money(-$cycSum['diff']) ?>
            </span>
        <?php endif; ?>
    </div>
    <?php if ($cycles): ?>
        <div class="mlist mob-only">
            <?php foreach (array_slice($cycles, 0, 12) as $c): ?>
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
                        <span class="hl"><?= $c['cost'] > 0 ? pct_text($c['cover']) . '%' : '—' ?></span>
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
                <?php foreach (array_slice($cycles, 0, 12) as $c): ?>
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
        <?php if (count($cycles) > 12): ?>
            <div class="hint" style="margin-top:10px">只显示最近 12 个区间，共 <?= count($cycles) ?> 个。</div>
        <?php elseif ($hasEst && $hasExact): ?>
            <div class="hint" style="margin-top:10px">两次「已跳枪」加满之间的区间按实际加油费精确计算；其他区间按「上次加油 → 本次加油」估算：这一段路烧的是上次加的那箱油，油费按上次那笔算。</div>
        <?php elseif ($hasEst): ?>
            <div class="hint" style="margin-top:10px">没勾「已跳枪」时，区间按「上次加油 → 本次加油」划分：这一段路烧的是上次加的那箱油，所以油费、油量按上次那笔算；最近一次加油还没跑完，等下次加油后才结算。</div>
        <?php else: ?>
            <div class="hint" style="margin-top:10px">油费按“上次加满之后到本次加满”的加油实付计算；收入按同一区间的收入日期统计。</div>
        <?php endif; ?>
        <?php if ($cycSum['other'] > 0): ?>
            <div class="hint" style="margin-top:6px">「杂费」是区间内保养、充电和其他费用（停车费、高速通行费、违章罚款等）的合计，都不计油耗：先从收入里扣掉，再用剩下的钱看能不能覆盖油费。覆盖率 =（收入 − 杂费）÷ 油费，结余 = 收入 − 杂费 − 油费。</div>
        <?php endif; ?>
    <?php else: ?>
        <?= empty_state('还凑不出一个区间', '至少填两笔带表显里程的加油记录，才能看出这趟油钱有没有被顺风车收入覆盖。', '记一笔加油', 'record.php?car=' . $carId) ?>
    <?php endif; ?>
</div>

<?php if ($iStats['by_platform']): ?>
<div class="card" style="margin-top:16px">
    <div class="section-head"><h2>平台分布<small>按收入金额排序</small></h2></div>
    <div class="stlist">
        <?php foreach ($iStats['by_platform'] as $p): $pct = $platMax > 0 ? $p['amount'] / $platMax * 100 : 0; ?>
            <div class="strow">
                <div class="strow-main">
                    <b><?= h($p['name']) ?></b>
                    <span><?= (int)$p['count'] ?> 笔 · 占比 <?= $iStats['total'] > 0 ? nfmt($p['amount'] / $iStats['total'] * 100, 0) : 0 ?>% · ¥<?= money($p['amount']) ?></span>
                    <i class="stbar"><em style="width:<?= max(4, round($pct)) ?>%"></em></i>
                </div>
                <div class="strow-count"><b>¥<?= money($p['amount']) ?></b></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card" style="margin-top:16px">
    <div class="section-head list-head">
        <h2>收入流水<small><?= $total ?> 笔<?= $month ? ' · ' . h($month) : '' ?></small></h2>
        <div class="tools">
            <form method="get" action="income.php" class="seg" style="align-items:center">
                <input type="hidden" name="car" value="<?= $carId ?>">
                <select name="month" data-autosubmit
                        style="border:0;background:transparent;font-family:inherit;font-size:12.5px;color:var(--ink-2);padding:4px 8px;cursor:pointer">
                    <option value="">全部月份</option>
                    <?php foreach ($months as $m => $cnt): ?>
                        <option value="<?= h($m) ?>" <?= $month === $m ? 'selected' : '' ?>><?= h($m) ?>（<?= $cnt ?> 笔）</option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a class="btn btn-ghost btn-sm" href="export.php?car=<?= $carId ?>&type=income<?= $month ? '&month=' . h($month) : '' ?>">
                <?= icon('download') ?>导出
            </a>
        </div>
    </div>

    <?php if ($pageRows): ?>
        <div class="ilist">
            <?php foreach ($pageRows as $row): ?>
                <div class="irow">
                    <div class="irow-date">
                        <b><?= h(substr($row['rdate'], 5)) ?></b>
                        <span class="irow-wd"><?= h(substr($row['rdate'], 0, 4)) ?> · <?= h(weekday_cn($row['rdate'])) ?></span>
                        <?php if (trim((string)($row['rtime'] ?? '')) !== ''): ?><span class="irow-time"><?= h($row['rtime']) ?></span><?php endif; ?>
                    </div>
                    <div class="irow-main">
                        <div class="irow-top">
                            <span class="tag-plat"><?= h(income_platform((string)$row['platform'])) ?></span>
                            <?php if (trim((string)$row['note']) !== ''): ?>
                                <span class="irow-note"><?= h($row['note']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="iamt">+¥<?= money($row['amount']) ?></div>
                    <div class="irow-act">
                        <a class="iconbtn" href="income.php?car=<?= $carId ?>&id=<?= (int)$row['id'] ?>" title="编辑" aria-label="编辑"><?= icon('edit') ?></a>
                        <form method="post" action="income.php" style="display:contents">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="car" value="<?= $carId ?>">
                            <?php if ($month !== ''): ?><input type="hidden" name="month" value="<?= h($month) ?>"><?php endif; ?>
                            <button class="iconbtn danger" type="submit" title="删除" aria-label="删除"
                                    data-confirm="删除 <?= h($row['rdate']) ?> 这条收入记录？"><?= icon('trash') ?></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?= pager('income.php', 'p', $page, $total, $perPage, ['car' => $carId, 'month' => $month], '笔') ?>
    <?php else: ?>
        <?= empty_state(
            $month ? '这个月还没有收入' : '还没有收入记录',
            $month ? '换个月份看看，或者在上面记一笔。' : '在上面的表单里记第一笔顺风车收入，油费覆盖率会自动算出来。'
        ) ?>
    <?php endif; ?>
</div>
<?php page_end(); ?>
