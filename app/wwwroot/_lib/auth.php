<?php
/**
 * 小熊油耗 · 登录鉴权（MySQL 版）
 * 不使用 PHP session：登录态存在一个 HttpOnly Cookie 里，值为本地密钥 + 密码哈希推导出的签名。
 * 密码改了，旧 Cookie 立即失效。默认密码在首次启动时写入数据库。
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

const AUTH_COOKIE = 'xxyh_auth';
const AUTH_DEFAULT_PASSWORD = '123456'; // 6 位纯数字
const AUTH_TTL = 2592000; // 30 天
const AUTH_PIN_SETTING = 'app_password_pin'; // =1 表示当前密码已是 6 位数字（登录页只给数字键盘）

/** 是否是 6 位纯数字密码 */
function auth_is_pin_format(string $pwd): bool
{
    return (bool)preg_match('/^\d{6}$/', $pwd);
}

/** 当前密码是否为 6 位数字；老版本留下的非数字密码返回 false，登录页会多给一个「用原来的密码登录」入口 */
function auth_is_pin(): bool
{
    if (setting_get(AUTH_PIN_SETTING, '') === '1') {
        return true;
    }
    // 还没设过密码：首次登录用的就是默认的 6 位数字
    return setting_get('app_password_hash', '') === '';
}

/** 取密码哈希；首次启动写入默认密码 */
function auth_password_hash(): string
{
    $hash = setting_get('app_password_hash', '');
    if ($hash === '') {
        $hash = password_hash(AUTH_DEFAULT_PASSWORD, PASSWORD_DEFAULT);
        setting_set('app_password_hash', $hash);
        setting_set(AUTH_PIN_SETTING, '1');
    }
    return $hash;
}

/** 登录 Cookie 应有的签名值 */
function auth_token(): string
{
    return hash_hmac('sha256', 'auth|' . auth_password_hash(), csrf_secret());
}

function auth_check(): bool
{
    $given = $_COOKIE[AUTH_COOKIE] ?? '';
    return is_string($given) && $given !== '' && hash_equals(auth_token(), $given);
}

/** 校验密码，成功后写登录 Cookie */
function auth_login(string $password): bool
{
    if (!password_verify($password, auth_password_hash())) {
        return false;
    }
    // 老库里的密码如果本身就是 6 位数字，登录一次就切到数字键盘模式
    if (auth_is_pin_format($password) && setting_get(AUTH_PIN_SETTING, '') !== '1') {
        setting_set(AUTH_PIN_SETTING, '1');
    }
    setcookie(AUTH_COOKIE, auth_token(), [
        'expires'  => time() + AUTH_TTL,
        'path'     => app_cookie_path(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    return true;
}

function auth_logout(): void
{
    setcookie(AUTH_COOKIE, '', [
        'expires'  => time() - 3600,
        'path'     => app_cookie_path(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** 修改密码；成功后旧 Cookie 失效，需要重新登录 */
function auth_change_password(string $oldPwd, string $newPwd): ?string
{
    if (!password_verify($oldPwd, auth_password_hash())) {
        return '当前密码不正确';
    }
    if (!auth_is_pin_format($newPwd)) {
        return '新密码必须是 6 位纯数字';
    }
    setting_set('app_password_hash', password_hash($newPwd, PASSWORD_DEFAULT));
    setting_set(AUTH_PIN_SETTING, '1');
    return null;
}

/** 未登录时拦截：HTML 页面跳登录页，接口返回 401 JSON */
function require_auth(bool $json = false): void
{
    if (auth_check()) {
        return;
    }
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => false, 'error' => 'unauthorized', 'message' => '请先登录'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
    $next = $script . ($qs !== '' ? '?' . $qs : '');
    redirect('login.php?next=' . rawurlencode($next));
}
