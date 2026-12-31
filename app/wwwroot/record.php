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
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$editing = $editId ? record_get($editId) : null;
if ($editing && (int)$editing['car_id'] !== $carId) {
    $carId = (int)$editing['car_id'];
    $car = car_get($carId);
}

$errors = [];
$carFuel = (string)($car['fuel_type'] ?? '');
// 车辆常用油品：纯电车新建直接进充电登记；油电混合先按加油记，随时可切充电
$defFuel = $carFuel === '油电混合' ? '92#汽油' : $carFuel;
$old = [
    'kind'     => $editing ? record_kind($editing) : ($carFuel === '充电' ? 'charge' : 'fuel'),
    'rdate'    => $editing['rdate'] ?? date('Y-m-d'),
    'rtime'    => $editing ? (string)($editing['rtime'] ?? '') : date('H:i'),
    'odo'      => $editing['odo'] ?? '',
    'liters'   => $editing['liters'] ?? '',
    'price'    => $editing['price'] ?? '',
    'amount'   => $editing['amount'] ?? '',
    'discount' => $editing['discount'] ?? '',
    'is_full'  => $editing['is_full'] ?? 1,
    'low_light' => $editing['low_light'] ?? 0,
    'station'  => $editing['station'] ?? '',
    'fuel_type' => $editing['fuel_type'] ?? $defFuel,
    'note'     => $editing['note'] ?? '',
];
// 老记录里类型存的是旧称「停车&违章」，编辑时统一显示成「其他费用」
if ($old['fuel_type'] === '停车&违章') {
    $old['fuel_type'] = '其他费用';
}

