<?php
/**
 * 小熊油耗 · 数据层
 * 纯 PDO，默认 SQLite；配置 _lib/db-config.php 后可用 MariaDB / MySQL。
 * SQLite 文件位置优先取 PHP_WEB_DATA_DIR（NAS 注入），否则取站点同级 data/。
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

date_default_timezone_set('Asia/Shanghai');

define('APP_ROOT', realpath(__DIR__ . '/..'));
define('APP_VERSION', '1.1.56');

/* ---------- 数据目录 ----------
 * SQLite 文件放在这里（默认站点同级 data/，NAS 上由 PHP_WEB_DATA_DIR 指到 appdata）。
 * 用 MariaDB/MySQL 时不在这里放任何文件。
 */
$dataDir = getenv('PHP_WEB_DATA_DIR');
if ($dataDir === false || $dataDir === '') {
    $dataDir = getenv('PHP_DATA_DIR');
}
if ($dataDir === false || $dataDir === '') {
    $dataDir = APP_ROOT . '/data';
}
$dataDir = rtrim($dataDir, '/');
define('DATA_DIR', $dataDir);
define('DB_FILE', $dataDir . '/xiaoxiong.sqlite');
define('DB_FILE_LEGACY', $dataDir . '/xiaoxiong.db');

/* ---------- 不使用 session ----------
 * 单人自用，表单令牌由安装密钥推导（存在 settings 表里），提示信息用一次性 Cookie。
 * 这样 PHP 不会在数据目录或 /tmp 里生成任何 sessions 文件夹与 sess_* 文件。
 */

/* ---------- 数据库配置 ----------
 * 默认 SQLite，零配置。
 * 要用 MariaDB / MySQL：把 _lib/db-config.example.php 复制为 _lib/db-config.php 并填好连接信息；
 * 也可以用环境变量 XX_DB_HOST / XX_DB_PORT / XX_DB_NAME / XX_DB_USER / XX_DB_PASS 覆盖（填了 XX_DB_HOST 就启用）。
 */
function db_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = ['driver' => 'sqlite'];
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
            if ($k === 'host') {
                $cfg['driver'] = 'mysql';
            }
        }
    }
    if (($cfg['driver'] ?? '') === 'mysql' && trim((string)($cfg['host'] ?? '')) === '') {
        $cfg['driver'] = 'sqlite';
    }
    return $cfg;
}

function db_is_mysql(): bool
{
    return (db_config()['driver'] ?? '') === 'mysql';
}

