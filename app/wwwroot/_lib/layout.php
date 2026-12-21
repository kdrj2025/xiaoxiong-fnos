<?php
/**
 * 小熊油耗 · 页面框架与图标
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

function icon(string $name, string $cls = ''): string
{
    $paths = [
        'home'   => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/>',
        'list'   => '<path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1.3"/><circle cx="4" cy="12" r="1.3"/><circle cx="4" cy="18" r="1.3"/>',
        'chart'  => '<path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 19v-6M12.5 19v-9M17 19v-4"/>',
        'car'    => '<path d="M4 16v-3.2l1.6-4.3A2 2 0 0 1 7.5 7h9a2 2 0 0 1 1.9 1.5L20 12.8V16"/><path d="M4 16h16v2.2a.8.8 0 0 1-.8.8h-1.4a.8.8 0 0 1-.8-.8V17H7v1.2a.8.8 0 0 1-.8.8H5.2a.8.8 0 0 1-.8-.8z"/><circle cx="7.5" cy="13.6" r=".9"/><circle cx="16.5" cy="13.6" r=".9"/>',
        'plus'   => '<path d="M12 5v14M5 12h14"/>',
        'edit'   => '<path d="M4 20h4l10-10a2.8 2.8 0 0 0-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'trash'  => '<path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M6 7l1 13h10l1-13"/>',
        'fuel'   => '<path d="M6 21V4.5A1.5 1.5 0 0 1 7.5 3H13a1.5 1.5 0 0 1 1.5 1.5V21"/><path d="M4 21h15"/><path d="M8.5 8h4.5"/><path d="M14.5 8.5l3.2 1.6a1.5 1.5 0 0 1 .8 1.3V16a1.8 1.8 0 0 0 3.6 0"/>',
        'road'   => '<path d="M7 21 9 3M17 21 15 3"/><path d="M12 5v3M12 11v3M12 17v3"/>',
        'wallet' => '<rect x="3.5" y="6" width="17" height="13" rx="2.5"/><path d="M3.5 10h17"/><circle cx="16.5" cy="14.5" r="1.2"/>',
        'cash'   => '<rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.6h.01M18 14.4h.01"/>',
        'drop'   => '<path d="M12 3s5.5 6.2 5.5 10a5.5 5.5 0 0 1-11 0C6.5 9.2 12 3 12 3z"/>',
        'gauge'  => '<path d="M4 17a8 8 0 1 1 16 0"/><path d="M12 17l3.6-5.2"/><circle cx="12" cy="17" r="1.4"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 9.5h17M8 3v3M16 3v3"/>',
        'pin'    => '<path d="M12 21s6-6.2 6-10.2A6 6 0 0 0 6 10.8C6 14.8 12 21 12 21z"/><circle cx="12" cy="10.5" r="2"/>',
        'chev'   => '<path d="M9 5l7 7-7 7"/>',
        'download' => '<path d="M12 4v11"/><path d="M7.5 11.5 12 16l4.5-4.5"/><path d="M4 20h16"/>',
        'check'  => '<path d="M4.5 12.5 9.5 17.5 20 6.5"/>',
        'sun'    => '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.4v2.2M12 19.4v2.2M2.4 12h2.2M19.4 12h2.2M5.1 5.1l1.6 1.6M17.3 17.3l1.6 1.6M18.9 5.1l-1.6 1.6M6.7 17.3l-1.6 1.6"/>',
        'moon'   => '<path d="M20 14.3A8.3 8.3 0 0 1 9.7 4a8.6 8.6 0 1 0 10.3 10.3z"/>',
        'auto'   => '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor" stroke="none"/>',
        'gear'   => '<path d="M4 7.5h8.6M18.4 7.5H20M4 16.5h3.2M12.8 16.5H20"/><circle cx="15.8" cy="7.5" r="2.2"/><circle cx="9.6" cy="16.5" r="2.2"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M11 12h9"/><path d="M17 9l3 3-3 3"/>',
    ];
    $d = $paths[$name] ?? '';
    return '<svg class="ic ' . h($cls) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

function app_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $base = '/';
    $docroot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $docroot = $docroot !== '' ? realpath($docroot) : false;
    $appRoot = realpath(__DIR__ . '/..');
    if ($docroot && $appRoot && strpos($appRoot, $docroot) === 0) {
        $rel = str_replace('\\', '/', substr($appRoot, strlen($docroot)));
        $rel = '/' . trim($rel, '/');
        $base = $rel === '/' ? '/' : $rel . '/';
    }
    return $base;
}

function page_start(string $title, string $active, ?array $car, array $cars): void
{
    // 目录形式访问时补上结尾斜杠，避免相对路径被解析到站点根
    $basePath = app_base_path();
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($basePath !== '/' && $reqPath === rtrim($basePath, '/')) {
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . $basePath . ($qs !== '' ? '?' . $qs : ''), true, 301);
        exit;
    }

    // flash 要在输出任何 HTML 之前读掉（清 cookie 需要发 header）
    $flash = flash_get();

    $carId = $car ? (int)$car['id'] : 0;
    $GLOBALS['__active'] = $active;
    $self = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $nav = [
        ['key' => 'home', 'label' => '首页', 'href' => 'index.php', 'icon' => 'home'],
        ['key' => 'records', 'label' => '记录', 'href' => 'records.php', 'icon' => 'list'],
        ['key' => 'income', 'label' => '收入', 'href' => 'income.php', 'icon' => 'cash'],
        ['key' => 'stats', 'label' => '统计', 'href' => 'stats.php', 'icon' => 'chart'],
    ];
    $withCar = function (string $href) use ($carId): string {
        return $href . ($carId ? '?car=' . $carId : '');
    };
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f9f6e">
<base href="<?= h(app_base_path()) ?>">
<title><?= h($title) ?> · 小熊油耗</title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<script>
/* 主题：默认跟随系统；手动选过白天/夜间时在样式加载前就定好，避免闪白 */
(function () {
    try {
        var t = localStorage.getItem('xiongyou-theme');
        if (t === 'light' || t === 'dark') {
            document.documentElement.setAttribute('data-theme', t);
        }
    } catch (e) {}
})();
</script>
<link rel="stylesheet" href="assets/app.css?v=<?= asset_ver('assets/app.css') ?>">
</head>
<body>
<div class="app">
    <header class="topbar">
        <a class="brand" href="<?= h($withCar('index.php')) ?>" aria-label="返回首页">
            <span class="brand-mark"><?= icon('fuel') ?></span>
            <span class="brand-text">
                <b>小熊油耗</b>
                <i>本地版</i>
            </span>
        </a>
        <div class="topbar-note"></div>
        <button class="theme-btn" id="theme-toggle" type="button" data-mode="auto"
                title="主题：跟随系统（点击切换）" aria-label="切换主题，当前跟随系统">
            <span class="theme-ic" data-for="auto"><?= icon('auto') ?></span>
            <span class="theme-ic" data-for="light"><?= icon('sun') ?></span>
            <span class="theme-ic" data-for="dark"><?= icon('moon') ?></span>
            <span class="theme-label">跟随系统</span>
        </button>
        <div class="car-tools">
            <form class="car-switch" method="get" action="<?= h($self) ?>">
                <select name="car" aria-label="切换车辆" data-autosubmit>
                    <?php foreach ($cars as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $carId ? 'selected' : '' ?>>
                            <?= h($c['name']) ?><?= $c['model'] !== '' ? ' · ' . h($c['model']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a class="car-setup <?= $active === 'cars' ? 'is-active' : '' ?>" href="<?= h($withCar('cars.php')) ?>" title="车辆设置（新增、修改、删除车辆）"
               aria-label="车辆设置"><?= icon('gear') ?></a>
            <a class="car-setup" href="logout.php" title="退出登录" aria-label="退出登录"><?= icon('logout') ?></a>
        </div>
        <a class="btn btn-primary btn-sm topbar-add" href="<?= h($withCar('record.php')) ?>">
            <?= icon('plus') ?><span>记一笔</span>
        </a>
    </header>

    <nav class="topnav" aria-label="主导航">
        <?php foreach ($nav as $item): ?>
            <a class="navitem <?= $active === $item['key'] ? 'is-active' : '' ?>" href="<?= h($withCar($item['href'])) ?>">
                <?= icon($item['icon']) ?><span><?= h($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <main class="wrap">
        <?php
        if ($flash):
            ?>
            <div class="flash flash-<?= h($flash['type']) ?>" role="status">
                <?= icon($flash['type'] === 'ok' ? 'check' : 'pin') ?>
                <span><?= h($flash['msg']) ?></span>
            </div>
        <?php endif; ?>
    <?php
}

function page_end(): void
{
    $carId = (int)($_GET['car'] ?? 0);
    if (!$carId) {
        $carId = current_car_id();
    }
    $self = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $tab = function (string $href, string $label, string $ic, bool $active) use ($carId): string {
        $url = $href . '?car=' . $carId;
        return '<a class="tab ' . ($active ? 'is-active' : '') . '" href="' . h($url) . '">' . icon($ic) . '<span>' . h($label) . '</span></a>';
    };
    $active = $GLOBALS['__active'] ?? '';
    ?>
    </main>

    <nav class="tabbar" aria-label="底部导航">
        <?= $tab('index.php', '首页', 'home', $active === 'home') ?>
        <?= $tab('records.php', '记录', 'list', $active === 'records') ?>
        <a class="tab-fab" href="record.php?car=<?= $carId ?>" aria-label="记一笔"><?= icon('plus') ?></a>
        <?= $tab('income.php', '收入', 'cash', $active === 'income') ?>
        <?= $tab('stats.php', '统计', 'chart', $active === 'stats') ?>
    </nav>
    <footer class="foot">
        <span>小熊油耗 · 本地版 v<?= APP_VERSION ?></span>
        <span>数据只保存在你这台 NAS 上</span>
    </footer>
</div>
<?php if (in_array($active, ['home', 'stats'], true)): ?>
<script src="assets/echarts.min.js"></script>
<?php endif; ?>
<script src="assets/app.js?v=<?= asset_ver('assets/app.js') ?>"></script>
</body>
</html>
<?php
}
