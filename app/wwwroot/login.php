<?php
define('APP_BOOT', 1);
require __DIR__ . '/_lib/db.php';
require __DIR__ . '/_lib/functions.php';
require __DIR__ . '/_lib/auth.php';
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
$legacyOpen = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pinPwd = (string)($_POST['password'] ?? '');
    $legacyPwd = (string)($_POST['legacy_password'] ?? '');
    $pwd = $pinPwd !== '' ? $pinPwd : $legacyPwd;
    $legacyOpen = $pinPwd === '' && $legacyPwd !== '';
    if ($pwd !== '' && auth_login($pwd)) {
        $nextPost = login_safe_next((string)($_POST['next'] ?? ''));
        redirect($nextPost !== '' ? $nextPost : 'index.php');
    }
    $errors[] = '密码不正确，请重试';
}

$pinMode = auth_is_pin(); // 当前密码是 6 位数字时只给数字键盘；老密码不是 6 位数字时多给一个「用原来的密码登录」入口
$pinNotice = '';
if (!$legacyOpen) {
    if ($errors) {
        $pinNotice = $errors[0];
    } elseif ($pwChanged) {
        $pinNotice = '密码已修改，请用新密码登录';
    }
}
$legacyNotice = ($legacyOpen && $errors) ? $errors[0] : '';
$keys = [['1', '2', '3'], ['4', '5', '6'], ['7', '8', '9'], ['清空', '0', '退格']];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#070b16">
<meta name="format-detection" content="telephone=no">
<title>登录 · 小熊油耗</title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<style>
:root{
  --bg0:#070b16; --txt:#eef4ff; --txt2:#a7b8d8; --txt3:#6e81a4;
  --gold1:#ffd27a; --gold2:#f5a623; --gold3:#d98a00;
  --cyan:#3be0ff; --teal:#23d5ab; --danger:#ff5c7a;
  --card:rgba(255,255,255,.055); --line:rgba(255,255,255,.10);
}
*{box-sizing:border-box}
[hidden]{display:none!important}
html{-webkit-text-size-adjust:100%}
body{
  margin:0; min-height:100vh; min-height:100dvh;
  font-family:"PingFang SC","Microsoft YaHei","Segoe UI",system-ui,-apple-system,sans-serif;
  color:var(--txt); line-height:1.55; -webkit-font-smoothing:antialiased;
  background:
    radial-gradient(1100px 700px at 85% -10%, #14234a 0%, transparent 60%),
    radial-gradient(900px 620px at -10% 108%, #0d2032 0%, transparent 62%),
    var(--bg0);
  overflow-x:hidden;
}
#bg{position:fixed;inset:0;z-index:0;pointer-events:none;width:100%;height:100%}
.aurora{position:fixed;inset:0;z-index:0;pointer-events:none;overflow:hidden;filter:blur(70px);opacity:.5}
.aurora::before,.aurora::after{content:"";position:absolute;border-radius:50%}
.aurora::before{width:56vw;height:56vw;left:-14vw;top:-20vw;background:radial-gradient(circle,rgba(34,211,238,.34),transparent 65%);animation:drift 26s ease-in-out infinite alternate}
.aurora::after{width:48vw;height:48vw;right:-16vw;bottom:-18vw;background:radial-gradient(circle,rgba(245,166,35,.26),transparent 65%);animation:drift 34s ease-in-out infinite alternate-reverse}
@keyframes drift{from{transform:translate(0,0) scale(1)}to{transform:translate(5vw,4vw) scale(1.14)}}

.login-stage{
  position:relative;z-index:1;
  min-height:100vh;min-height:100dvh;
  display:flex;align-items:center;justify-content:center;
  padding:calc(20px + env(safe-area-inset-top)) 16px calc(20px + env(safe-area-inset-bottom));
}
.pin-form{
  width:min(100%,300px);
  display:flex;flex-direction:column;align-items:center;gap:16px;
  text-align:center;
}
.logo-badge{
  width:88px;height:88px;border-radius:28px;
  background:linear-gradient(135deg,rgba(245,166,35,.22),rgba(59,224,255,.14));
  border:1px solid rgba(245,166,35,.45);
  display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;
  box-shadow:0 0 44px rgba(245,166,35,.22);
  animation:breathe 3.2s ease-in-out infinite;
}
.logo-badge .nm{font-size:26px;font-weight:900;line-height:1.15;letter-spacing:1px;background:linear-gradient(135deg,var(--gold1),var(--gold2));-webkit-background-clip:text;background-clip:text;color:transparent}
.logo-badge .ym{font-size:11px;color:var(--txt3);letter-spacing:4px;padding-left:4px}
@keyframes breathe{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}
.pin-form h1{font-size:30px;font-weight:800;letter-spacing:2px;margin:0;line-height:1.25}
.pin-form .sub{color:var(--txt2);font-size:14px;margin:0;line-height:1.65}
.notice{
  width:100%;padding:9px 14px;border-radius:12px;font-size:13px;line-height:1.5;
  color:var(--gold1);background:rgba(245,166,35,.10);border:1px solid rgba(245,166,35,.35);
}
.notice.err{color:#ffd0d9;background:rgba(255,92,122,.12);border-color:rgba(255,92,122,.45)}
.id-dots{display:flex;gap:12px;margin:2px 0}
.id-dots .dot{width:18px;height:18px;border-radius:50%;border:2px solid var(--txt3);background:transparent;transition:all .18s}
.id-dots .dot.fill{border-color:var(--gold1);background:var(--gold1);box-shadow:0 0 14px rgba(245,166,35,.6)}
.id-dots.shake{animation:shake .36s}
@keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-7px)}50%{transform:translateX(6px)}75%{transform:translateX(-3px)}}
.keypad{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;width:100%}
.key{
  height:60px;border-radius:16px;border:1px solid var(--line);
  background:var(--card);color:var(--txt);font-size:22px;font-weight:700;font-family:inherit;
  cursor:pointer;user-select:none;-webkit-user-select:none;-webkit-tap-highlight-color:transparent;
  touch-action:manipulation;
  transition:transform .12s,background .15s,border-color .15s;
  display:flex;align-items:center;justify-content:center;
}
.key:hover{background:rgba(255,255,255,.09)}
.key:active{transform:scale(.94);background:rgba(245,166,35,.22);border-color:rgba(245,166,35,.55)}
.key:focus-visible{outline:2px solid var(--gold1);outline-offset:2px}
.key.fn{font-size:15px;color:var(--txt2);font-weight:600}
.hint{color:var(--txt3);font-size:13px;margin:0;min-height:18px}
.hint.ready{color:var(--txt2)}
.btn-gold{
  width:100%;padding:14px 18px;border:none;border-radius:14px;
  background:linear-gradient(135deg,var(--gold1),var(--gold2) 55%,var(--gold3));
  color:#1a1204;font-size:16px;font-weight:700;font-family:inherit;cursor:pointer;
  box-shadow:0 10px 26px rgba(245,166,35,.32);
  touch-action:manipulation;
  transition:transform .15s,box-shadow .2s,opacity .2s;
}
.btn-gold:active{transform:scale(.97)}
.btn-gold:disabled{opacity:.45;cursor:not-allowed;box-shadow:none}
.link-btn{
  background:none;border:0;padding:2px 6px;margin:0;font-family:inherit;
  color:var(--txt3);font-size:13px;cursor:pointer;text-decoration:underline;text-underline-offset:3px;
}
.link-btn:hover{color:var(--txt2)}