$stations = recent_stations($carId, 6);
$chargeStations = recent_charge_stations($carId, 6);
$lastOdo = record_prev_odo($carId, $old['rdate'], $editId);
$range = record_odo_range($carId, $editId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete' && $editId) {
        record_delete($editId);
        flash_set('ok', '记录已删除');
        redirect('records.php?car=' . $carId);
    }

    foreach ($old as $k => $v) {
        if (isset($_POST[$k]) && is_string($_POST[$k])) {
            $old[$k] = trim($_POST[$k]);
        }
    }
    $old['is_full'] = !empty($_POST['is_full']) ? 1 : 0;
    $old['low_light'] = !empty($_POST['low_light']) ? 1 : 0;
    // 时间精确到时分，可留空；容错只填了 1034 / 834 这种纯数字
    $rtimeRaw = trim((string)($old['rtime'] ?? ''));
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

    $kind = $old['fuel_type'] === '保养' ? 'maintenance'
        : ($old['fuel_type'] === '充电' ? 'charge'
            : (($old['fuel_type'] === '其他费用' || $old['fuel_type'] === '停车&违章') ? 'extra' : 'fuel'));
    $kindName = $kind === 'maintenance' ? '保养'
        : ($kind === 'charge' ? '充电'
            : ($kind === 'extra' ? extra_label([]) : '加油'));

    $date = $old['rdate'];
    $ts = strtotime($date);
    if (!$ts || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $errors[] = '请填写正确的' . $kindName . '日期';
    } elseif ($date > date('Y-m-d')) {
        $errors[] = $kindName . '日期不能晚于今天';
    }

    $odo = (float)str_replace(',', '', $old['odo']);
    $liters = (float)str_replace(',', '', $old['liters']);
    $price = (float)str_replace(',', '', $old['price']);
    $amount = (float)str_replace(',', '', $old['amount']);
    $paidRaw = trim((string)($_POST['paid'] ?? ''));
    $paid = $paidRaw === '' ? null : (float)str_replace(',', '', $paidRaw);

    if ($kind !== 'extra' && ($old['odo'] === '' || $odo < 0)) {
        $errors[] = '请填写里程表读数';
    }
    if ($odo < 0) {
        $errors[] = '里程表读数不能是负数';
    }

    $discount = 0;
    if ($kind === 'extra') {
        // 其他费用（停车费、高速通行费、违章罚款等）：只记日期、地点（可选）和金额；里程、油量、单价都不参与
        if ($amount < 0) {
            $errors[] = '金额不能是负数';
        } elseif ($amount <= 0) {
            $errors[] = '请填写' . $kindName . '金额';
        }
    } elseif ($kind === 'maintenance') {
        // 保养登记：只关心日期、里程、花的钱；升数/单价/是否加满/加油站都不参与
        if ($amount < 0) {
            $errors[] = '保养金额不能是负数';
        } elseif ($amount <= 0) {
            $errors[] = '请填写保养金额';
        }
    } elseif ($kind === 'charge') {
        // 充电登记：充电量存 liters(KwH)、电价存 price(元/KwH)，不需要是否加满
        if ($liters <= 0 && $amount > 0 && $price > 0) {
            // 只填了花费，按电价反算度数
            $liters = round($amount / $price, 2);
            $old['liters'] = (string)$liters;
        }
        if ($old['liters'] === '' || $liters <= 0) {
            $errors[] = '请填写充电量或充电金额（填了金额记得有电价）';
        }
        if ($price < 0 || $amount < 0 || ($paid !== null && $paid < 0)) {
            $errors[] = '电价和金额不能是负数';
        }
        if ($price <= 0 && $paid !== null && $paid > 0 && $liters > 0) {
            $price = round($paid / $liters, 3);
        }
        if ($amount <= 0 && $price > 0 && $liters > 0) {
            $amount = round($price * $liters, 2);
        }
        if ($amount <= 0) {
            $errors[] = '请填写电价或充电金额';
        }
        if ($paid !== null && $amount > 0) {
            if ($paid > $amount + 0.01) {
                $errors[] = '实付金额不能大于充电金额（' . money($amount) . ' 元）';
            } else {
                $discount = round($amount - $paid, 2);
                if ($discount < 0) $discount = 0;
            }
        }
    } else {
        if ($liters <= 0 && $amount > 0 && $price > 0) {
            // 只填了加油金额（例如“加 200”），按单价反算升数
            $liters = round($amount / $price, 2);
            $old['liters'] = (string)$liters;
        }
        if ($old['liters'] === '' || $liters <= 0) {
            $errors[] = '请填写加油量或加油金额（填金额时要有单价）';
        }
        if ($price < 0 || $amount < 0 || ($paid !== null && $paid < 0)) {
            $errors[] = '单价和金额不能是负数';
        }
        if ($price <= 0 && $paid !== null && $paid > 0 && $liters > 0) {
            $price = round($paid / $liters, 3);
        }
        if ($amount <= 0 && $price > 0 && $liters > 0) {
            $amount = round($price * $liters, 2);
        }
        if ($amount <= 0) {
            $errors[] = '请填写单价或加油金额';
        }
        if ($paid !== null && $amount > 0) {
            if ($paid > $amount + 0.01) {
                $errors[] = '实付金额不能大于加油金额（' . money($amount) . ' 元）';
            } else {
                $discount = round($amount - $paid, 2);
                if ($discount < 0) $discount = 0;
            }
        }
    }

    // 里程表顺手校验（不改历史，只挡明显矛盾的输入）；其他费用不记里程，跳过
    if (!$errors && $kind !== 'extra') {
        $prev = record_prev_odo($carId, $date, $editId);
        if ($prev !== null && $odo < $prev) {
            $errors[] = '里程表读数应不小于 ' . nfmt($prev, 0) . ' 公里（' . h($date) . ' 之前的记录）';
        }
        $nextSt = db()->prepare("SELECT MIN(odo) FROM records WHERE car_id = ? AND rdate > ? AND id <> ?");
        $nextSt->execute([$carId, $date, $editId]);
        $next = $nextSt->fetchColumn();
        if ($next !== false && $next !== null && $odo > (float)$next) {
            $errors[] = '里程表读数应不大于 ' . nfmt((float)$next, 0) . ' 公里（之后日期的记录）';
        }
    }

    if (!$errors) {
        $data = [
            'car_id'    => $carId,
            'kind'      => $kind,
            'rdate'     => $date,
            'rtime'     => (string)($old['rtime'] ?? ''),
            'odo'       => $kind === 'extra' ? 0.0 : $odo,
            'liters'    => ($kind === 'maintenance' || $kind === 'extra') ? 0.0 : $liters,
            'price'     => ($kind === 'maintenance' || $kind === 'extra') ? 0.0 : $price,
            'amount'    => $amount,
            'discount'  => ($kind === 'maintenance' || $kind === 'extra') ? 0.0 : $discount,
            'is_full'   => ($kind === 'maintenance' || $kind === 'extra') ? 0 : ($kind === 'charge' ? 0 : $old['is_full']),
            'low_light' => $kind === 'fuel' ? (int)$old['low_light'] : 0,
            'station'   => $kind === 'maintenance' ? '' : $old['station'],
            'fuel_type' => $kind === 'maintenance'
                ? '保养'
                : ($kind === 'charge'
                    ? '充电'
                    : ($kind === 'extra'
                        ? '其他费用'
                        : ($old['fuel_type'] === '' ? ($defFuel !== '' ? $defFuel : '92#汽油') : $old['fuel_type']))),
            'note'      => $old['note'],
        ];
        record_save($editId ?: null, $data);
        if ($kind === 'maintenance') {
            flash_set('ok', $editId ? '保养记录已更新' : '保养记录已保存，不计入油耗统计');
        } elseif ($kind === 'charge') {
            flash_set('ok', $editId ? '充电记录已更新' : '充电记录已保存，不计入油耗统计');
        } elseif ($kind === 'extra') {
            flash_set('ok', $editId ? $kindName . '记录已更新' : $kindName . '记录已保存，不计入油耗统计');
        } else {
            flash_set('ok', $editId ? '记录已更新，油耗已重新计算' : '加油记录已保存，油耗已重新计算');
        }
        redirect('records.php?car=' . $carId);
    }
    $old['kind'] = $kind;
}