/* ---------- 连接 ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (db_is_mysql()) {
        $pdo = db_connect_mysql();
    } else {
        $pdo = db_connect_sqlite();
    }
    return $pdo;
}

function db_connect_sqlite(): PDO
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0775, true);
    }
    // 旧版本（1.0.0/1.0.1）用的是 xiaoxiong.db，这里自动改名迁移，数据不丢
    if (!file_exists(DB_FILE) && is_file(DB_FILE_LEGACY)) {
        @rename(DB_FILE_LEGACY, DB_FILE);
        if (is_file(DB_FILE_LEGACY . '-wal')) @rename(DB_FILE_LEGACY . '-wal', DB_FILE . '-wal');
        if (is_file(DB_FILE_LEGACY . '-shm')) @rename(DB_FILE_LEGACY . '-shm', DB_FILE . '-shm');
    }
    $new = !file_exists(DB_FILE);
    $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    db_schema_sqlite($pdo);
    if ($new) {
        db_seed($pdo);
    }
    return $pdo;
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
    if (!extension_loaded('pdo_mysql')) {
        db_fatal('当前 PHP 没有加载 pdo_mysql 扩展，无法连接 MariaDB/MySQL。请到主机的 PHP 设置里启用 pdo_mysql（nd），或删除 _lib/db-config.php 退回 SQLite。');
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
    db_migrate_from_sqlite($pdo);
    return $pdo;
}

/* ---------- 建表 ---------- */
function db_schema_sqlite(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS cars (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        model TEXT NOT NULL DEFAULT '',
        fuel_type TEXT NOT NULL DEFAULT '92#汽油',
        tank REAL NOT NULL DEFAULT 0,
        battery REAL NOT NULL DEFAULT 0,
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS records (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        car_id INTEGER NOT NULL,
        kind TEXT NOT NULL DEFAULT 'fuel',
        rdate TEXT NOT NULL,
        rtime TEXT NOT NULL DEFAULT '',
        odo REAL NOT NULL DEFAULT 0,
        liters REAL NOT NULL DEFAULT 0,
        price REAL NOT NULL DEFAULT 0,
        amount REAL NOT NULL DEFAULT 0,
        discount REAL NOT NULL DEFAULT 0,
        is_full INTEGER NOT NULL DEFAULT 1,
        low_light INTEGER NOT NULL DEFAULT 0,
        station TEXT NOT NULL DEFAULT '',
        fuel_type TEXT NOT NULL DEFAULT '',
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    )");

    // 老库补列：1.1.16 起区分「加油 / 保养」，历史记录一律算加油
    $cols = $pdo->query("PRAGMA table_info(records)")->fetchAll();
    $hasKind = false;
    foreach ($cols as $c) {
        if (($c['name'] ?? '') === 'kind') { $hasKind = true; break; }
    }
    if (!$hasKind) {
        $pdo->exec("ALTER TABLE records ADD COLUMN kind TEXT NOT NULL DEFAULT 'fuel'");
    }

    // 老库补列：1.1.31 起记录加油前油量警告灯是否已亮（只做标记，不参与油耗计算）
    $recCols = $pdo->query("PRAGMA table_info(records)")->fetchAll();
    $hasLow = false;
    foreach ($recCols as $c) {
        if (($c['name'] ?? '') === 'low_light') { $hasLow = true; break; }
    }
    if (!$hasLow) {
        $pdo->exec("ALTER TABLE records ADD COLUMN low_light INTEGER NOT NULL DEFAULT 0");
    }

    // 老库补列：1.1.32 起加油时间可精确到时分（只存 HH:MM，老记录留空）
    $hasTime = false;
    foreach ($recCols as $c) {
        if (($c['name'] ?? '') === 'rtime') { $hasTime = true; break; }
    }
    if (!$hasTime) {
        $pdo->exec("ALTER TABLE records ADD COLUMN rtime TEXT NOT NULL DEFAULT ''");
    }

    // 老库补列：1.1.22 起车辆可记电池容量（纯电 / 油电混合用），单位 kWh
    $carCols = $pdo->query("PRAGMA table_info(cars)")->fetchAll();
    $hasBattery = false;
    foreach ($carCols as $c) {
        if (($c['name'] ?? '') === 'battery') { $hasBattery = true; break; }
    }
    if (!$hasBattery) {
        $pdo->exec("ALTER TABLE cars ADD COLUMN battery REAL NOT NULL DEFAULT 0");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        skey TEXT PRIMARY KEY,
        sval TEXT NOT NULL
    )");

    // 1.1.29 顺风车收入：单独一张表，不混进加油记录的利润口径
    $pdo->exec("CREATE TABLE IF NOT EXISTS incomes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        car_id INTEGER NOT NULL,
        rdate TEXT NOT NULL,
        rtime TEXT NOT NULL DEFAULT '',
        platform TEXT NOT NULL DEFAULT '',
        amount REAL NOT NULL DEFAULT 0,
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    )");

    // 老库补列：1.1.37 起收入也能记到时分
    $incCols = $pdo->query("PRAGMA table_info(incomes)")->fetchAll();
    $hasIncTime = false;
    foreach ($incCols as $c) {
        if (($c['name'] ?? '') === 'rtime') { $hasIncTime = true; break; }
    }
    if (!$hasIncTime) {
        $pdo->exec("ALTER TABLE incomes ADD COLUMN rtime TEXT NOT NULL DEFAULT ''");
    }

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_records_car_odo ON records(car_id, odo)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_records_car_date ON records(car_id, rdate)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_incomes_car_date ON incomes(car_id, rdate)");
}

/** MariaDB / MySQL 建表：与 SQLite 版字段一一对应。
 *  数值列用 DOUBLE（PDO 返回浮点，和 SQLite 的 REAL 一致）；日期列用 DATE / DATETIME。
 *  如果已经用 xiaoxiong-mysql-import.sql 导入过数据，这些 CREATE 会被跳过。 */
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
    if (db_is_mysql()) {
        $pdo->prepare("INSERT INTO settings (skey, sval) VALUES (?, ?) ON DUPLICATE KEY UPDATE sval = VALUES(sval)")
            ->execute([$key, $val]);
    } else {
        $pdo->prepare("INSERT OR REPLACE INTO settings (skey, sval) VALUES (?, ?)")
            ->execute([$key, $val]);
    }
}