/* 原密码登录（仅当库里还是旧的字母/长密码时出现） */
.legacy-form .field{width:100%;text-align:left;display:flex;flex-direction:column;gap:8px}
.legacy-form label{font-size:13px;color:var(--txt2)}
.legacy-form input[type=password]{
  width:100%;height:52px;padding:0 16px;border-radius:14px;
  border:1px solid var(--line);background:var(--card);color:var(--txt);
  font-size:17px;font-family:inherit;outline:none;
  transition:border-color .15s,box-shadow .15s;
}
.legacy-form input[type=password]:focus{border-color:rgba(245,166,35,.65);box-shadow:0 0 0 3px rgba(245,166,35,.16)}

@media (max-height:720px){
  .login-stage{padding-top:calc(12px + env(safe-area-inset-top));padding-bottom:calc(12px + env(safe-area-inset-bottom))}
  .pin-form{gap:12px}
  .logo-badge{width:70px;height:70px;border-radius:22px}
  .logo-badge .nm{font-size:21px}
  .pin-form h1{font-size:26px}
  .pin-form .sub{font-size:13px}
  .keypad{gap:8px}
  .key{height:52px;font-size:20px;border-radius:14px}
  .btn-gold{padding:12px 16px}
}
@media (max-width:360px){
  .id-dots{gap:10px}
  .id-dots .dot{width:16px;height:16px}
}
@media (prefers-reduced-motion:reduce){
  .aurora::before,.aurora::after,.logo-badge,.id-dots.shake{animation:none}
}
</style>
</head>
<body>
<canvas id="bg" aria-hidden="true"></canvas>
<div class="aurora" aria-hidden="true"></div>