if ($lastOdo === null && $range['n'] > 0) {
    $lastOdo = (float)$range['mn'];
}

$isMaint = ($old['kind'] === 'maintenance');
$isCharge = ($old['kind'] === 'charge');
$isExtra = ($old['kind'] === 'extra');
$kindWord = $isMaint ? '保养' : ($isCharge ? '充电' : ($isExtra ? extra_label($old) : '加油'));
$formTitle = $editId
    ? '编辑' . $kindWord . '记录'
    : '记一笔' . $kindWord;

page_start($formTitle, 'records', $car, $cars);
?>
<div class="panel">
    <div class="card form-card">
        <div class="form-head">
            <h1 id="form-title"
                data-fuel="<?= h($editId ? '编辑加油记录' : '记一笔加油') ?>"
                data-maint="<?= h($editId ? '编辑保养记录' : '记一笔保养') ?>"
                data-charge="<?= h($editId ? '编辑充电记录' : '记一笔充电') ?>"
                data-extra="<?= h($editId ? '编辑其他费用记录' : '记一笔其他费用') ?>"><?= h($formTitle) ?></h1>
            <p><?= h($car['name']) ?><?= $car['model'] !== '' ? ' · ' . h($car['model']) : '' ?> · <span id="form-sub"
                data-fuel="满箱法自动算油耗"
                data-maint="保养只记录里程和花费，不计入油耗统计"
                data-charge="充电只记录度数和花费，单独统计，不混进油耗"
                data-extra="停车费、高速通行费、违章罚款等单独记账，不计入油耗统计"><?= $isMaint
                    ? '保养只记录里程和花费，不计入油耗统计'
                    : ($isCharge ? '充电只记录度数和花费，单独统计，不混进油耗'
                        : ($isExtra ? '停车费、高速通行费、违章罚款等单独记账，不计入油耗统计' : '满箱法自动算油耗，数据只存在你的 NAS 上')) ?></span></p>
        </div>

        <?php if ($errors): ?>
            <div class="alert">
                <b>还有几处需要修改：</b>
                <ul>
                    <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form id="fuel-form" method="post" action="record.php" data-kind="<?= $isMaint ? 'maintenance' : ($isCharge ? 'charge' : ($isExtra ? 'extra' : 'fuel')) ?>" data-battery="<?= (float)($car['battery'] ?? 0) > 0 ? rtrim(rtrim(number_format((float)$car['battery'], 1, '.', ''), '0'), '.') : '' ?>" data-last-odo="<?= $lastOdo !== null ? rtrim(rtrim(number_format($lastOdo, 1, '.', ''), '0'), '.') : '' ?>" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="car" value="<?= $carId ?>">
            <input type="hidden" name="id" value="<?= $editId ?>">

            <div class="field-grid">
                <div class="field">
                    <label id="f-date-label"><?= $kindWord ?>时间</label>
                    <?php
                    $dtDate = (string)$old['rdate'];
                    $dtTime = (string)($old['rtime'] ?? '');
                    $dtText = $dtDate . ($dtTime !== '' ? ' ' . $dtTime : '');
                    ?>
                    <button type="button" class="when-box" id="when-box" aria-haspopup="dialog" aria-label="选择日期和时间">
                        <span class="when-ic"><?= icon('calendar') ?></span>
                        <span class="when-text" id="when-text"><?= h($dtText) ?></span>
                        <span class="when-edit">修改</span>
                    </button>
                    <input type="hidden" id="f-date" name="rdate" value="<?= h($dtDate) ?>">
                    <input type="hidden" id="f-rtime" name="rtime" value="<?= h($dtTime) ?>">
                </div>
                <div class="field<?= $isExtra ? ' field-off' : '' ?>" id="f-field-odo">
                    <label for="f-odo">里程表读数</label>
                    <div class="input-wrap">
                        <input type="number" id="f-odo" name="odo" value="<?= h($old['odo']) ?>" step="1" min="0" inputmode="numeric" placeholder="<?= $lastOdo !== null ? nfmt($lastOdo, 0) : '例如 12850' ?>"<?= $isExtra ? '' : ' required' ?>>
                        <span class="unit">公里</span>
                    </div>
                    <div class="hint" id="dist-hint">
                        <?= $lastOdo !== null ? '上次里程表读数 <b>' . nfmt($lastOdo, 0) . '</b> 公里' : '第一次记录，填写仪表盘上的总里程' ?>
                    </div>
                </div>

                <div class="field<?= ($isMaint || $isExtra) ? ' field-off' : '' ?>" id="f-field-lit">
                    <label for="f-liters" id="f-lit-label"><?= $isCharge ? '充电量' : '加油量' ?></label>
                    <div class="input-wrap">
                        <input type="number" class="with-unit" id="f-liters" name="liters" value="<?= h($old['liters']) ?>" step="0.01" min="0" inputmode="decimal" placeholder="<?= $isCharge ? '例如 42.5' : '例如 38.6' ?>"<?= ($isMaint || $isExtra) ? ' disabled' : ' required' ?>>
                        <span class="unit" id="f-lit-unit"><?= $isCharge ? 'kWh' : '升' ?></span>
                    </div>
                </div>
                <div class="field<?= ($isMaint || $isExtra) ? ' field-off' : '' ?>" id="f-field-price">
                    <label for="f-price" id="f-price-label"><?= $isCharge ? '电价' : '单价' ?></label>
                    <div class="input-wrap">
                        <input type="number" class="with-unit" id="f-price" name="price" value="<?= h($old['price']) ?>" step="0.01" min="0" inputmode="decimal" placeholder="<?= $isCharge ? '例如 1.20' : '例如 7.68' ?>"<?= ($isMaint || $isExtra) ? ' disabled' : '' ?>>
                        <span class="unit" id="f-price-unit"><?= $isCharge ? '元/kWh' : '元/升' ?></span>
                    </div>
                    <div class="hint" id="price-hint"><?= $isCharge ? '按充电桩实际电价填，例如 1.20 元/kWh' . ((float)($car['battery'] ?? 0) > 0 ? '（这车电池约 ' . slim($car['battery'], 1) . ' kWh）' : '') : '正在获取今日油价…' ?></div>
                </div>

                <div class="field" id="f-field-amount">
                    <label for="f-amount" id="f-amount-label"><?= $isMaint ? '保养金额 <i>必填</i>' : ($isCharge ? '充电金额' : ($isExtra ? $kindWord . '金额 <i>必填</i>' : '加油金额')) ?></label>
                    <div class="input-wrap">
                        <input type="number" class="with-unit" id="f-amount" name="amount" value="<?= h($old['amount']) ?>" step="0.01" min="0" inputmode="decimal" placeholder="<?= $isMaint ? '例如 机油机滤 380' : ($isCharge ? '也可以直接填总花费' : ($isExtra ? '例如 15 停车费 / 30 高速费 / 200 罚款' : '也可以直接填 200 / 300')) ?>">
                        <span class="unit">元</span>
                    </div>
                </div>
                <div class="field<?= ($isMaint || $isExtra) ? ' field-off' : '' ?>" id="f-field-paid">
                    <label for="f-paid">实付金额</label>
                    <div class="input-wrap">
                        <input type="number" class="with-unit" id="f-paid" name="paid" value="<?= isset($old['discount']) && (float)$old['discount'] > 0 ? h(round((float)$old['amount'] - (float)$old['discount'], 2)) : '' ?>" step="0.01" min="0" inputmode="decimal" placeholder="<?= $isMaint ? '' : '不填则按金额' ?>"<?= ($isMaint || $isExtra) ? ' disabled' : '' ?>>
                        <span class="unit">元</span>
                    </div>
                    <div class="hint">有优惠或抹零填实付，差额记作优惠。</div>
                </div>

                <div class="field full<?= ($isMaint || $isCharge || $isExtra) ? ' field-off' : '' ?>" id="f-field-full">
                    <div class="ask-row">
                        <span class="ask-q" title="本次加油后是否跳到跳枪。只有满箱才能闭合一个油耗区间">是否加满跳枪？</span>
                        <div class="opts" role="group" aria-label="是否加满跳枪">
                            <button type="button" class="opt<?= (int)$old['is_full'] === 1 ? ' is-on' : '' ?>" data-toggle="is_full" data-val="1"<?= ($isMaint || $isCharge || $isExtra) ? ' disabled' : '' ?>>已跳枪</button>
                            <button type="button" class="opt<?= (int)$old['is_full'] === 0 ? ' is-on' : '' ?>" data-toggle="is_full" data-val="0"<?= ($isMaint || $isCharge || $isExtra) ? ' disabled' : '' ?>>未跳枪</button>
                            <input type="hidden" name="is_full" value="<?= (int)$old['is_full'] === 1 ? 1 : 0 ?>"<?= ($isMaint || $isCharge || $isExtra) ? ' disabled' : '' ?>>
                        </div>
                    </div>
                    <div class="ask-hint">只有满箱（跳枪）才闭合区间油耗；为凑整少量补油选「未跳枪」，会并入下次加满一起算。</div>

                    <div class="ask-row" id="f-field-light"<?= ($isMaint || $isCharge || $isExtra) ? ' hidden' : '' ?>>
                        <span class="ask-q" title="加油前仪表盘上的油量警告灯是否已经亮起。只做标记，不参与油耗计算">油量警告灯亮了吗？</span>
                        <div class="opts" role="group" aria-label="油量警告灯是否亮起">
                            <button type="button" class="opt<?= (int)$old['low_light'] === 1 ? ' is-on' : '' ?>" data-toggle="low_light" data-val="1"<?= ($isMaint || $isCharge || $isExtra) ? ' disabled' : '' ?>>油灯亮</button>
                            <button type="button" class="opt<?= (int)$old['low_light'] === 0 ? ' is-on' : '' ?>" data-toggle="low_light" data-val="0"<?= ($isMaint || $isCharge || $isExtra) ? ' disabled' : '' ?>>没有亮</button>
                            <input type="hidden" name="low_light" value="<?= (int)$old['low_light'] === 1 ? 1 : 0 ?>"<?= ($isMaint || $isCharge || $isExtra) ? ' disabled' : '' ?>>
                        </div>
                    </div>
                </div>

                <div class="field<?= $isMaint ? ' field-off' : '' ?>" id="f-field-station">
                    <label for="f-station" id="f-station-label"><?= $isCharge ? '充电站' : ($isExtra ? '地点 / 场所' : '加油站') ?></label>
                    <div class="station-row">
                        <input type="text" id="f-station" name="station" value="<?= h($old['station']) ?>" maxlength="60" placeholder="<?= $isCharge ? '例如 特来电 · 城西广场' : ($isExtra ? '例如 万象城车库 / 高速收费站 / 人民路违停' : '例如 中石化 · 环城西路站') ?>">

                    </div>
                    <div class="chips" id="station-chips" <?= ($stations && !$isCharge && !$isMaint && !$isExtra) ? '' : 'hidden' ?>>
                        <?php foreach ($stations as $st): ?>
                            <button type="button" class="chip" data-station="<?= h($st) ?>"><?= h($st) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="chips" id="charge-chips" <?= ($chargeStations && $isCharge) ? '' : 'hidden' ?>>
                        <?php foreach ($chargeStations as $st): ?>
                            <button type="button" class="chip" data-station="<?= h($st) ?>"><?= h($st) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="place-row" id="f-place-row" <?= ($isCharge || $isMaint || $isExtra) ? 'hidden' : '' ?>>
                        <input type="text" id="f-place" maxlength="40" placeholder="或输入地名找站，如 温岭市城东街道">
                        <button type="button" class="btn btn-ghost btn-sm" id="btn-place">查站</button>
                    </div>
                    <div class="hint" id="geo-hint" hidden></div>
                </div>
                <div class="field">
                    <label for="f-fuel" id="f-fuel-label"><?= ($isMaint || $isCharge || $isExtra) ? '记录类型' : '油品' ?></label>
                    <select id="f-fuel" name="fuel_type">
                        <?php
                        $types = ['92#汽油', '95#汽油', '98#汽油', '0#柴油', '充电', '保养', '其他费用'];
                        if ($old['fuel_type'] !== '' && !in_array($old['fuel_type'], $types, true)) {
                            array_unshift($types, $old['fuel_type']);
                        }
                        $typeLabels = [
                            '保养' => '保养登记（不计入油耗）',
                            '充电' => '充电登记（不计入油耗）',
                            '其他费用' => '其他费用登记（不计入油耗）',
                            '停车&违章' => '其他费用登记（不计入油耗）', // 兼容老记录的旧称
                        ];
                        foreach ($types as $t):
                            $label = $typeLabels[$t] ?? $t;
                            ?>
                            <option value="<?= h($t) ?>" <?= $old['fuel_type'] === $t ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field full">
                    <label for="f-note">备注</label>
                    <textarea id="f-note" name="note" maxlength="200" placeholder="<?= $isMaint ? '保养项目、机油型号、下次保养里程…' : ($isCharge ? '充电桩功率、电量、优惠券…' : ($isExtra ? '停车位置、高速通行、违章原因、罚单编号…' : '路况、加油站活动、油价变化…')) ?>"><?= h($old['note']) ?></textarea>
                </div>
            </div>

            <div class="calcbar">
                <span id="calc-label"><?= $isMaint ? '本次保养花费' : ($isCharge ? '本次充电花费' : ($isExtra ? '本次花费' : '本次实付')) ?></span>
                <div id="calc-preview"><?php
                    if ((float)$old['amount'] > 0 && !$isCharge) {
                        echo '¥<b>' . money($old['amount']) . '</b><em>元</em>';
                    } elseif ($isCharge && (float)$old['amount'] > 0) {
                        echo '¥<b>' . money($old['amount']) . '</b><em>元</em>';
                    } else {
                        echo '<span>' . ($isMaint ? '填写保养金额' : ($isCharge ? '填写度数和电价后自动算出金额' : ($isExtra ? '填写金额' : '填写升数或金额，另一边自动算'))) . '</span>';
                    }
                ?></div>
            </div>

            <div class="form-actions">
                <?php if ($editId): ?>
                    <button class="btn btn-danger" type="submit" name="action" value="delete"
                            formnovalidate
                            data-confirm="<?= $isMaint ? '删除这条保养记录？' : ($isCharge ? '删除这条充电记录？' : ($isExtra ? '删除这条' . $kindWord . '记录？' : '删除这条加油记录？油耗统计会重新计算。')) ?>">删除</button>
                <?php endif; ?>
                <a class="btn btn-ghost" href="records.php?car=<?= $carId ?>">取消</a>
                <button class="btn btn-primary" type="submit" name="action" value="save"><?= $editId ? '保存修改' : '保存记录' ?></button>
            </div>
        </form>
    </div>
</div>
<?php page_end(); ?>