/** 首次使用：给一辆默认车，并把 current_car 指过去 */
function db_seed(PDO $pdo): void
{
    $pdo->prepare("INSERT INTO cars (name, model, fuel_type, tank, note, created_at) VALUES (?,?,?,?,?,?)")
        ->execute(['我的车', '', '92#汽油', 50, '', date('Y-m-d H:i:s')]);
    $carId = (int)$pdo->lastInsertId();
    db_setting_raw_set($pdo, 'current_car', (string)$carId);
}

/* ---------- SQLite → MariaDB/MySQL 一次性迁移 ----------
 * 切换到 MariaDB 后第一次连接时，如果库里还没有数据、而旧 SQLite 文件里有，就整表搬过来。
 * 旧文件保留不删。已经用 xiaoxiong-mysql-import.sql 手工导入过的库不会被覆盖。 */
function db_migrate_from_sqlite(PDO $pdo): void
{
    $st = $pdo->prepare("SELECT sval FROM settings WHERE skey = 'sqlite_migrated'");
    $st->execute();
    if ($st->fetchColumn() !== false) {
        return;
    }
    if (!is_file(DB_FILE)) {
        db_setting_raw_set($pdo, 'sqlite_migrated', '1');
        return;
    }
    try {
        $hasData = (int)$pdo->query("SELECT COUNT(*) FROM records")->fetchColumn() > 0
            || (int)$pdo->query("SELECT COUNT(*) FROM incomes")->fetchColumn() > 0
            || (int)$pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn() > 1;
        if ($hasData) {
            // MariaDB 里已经有内容，不覆盖，避免把新数据冲掉
            db_setting_raw_set($pdo, 'sqlite_migrated', '1');
            return;
        }
        $old = new PDO('sqlite:' . DB_FILE, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $copy = function (string $table, array $cols) use ($pdo, $old): void {
            $rows = $old->query("SELECT " . implode(',', $cols) . " FROM $table ORDER BY id")->fetchAll();
            if (!$rows) {
                return;
            }
            $pdo->beginTransaction();
            $pdo->exec("DELETE FROM $table");
            $st = $pdo->prepare("INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . rtrim(str_repeat('?,', count($cols)), ',') . ")");
            foreach ($rows as $r) {
                $st->execute(array_values($r));
            }
            $pdo->commit();
        };
        $copy('cars', ['id', 'name', 'model', 'fuel_type', 'tank', 'battery', 'note', 'created_at']);
        $copy('records', ['id', 'car_id', 'kind', 'rdate', 'rtime', 'odo', 'liters', 'price', 'amount', 'discount', 'is_full', 'low_light', 'station', 'fuel_type', 'note', 'created_at']);
        $copy('incomes', ['id', 'car_id', 'rdate', 'rtime', 'platform', 'amount', 'note', 'created_at']);
        foreach ($old->query("SELECT skey, sval FROM settings") as $r) {
            db_setting_raw_set($pdo, (string)$r['skey'], (string)$r['sval']);
        }
        db_setting_raw_set($pdo, 'sqlite_migrated', '1');
        db_setting_raw_set($pdo, 'migrated_at', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // 迁移失败不影响使用：记下原因，库是空的，可以稍后用 xiaoxiong-mysql-import.sql 手工导入
        db_setting_raw_set($pdo, 'sqlite_migrated', 'error:' . $e->getMessage());
    }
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