<main class="login-stage">
    <form class="pin-form" id="pinForm" method="post" action="login.php" autocomplete="off" novalidate<?= $legacyOpen ? ' hidden' : '' ?>>
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="next" value="<?= h($next) ?>">
        <input type="hidden" name="password" id="pinValue" value="">

        <div class="logo-badge" aria-hidden="true"><span class="nm">小熊</span><span class="ym">油耗</span></div>
        <h1>小熊油耗</h1>
        <p class="sub">输入 6 位数字密码<br>数据只保存在你这台 NAS 上</p>

        <?php if ($pinNotice !== ''): ?>
            <div class="notice<?= $errors ? ' err' : '' ?>" id="loginNotice" role="alert"><?= h($pinNotice) ?></div>
        <?php endif; ?>

        <div class="id-dots" id="pinDots" aria-hidden="true">
            <?php for ($i = 0; $i < 6; $i++): ?><span class="dot"></span><?php endfor; ?>
        </div>

        <div class="keypad" id="keypad" role="group" aria-label="数字密码键盘">
            <?php foreach ($keys as $row): ?>
                <?php foreach ($row as $k): ?>
                    <?php $isFn = ($k === '清空' || $k === '退格'); ?>
                    <button type="button" class="key<?= $isFn ? ' fn' : '' ?>" data-k="<?= h($k) ?>"<?= $isFn ? ' aria-label="' . h($k) . '"' : '' ?>><?= h($k) ?></button>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>

        <p class="hint" id="pinHint" aria-live="polite">请输入密码</p>
        <button class="btn-gold" id="btnEnter" type="submit" disabled>进入记账</button>
        <?php if (!$pinMode): ?>
            <button class="link-btn" type="button" id="btnLegacy">用原来的密码登录</button>
        <?php endif; ?>
    </form>

    <form class="pin-form legacy-form" id="legacyForm" method="post" action="login.php" autocomplete="off"<?= $legacyOpen ? '' : ' hidden' ?>>
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="next" value="<?= h($next) ?>">

        <div class="logo-badge" aria-hidden="true"><span class="nm">小熊</span><span class="ym">油耗</span></div>
        <h1>原密码登录</h1>
        <p class="sub">输入更改前的密码<br>登录后可到「车辆管理」把它改成 6 位数字</p>

        <?php if ($legacyNotice !== ''): ?>
            <div class="notice err" role="alert"><?= h($legacyNotice) ?></div>
        <?php endif; ?>

        <div class="field">
            <label for="legacyPwd">原密码</label>
            <input type="password" id="legacyPwd" name="legacy_password" required autocomplete="current-password" placeholder="请输入原来的登录密码"<?= $legacyOpen ? ' autofocus' : '' ?>>
        </div>

        <button class="btn-gold" type="submit">登录</button>
        <button class="link-btn" type="button" id="btnBackPin">返回数字键盘</button>
    </form>
</main>

