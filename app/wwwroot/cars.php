<?php
define('APP_BOOT', 1);
require __DIR__ . '/_lib/db.php';
require __DIR__ . '/_lib/functions.php';
require __DIR__ . '/_lib/auth.php';
require __DIR__ . '/_lib/partials.php';
require __DIR__ . '/_lib/layout.php';
require_auth();

$cars = cars_all();
$carId = (int)($_GET['car'] ?? $_POST['car'] ?? 0);
$car = $carId ? car_get($carId) : null;
if (!$car) {
    $carId = $cars ? current_car_id() : 0;
    $car = $carId ? car_get($carId) : null;
}

$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$editCar = $editId ? car_get($editId) : null;
$fv = [
    'name'      => $editCar['name'] ?? '',
    'model'     => $editCar['model'] ?? '',
    'fuel_type' => $editCar['fuel_type'] ?? '92#汽油',
    'tank'      => $editCar['tank'] ?? '',
    'battery'   => $editCar['battery'] ?? '',
    'note'      => $editCar['note'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $delId = (int)($_POST['id'] ?? 0);
        if (count($cars) <= 1) {
            flash_set('err', '至少保留一辆车。可以先把这辆车改名为别的车。');
        } elseif (car_get($delId)) {
            car_delete($delId);
            flash_set('ok', '车辆及其加油记录已删除');
        }
        redirect('cars.php');
    }

    if ($action === 'current') {
        $setId = (int)($_POST['id'] ?? 0);
        if (car_get($setId)) {
            set_current_car($setId);
            flash_set('ok', '已切换默认车辆');
        }
        redirect('cars.php?car=' . $setId);
    }

    if ($action === 'geo') {
        $apiId = trim((string)($_POST['apihz_id'] ?? ''));
        $apiKey = trim((string)($_POST['apihz_key'] ?? ''));
        if ($apiId !== '') setting_set('apihz_id', $apiId);
        if ($apiKey !== '') setting_set('apihz_key', $apiKey);
        $key = trim((string)($_POST['amap_key'] ?? ''));
        if ($key !== '' && (strlen($key) < 20 || strlen($key) > 64)) {
            $errors[] = '高德 Key 长度不太对（一般是 32 位字符），请复制完整 Key';
        } else {
            setting_set('amap_key', $key);
            flash_set('ok', $key === '' ? '已清除高德 Key' : '高德 Key 已保存，记一笔加油时可以按地名查站了');
            redirect('cars.php?car=' . $carId);
        }
    }

    if ($action === 'password') {
        $oldPwd = (string)($_POST['old_password'] ?? '');
        $newPwd = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if ($newPwd !== $confirm) {
            $errors[] = '两次输入的新密码不一致';
        } else {
            $err = auth_change_password($oldPwd, $newPwd);
            if ($err !== null) $errors[] = $err;
        }
        if (!$errors) {
            auth_logout();
            redirect('login.php?pw=1');
        }
    }

    if ($action === 'save') {
        $saveId = (int)($_POST['id'] ?? 0);
        foreach ($fv as $k => $v) {
            if (isset($_POST[$k]) && is_string($_POST[$k])) $fv[$k] = trim($_POST[$k]);
        }
        if ($fv['name'] === '') {
            $errors[] = '车辆名称必填，例如“我的卡罗拉”';
        }
        if (text_len($fv['name']) > 20) {
            $errors[] = '车辆名称最多 20 个字';
        }
        $tank = (float)str_replace(',', '', $fv['tank']);
        if ($fv['tank'] !== '' && ($tank < 0 || $tank > 200)) {
            $errors[] = '油箱容量请填 0–200 之间的数字';
        }
        $battery = (float)str_replace(',', '', $fv['battery']);
        if ($fv['battery'] !== '' && ($battery < 0 || $battery > 300)) {
            $errors[] = '电池容量请填 0–300 之间的数字（单位 kWh）';
        }
        if (!$errors) {
            $newId = car_save($saveId ?: null, [
                'name' => $fv['name'],
                'model' => $fv['model'],
                'fuel_type' => $fv['fuel_type'],
                'tank' => $fv['tank'] === '' ? 0 : $tank,
                'battery' => $fv['battery'] === '' ? 0 : $battery,
                'note' => $fv['note'],
            ]);
            flash_set('ok', $saveId ? '车辆信息已更新' : '车辆已添加，已设为默认车辆');
            redirect('cars.php?car=' . $newId);
        }
    }
}

