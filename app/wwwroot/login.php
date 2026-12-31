<?php
define('APP_BOOT', 1);
require __DIR__ . '/_lib/db.php';
require __DIR__ . '/_lib/functions.php';
require __DIR__ . '/_lib/auth.php';
require __DIR__ . '/_lib/layout.php';
db(); // 先连数据库：连接失败时在输出页头之前给出 500 错误页

/** 只允许本站相对 php 地址，避免开放重定向 */
function login_safe_next(string $n): string
{
    if ($n === '') return '';
    if (!preg_match('/^[a-zA-Z0-9_\-]+\.php(\?.*)?$/', $n)) return '';
    return $n;
}

if (auth_check()) {
    redirect('index.php');
}

$errors = [];
$next = login_safe_next(q('next'));
$pwChanged = q('pw') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pwd = (string)($_POST['password'] ?? '');
    if (auth_login($pwd)) {
        $nextPost = login_safe_next((string)($_POST['next'] ?? ''));
        redirect($nextPost !== '' ? $nextPost : 'index.php');
    }
    $errors[] = '密码不正确，请重试';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f9f6e">
<title>登录 · 小熊油耗</title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<script>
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
<div class="app login-wrap">
    <form class="card login-card" method="post" action="login.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="next" value="<?= h($next) ?>">
        <div class="login-brand">
            <span class="brand-mark"><?= icon('fuel') ?></span>
            <div>
                <b>小熊油耗</b>
                <i>本地版</i>
            </div>
        </div>
        <h1>登录后继续记账</h1>
        <p class="login-sub">数据只保存在你这台 NAS 上。</p>

        <?php if ($pwChanged): ?>
            <div class="alert"><b>密码已修改</b><ul><li>请用新密码重新登录。</li></ul></div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="alert">
                <b>还有几处需要修改：</b>
                <ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <div class="field">
            <label for="login-pwd">登录密码</label>
            <div class="input-wrap">
                <input type="password" id="login-pwd" name="password" required autofocus
                       autocomplete="current-password" placeholder="请输入密码">
            </div>
        </div>

        <div class="form-actions">
            <button class="btn btn-primary" type="submit">登录</button>
        </div>
    </form>
</div>
</body>
</html>
