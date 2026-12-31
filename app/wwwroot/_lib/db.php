<?php
/**
 * 小熊油耗 · 数据层（MySQL / MariaDB 版）
 * 纯 PDO：站点根目录 _lib/db-config.php 必须存在并填好连接信息（库名 xiaoxiong）。
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

date_default_timezone_set('Asia/Shanghai');

define('APP_ROOT', realpath(__DIR__ . '/..'));
define('APP_VERSION', '1.1.57');

/* ---------- 不使用 session ----------
 * 单人自用，表单令牌由安装密钥推导（存在 settings 表里），提示信息用一次性 Cookie。
 * 这样 PHP 不会在数据目录或 /tmp 里生成任何 sessions 文件夹与 sess_* 文件。
 */

/* ---------- 数据库配置（必填） ----------
 * 把 _lib/db-config.example.php 复制为 _lib/db-config.php 并填好：host / port / name / user / pass。
 * 也可以用环境变量 XX_DB_HOST / XX_DB_PORT / XX_DB_NAME / XX_DB_USER / XX_DB_PASS 提供连接信息。
 */
function db_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = [
        'driver' => 'mysql',
        'host'   => '',
        'port'   => 3306,
        'name'   => '',
        'user'   => '',
        'pass'   => '',
    ];
    $file = __DIR__ . '/db-config.php';
    if (is_file($file)) {
        $j = include $file;
        if (is_array($j)) {
            $cfg = array_merge($cfg, $j);
        }
    }
    foreach (['host' => 'XX_DB_HOST', 'port' => 'XX_DB_PORT', 'name' => 'XX_DB_NAME',
              'user' => 'XX_DB_USER', 'pass' => 'XX_DB_PASS'] as $k => $env) {
        $v = getenv($env);
        if ($v !== false && $v !== '') {
            $cfg[$k] = $v;
        }
    }
    $cfg['driver'] = 'mysql';
    return $cfg;
}

function db_is_mysql(): bool
{
    return true;
}

/* ---------- 连接 ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    return $pdo = db_connect_mysql();
}

/** 数据库层致命错误：页面可能已经输出了一部分，所以只在还没发头时才设 500，并输出一个能看见的中文提示块 */
function db_fatal(string $msg): void
{
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<div style="margin:24px auto;max-width:720px;padding:16px 20px;border:1px solid #e53935;border-radius:8px;background:#fff3f3;color:#b71c1c;font:15px/1.6 -apple-system,Segoe UI,PingFang SC,Microsoft YaHei,sans-serif">'
        . '<b>数据库连接失败</b><br>' . nl2br(h($msg)) . '</div>';
    exit;
}