$cards = [];
foreach ($cars as $c) {
    $recs = records_all((int)$c['id']);
    $st = fuel_stats($recs);
    $cards[] = ['car' => $c, 'st' => $st, 'ov' => odo_overview($recs)];
}

page_start('车辆管理', 'cars', $car, $cars);
?>
<div class="section-head" style="margin-bottom:12px">
    <h2 style="font-size:18px">车辆管理<small>每辆车独立记账、独立算油耗</small></h2>
    <?php if ($editCar): ?>
        <a class="btn btn-ghost btn-sm" href="cars.php?car=<?= (int)$car['id'] ?>">取消编辑</a>
    <?php endif; ?>
</div>

<div class="cars-grid">
    <?php foreach ($cards as $item): $c = $item['car']; $st = $item['st']; $ov = $item['ov']; $isCur = (int)$c['id'] === $carId; ?>
        <div class="card carcard <?= $isCur ? 'is-current' : '' ?>">
            <div class="carcard-top">
                <div>
                    <div class="carcard-name"><?= icon('car') ?><?= h($c['name']) ?></div>
                    <div class="carcard-meta"><?= $c['model'] !== '' ? h($c['model']) : '未填写车型' ?> · <?= h(fuel_label($c['fuel_type'])) ?><?= (float)$c['tank'] > 0 ? ' · ' . slim($c['tank'], 1) . ' 升油箱' : '' ?><?= (float)($c['battery'] ?? 0) > 0 ? ' · ' . slim($c['battery'], 1) . ' kWh 电池' : '' ?></div>
                </div>
                <?php if ($isCur): ?><span class="tag-current">当前车辆</span><?php endif; ?>
            </div>
            <div class="carcard-stats">
                <div><span>平均油耗</span><b><?= $st['avg_cons'] > 0 ? nfmt($st['avg_cons'], 2) : '—' ?></b></div>
                <div><span><?= $ov['span'] > 0 ? '累计里程' : ($ov['last'] > 0 ? '最新里程' : '累计里程') ?></span><b><?= nfmt($ov['span'] > 0 ? $ov['span'] : $ov['last'], 0) ?></b></div>
                <div><span>记录</span><b><?= (int)$st['count'] ?></b></div>
            </div>
            <?php if ($c['note'] !== ''): ?>
                <div class="hint"><?= h($c['note']) ?></div>
            <?php endif; ?>
            <div class="carcard-acts">
                <a class="btn btn-ghost btn-sm" href="cars.php?edit=<?= (int)$c['id'] ?>&car=<?= $carId ?>">编辑</a>
                <?php if (!$isCur): ?>
                    <form method="post" action="cars.php" style="display:contents">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="current">
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <button class="btn btn-ghost btn-sm" type="submit">设为当前</button>
                    </form>
                <?php endif; ?>
                <a class="btn btn-ghost btn-sm" href="records.php?car=<?= (int)$c['id'] ?>">记录</a>
                <form method="post" action="cars.php" style="display:contents">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button class="btn btn-danger btn-sm" type="submit"
                            data-confirm="删除「<?= h($c['name']) ?>」及其 <?= (int)$st['count'] ?> 条加油记录？此操作不可恢复。">删除</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card form-card" style="margin-top:18px;max-width:none">
    <div class="form-head">
        <h1 style="font-size:18px"><?= $editCar ? '编辑车辆' : '添加车辆' ?></h1>
        <p><?= $editCar ? '修改后会立刻生效，历史记录不变。' : '多车分开记账，切换车辆即可查看各自油耗。' ?></p>
    </div>

    <?php if ($errors): ?>
        <div class="alert">
            <b>请检查：</b>
            <ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <form method="post" action="cars.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= $editCar ? (int)$editCar['id'] : 0 ?>">
        <input type="hidden" name="car" value="<?= $carId ?>">

        <div class="field-grid">
            <div class="field">
                <label for="c-name">车辆名称 <i>必填</i></label>
                <input type="text" id="c-name" name="name" value="<?= h($fv['name']) ?>" maxlength="40" placeholder="例如 我的卡罗拉" required>
            </div>
            <div class="field">
                <label for="c-model">品牌 / 车型</label>
                <input type="text" id="c-model" name="model" value="<?= h($fv['model']) ?>" maxlength="60" placeholder="例如 丰田 卡罗拉 1.2T">
            </div>
            <div class="field">
                <label for="c-fuel">常用油品</label>
                <select id="c-fuel" name="fuel_type">
                    <?php
                    $fuelOpts = [
                        '92#汽油' => '92#汽油',
                        '95#汽油' => '95#汽油',
                        '98#汽油' => '98#汽油',
                        '0#柴油' => '0#柴油',
                        '油电混合' => '油电混合（加油 + 充电）',
                        '充电' => '充电（纯电，不烧油）',
                    ];
                    if ($fv['fuel_type'] !== '' && !isset($fuelOpts[$fv['fuel_type']])) {
                        $fuelOpts = [$fv['fuel_type'] => $fv['fuel_type']] + $fuelOpts;
                    }
                    foreach ($fuelOpts as $val => $label): ?>
                        <option value="<?= h($val) ?>" <?= $fv['fuel_type'] === (string)$val ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="c-tank">油箱容量</label>
                <div class="input-wrap">
                    <input type="number" class="with-unit" id="c-tank" name="tank" value="<?= h($fv['tank']) ?>" step="0.1" min="0" max="200" inputmode="decimal" placeholder="例如 50">
                    <span class="unit">升</span>
                </div>
            </div>
            <div class="field" id="c-battery-field">
                <label for="c-battery">电池容量</label>
                <div class="input-wrap">
                    <input type="number" class="with-unit" id="c-battery" name="battery" value="<?= h($fv['battery']) ?>" step="0.1" min="0" max="300" inputmode="decimal" placeholder="纯电 / 混动填，例如 40">
                    <span class="unit">kWh</span>
                </div>
            </div>
            <div class="field full">
                <label for="c-note">备注</label>
                <textarea id="c-note" name="note" maxlength="200" placeholder="车牌、常去油站、保养提醒…"><?= h($fv['note']) ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <?php if ($editCar): ?>
                <a class="btn btn-ghost" href="cars.php?car=<?= $carId ?>">取消</a>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><?= $editCar ? '保存修改' : '添加车辆' ?></button>
        </div>
    </form>
