<?php
/**
 * 小熊油耗 · 登录鉴权
 * 不使用 PHP session：登录态存在一个 HttpOnly Cookie 里，值为本地密钥 + 密码哈希推导出的签名。
 * 密码改了，旧 Cookie 立即失效。默认密码在首次启动时写入 SQLite。
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

const AUTH_COOKIE = 'xxyh_auth';
const AUTH_DEFAULT_PASSWORD = 'liu1553..';
const AUTH_TTL = 2592000; // 30 天

/** 取密码哈希；首次启动写入默认密码 */
function auth_password_hash(): string
{
    $hash = setting_get('app_password_hash', '');
    if ($hash === '') {
        $hash = password_hash(AUTH_DEFAULT_PASSWORD, PASSWORD_DEFAULT);
        setting_set('app_password_hash', $hash);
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
    if (strlen($newPwd) < 6) {
        return '新密码至少 6 位';
    }
    setting_set('app_password_hash', password_hash($newPwd, PASSWORD_DEFAULT));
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