function db_connect_mysql(): PDO
{
    $c = db_config();
    if (trim((string)$c['host']) === '' || trim((string)$c['name']) === '' || trim((string)$c['user']) === '') {
        db_fatal('缺少数据库配置：请在 _lib/ 目录下把 db-config.example.php 复制为 db-config.php，并填写 host、port、name、user、pass 后刷新。');
    }
    if (!extension_loaded('pdo_mysql')) {
        db_fatal('当前 PHP 没有加载 pdo_mysql 扩展，无法连接 MariaDB/MySQL。请在主机的 PHP 设置里启用 pdo_mysql（nd）。');
    }
    $port = (int)($c['port'] ?? 3306);
    if ($port <= 0) {
        $port = 3306;
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $port, $c['name']);
    try {
        $pdo = new PDO($dsn, (string)$c['user'], (string)($c['pass'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 8,
        ]);
    } catch (PDOException $e) {
        db_fatal('数据库连接失败，请检查 _lib/db-config.php 里的主机、库名、账号和密码。' . PHP_EOL . '原因：' . $e->getMessage());
    }
    // 本项目的分组统计按聚合值排序，放宽 ONLY_FULL_GROUP_BY（MariaDB/MySQL 5.7+ 默认开启）
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION'");
    db_schema_mysql($pdo);
    return $pdo;
}

/* ---------- 建表 ---------- */
/** MariaDB / MySQL 建表（库名默认 xiaoxiong）。
 *  数值列用 DOUBLE；日期列用 DATE / DATETIME。已存在的表不会被改动。 */
function db_schema_mysql(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS cars (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        model VARCHAR(120) NOT NULL DEFAULT '',
        fuel_type VARCHAR(30) NOT NULL DEFAULT '92#汽油',
        tank DOUBLE NOT NULL DEFAULT 0,
        battery DOUBLE NOT NULL DEFAULT 0,
        note TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS records (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        car_id INT UNSIGNED NOT NULL,
        kind VARCHAR(16) NOT NULL DEFAULT 'fuel',
        rdate DATE NOT NULL,
        rtime VARCHAR(5) NOT NULL DEFAULT '',
        odo DOUBLE NOT NULL DEFAULT 0,
        liters DOUBLE NOT NULL DEFAULT 0,
        price DOUBLE NOT NULL DEFAULT 0,
        amount DOUBLE NOT NULL DEFAULT 0,
        discount DOUBLE NOT NULL DEFAULT 0,
        is_full TINYINT(1) NOT NULL DEFAULT 1,
        low_light TINYINT(1) NOT NULL DEFAULT 0,
        station VARCHAR(120) NOT NULL DEFAULT '',
        fuel_type VARCHAR(30) NOT NULL DEFAULT '',
        note TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_records_car_odo (car_id, odo),
        KEY idx_records_car_date (car_id, rdate),
        CONSTRAINT fk_records_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        skey VARCHAR(40) NOT NULL,
        sval TEXT NOT NULL,
        PRIMARY KEY (skey)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS incomes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        car_id INT UNSIGNED NOT NULL,
        rdate DATE NOT NULL,
        rtime VARCHAR(5) NOT NULL DEFAULT '',
        platform VARCHAR(40) NOT NULL DEFAULT '',
        amount DOUBLE NOT NULL DEFAULT 0,
        note TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_incomes_car_date (car_id, rdate),
        CONSTRAINT fk_incomes_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // 全新空库（既没导入过数据、也没播种过）才给一辆默认车
    if ((int)$pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn() === 0 && db_setting_raw($pdo, 'seeded') === null) {
        db_seed($pdo);
        db_setting_raw_set($pdo, 'seeded', '1');
    }
}

/** 用“给定的连接”读写设置项：建表 / 播种 / 迁移阶段连接还没交给 db()，不能走 setting_get()/setting_set() */
function db_setting_raw(PDO $pdo, string $key): ?string
{
    $st = $pdo->prepare("SELECT sval FROM settings WHERE skey = ?");
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return ($v === false || $v === null) ? null : (string)$v;
}

function db_setting_raw_set(PDO $pdo, string $key, string $val): void
{
    $pdo->prepare("INSERT INTO settings (skey, sval) VALUES (?, ?) ON DUPLICATE KEY UPDATE sval = VALUES(sval)")
        ->execute([$key, $val]);
}

/** 首次使用：给一辆默认车，并把 current_car 指过去 */
function db_seed(PDO $pdo): void
{
    $pdo->prepare("INSERT INTO cars (name, model, fuel_type, tank, note, created_at) VALUES (?,?,?,?,?,?)")
        ->execute(['我的车', '', '92#汽油', 50, '', date('Y-m-d H:i:s')]);
    $carId = (int)$pdo->lastInsertId();
    db_setting_raw_set($pdo, 'current_car', (string)$carId);
}

/* ---------- 基础工具 ---------- */
function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function nfmt($v, int $digits = 2): string
{
    return number_format((float)$v, $digits, '.', ',');
}

/** 去掉无意义的尾随 0：1.50 -> 1.5，12.00 -> 12 */
function slim($v, int $digits = 2): string
{
    $s = number_format((float)$v, $digits, '.', ',');
    if (strpos($s, '.') !== false) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return $s;
}

function money($v): string
{
    return number_format((float)$v, 2, '.', ',');
}

function text_len(string $s): int
{
    return (int)preg_match_all('/./us', $s, $m);
}

function csrf_secret(): string
{
    static $secret = null;
    if ($secret !== null) return $secret;
    $st = db()->prepare("SELECT sval FROM settings WHERE skey = 'app_secret'");
    $st->execute();
    $v = (string)$st->fetchColumn();
    if ($v === '') {
        $v = bin2hex(random_bytes(16));
        setting_set('app_secret', $v);
    }
    return $secret = $v;
}

function csrf_token(): string
{
    return hash_hmac('sha256', 'form', csrf_secret());
}

function csrf_check(): void
{
    $given = $_POST['csrf'] ?? '';
    if (!is_string($given) || $given === '' || !hash_equals(csrf_token(), $given)) {
        http_response_code(400);
        exit('页面令牌已过期，请返回上一页刷新后重试。');
    }
}

function app_cookie_path(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $dir === '' ? '/' : $dir . '/';
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash_set(string $type, string $msg): void
{
    setcookie('xxyh_flash', rawurlencode(json_encode(['t' => $type, 'm' => $msg], JSON_UNESCAPED_UNICODE)), [
        'expires'  => time() + 180,
        'path'     => app_cookie_path(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function flash_get(): ?array
{
    if (empty($_COOKIE['xxyh_flash'])) return null;
    $raw = rawurldecode((string)$_COOKIE['xxyh_flash']);
    setcookie('xxyh_flash', '', ['expires' => time() - 3600, 'path' => app_cookie_path()]);
    $d = json_decode($raw, true);
    if (!is_array($d) || empty($d['m'])) return null;
    return ['type' => (string)($d['t'] ?? 'ok'), 'msg' => (string)$d['m']];
}

function q(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