</div>
<script>
(function () {
    var sel = document.getElementById('c-fuel');
    var tank = document.getElementById('c-tank');
    var bat = document.getElementById('c-battery');
    if (!sel || !tank || !bat) return;
    var tankField = tank.closest('.field');
    var batField = bat.closest('.field');
    var sync = function () {
        var isCharge = sel.value === '充电';
        var hasBattery = isCharge || sel.value === '油电混合';
        if (tankField) tankField.classList.toggle('field-off', isCharge);
        tank.disabled = isCharge;
        if (isCharge) tank.value = '';
        if (batField) batField.classList.toggle('field-off', !hasBattery);
        bat.disabled = !hasBattery;
        if (!hasBattery) bat.value = '';
    };
    sel.addEventListener('change', sync);
    sync();
})();
</script>

<div class="card form-card" style="margin-top:18px;max-width:none">
    <div class="form-head">
        <h1 style="font-size:18px">地图与油价</h1>
        <p>高德 Key 用来在「记一笔」里按地名查附近加油站；油价接口用来填单价，两处都只存本机。</p>
    </div>
    <?php $amapKey = setting_get('amap_key', 'bc419f7cbd2e3d8eb9dec19eac965d3e'); $apiId = setting_get('apihz_id', '88888888'); $apiKey = setting_get('apihz_key', '88888888'); ?>
    <form method="post" action="cars.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="geo">
        <input type="hidden" name="car" value="<?= $carId ?>">
        <div class="field">
            <label for="g-key">高德 Web 服务 Key <i><?= $amapKey !== '' ? '已配置' : '未配置' ?></i></label>
            <input type="text" id="g-key" name="amap_key" maxlength="64"
                   value="" placeholder="<?= $amapKey !== '' ? '已保存（尾号 ' . h(substr($amapKey, -4)) . '），留空不改' : '已内置你的高德 Key，换 Key 时填这里' ?>">
            <div class="hint">
                申请地址 lbs.amap.com → 控制台 → 应用管理 → 添加 Key，服务平台选「Web 服务」。
                免费额度足够一个人用；Key 只存在你 NAS 的 MySQL 数据库里。
            </div>
            <div class="hint">
                查站走的是 NAS 端的高德接口，浏览器不需要读定位，所以用 http 打开也能用；
                车站名仍可手填，或点上面的「常用加油站」。
            </div>
        </div>
        <div class="field-grid" style="margin-top:14px">
            <div class="field">
                <label for="g-id">油价接口 开发者 ID <i>接口盒子</i></label>
                <input type="text" id="g-id" name="apihz_id" maxlength="20" value=""
                       placeholder="<?= $apiId !== '' ? h($apiId) : '10024031（已内置）' ?>">
            </div>
            <div class="field">
                <label for="g-apikey">油价接口 KEY</label>
                <input type="text" id="g-apikey" name="apihz_key" maxlength="40" value=""
                       placeholder="<?= $apiKey !== '' ? '已保存（尾号 ' . h(substr($apiKey, -4)) . '），留空不改' : '接口盒子后台的通讯秘钥' ?>">
                <div class="hint">已内置你自己的接口盒子账号，返回浙江发改委价（含涨跌与调价日期）。换账号时把新的 ID/KEY 填进来即可。</div>
            </div>
        </div>

        <div class="form-actions">
            <?php if ($amapKey !== ''): ?>
                <button class="btn btn-ghost" type="submit" name="amap_key" value=""
                        data-confirm="清除已保存的高德 Key？">清除 Key</button>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit">保存 Key</button>
        </div>
    </form>