<script>
(function () {
    var pinForm = document.getElementById('pinForm');
    var legacyForm = document.getElementById('legacyForm');
    if (!pinForm || !legacyForm) return;

    var MAX = 6;
    var value = '';
    var dots = Array.prototype.slice.call(document.querySelectorAll('#pinDots .dot'));
    var hint = document.getElementById('pinHint');
    var btn = document.getElementById('btnEnter');
    var hidden = document.getElementById('pinValue');
    var keypad = document.getElementById('keypad');

    function render() {
        for (var i = 0; i < dots.length; i++) {
            dots[i].classList.toggle('fill', i < value.length);
        }
        hidden.value = value;
        btn.disabled = value.length !== MAX;
        hint.classList.toggle('ready', value.length === MAX);
        if (value.length === MAX) hint.textContent = '点击「进入记账」登录';
        else if (value.length > 0) hint.textContent = '已输入 ' + value.length + ' 位';
        else hint.textContent = '请输入密码';
    }

    function press(k) {
        if (/^\d$/.test(k)) {
            if (value.length < MAX) value += k;
        } else if (k === '清空') {
            value = '';
        } else if (k === '退格') {
            value = value.slice(0, -1);
        }
        render();
    }

    if (keypad) {
        keypad.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('button[data-k]') : null;
            if (b) press(b.getAttribute('data-k'));
        });
    }

    document.addEventListener('keydown', function (e) {
        if (pinForm.hidden || e.ctrlKey || e.metaKey || e.altKey) return;
        var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
        if (tag === 'input' || tag === 'textarea') return;
        if (/^\d$/.test(e.key)) {
            press(e.key);
            e.preventDefault();
        } else if (e.key === 'Backspace') {
            press('退格');
            e.preventDefault();
        } else if (e.key === 'Escape') {
            press('清空');
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (value.length === MAX) {
                if (pinForm.requestSubmit) pinForm.requestSubmit(); else pinForm.submit();
            }
        }
    });

    pinForm.addEventListener('submit', function (e) {
        hidden.value = value;
        if (value.length !== MAX) e.preventDefault();
    });

    var btnLegacy = document.getElementById('btnLegacy');
    if (btnLegacy) {
        btnLegacy.addEventListener('click', function () {
            pinForm.hidden = true;
            legacyForm.hidden = false;
            var inp = document.getElementById('legacyPwd');
            if (inp) inp.focus();
        });
    }
    var btnBack = document.getElementById('btnBackPin');
    if (btnBack) {
        btnBack.addEventListener('click', function () {
            legacyForm.hidden = true;
            pinForm.hidden = false;
            render();
        });
    }
    legacyForm.addEventListener('submit', function (e) {
        var inp = document.getElementById('legacyPwd');
        if (inp && !inp.value) e.preventDefault();
    });

    render();

    var notice = document.getElementById('loginNotice');
    var dotWrap = document.getElementById('pinDots');
    if (notice && notice.classList.contains('err') && dotWrap) {
        dotWrap.classList.add('shake');
    }
})();

/* 背景粒子 */
(function particles() {
    var cv = document.getElementById('bg');
    if (!cv || !cv.getContext) return;
    var ctx = cv.getContext('2d');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var W = 0, H = 0, pts = [];
    function resize() {
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = window.innerWidth; H = window.innerHeight;
        cv.width = Math.floor(W * dpr); cv.height = Math.floor(H * dpr);
        cv.style.width = W + 'px'; cv.style.height = H + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        var n = Math.min(44, Math.floor(W * H / 42000));
        pts = [];
        for (var i = 0; i < n; i++) {
            pts.push({
                x: Math.random() * W, y: Math.random() * H,
                r: Math.random() * 1.8 + 0.6, s: Math.random() * 0.35 + 0.1,
                o: Math.random() * 0.5 + 0.12, g: Math.random() < 0.5
            });
        }
    }
    function draw() {
        ctx.clearRect(0, 0, W, H);
        for (var i = 0; i < pts.length; i++) {
            var p = pts[i];
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = p.g ? 'rgba(245,166,35,' + p.o + ')' : 'rgba(59,224,255,' + p.o + ')';
            ctx.fill();
        }
    }
    resize();
    window.addEventListener('resize', resize);
    draw();
    if (reduce) return;
    var last = 0;
    function step(t) {
        requestAnimationFrame(step);
        if (t - last < 34) return;
        last = t;
        for (var i = 0; i < pts.length; i++) {
            var p = pts[i];
            p.y -= p.s;
            if (p.y < -4) { p.y = H + 4; p.x = Math.random() * W; }
        }
        draw();
    }
    requestAnimationFrame(step);
})();
</script>
</body>
</html>