</div>

<div class="card form-card" style="margin-top:18px;max-width:none">
    <div class="form-head">
        <h1 style="font-size:18px">登录密码</h1>
        <p>修改后需要用新密码重新登录；登录页是 6 位数字键盘，密码必须是 6 位纯数字。</p>
    </div>
    <form method="post" action="cars.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="password">
        <input type="hidden" name="car" value="<?= $carId ?>">
        <div class="field-grid">
            <div class="field">
                <label for="pw-old">当前密码</label>
                <input type="password" id="pw-old" name="old_password" required autocomplete="current-password">
            </div>
            <div class="field">
                <label for="pw-new">新密码 <i>6 位纯数字</i></label>
                <input type="password" id="pw-new" name="new_password" required minlength="6" maxlength="6"
                       inputmode="numeric" pattern="\d{6}" title="请输入 6 位纯数字" placeholder="6 位数字" autocomplete="new-password">
            </div>
            <div class="field">
                <label for="pw-confirm">确认新密码</label>
                <input type="password" id="pw-confirm" name="confirm_password" required minlength="6" maxlength="6"
                       inputmode="numeric" pattern="\d{6}" title="请输入 6 位纯数字" placeholder="再输入一次" autocomplete="new-password">
            </div>
        </div>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">修改密码</button>
        </div>
    </form>
</div>
<?php page_end(); ?>
