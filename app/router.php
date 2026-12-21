<?php
/**
 * PHP 内置服务器路由脚本（安全层 + 前端控制器）
 * 版本：1.3.1
 *
 * 功能：
 *  1. 安全响应头：nosniff / X-Frame-Options / Referrer-Policy / X-XSS-Protection
 *  2. 请求方法限制：仅允许 GET / HEAD / POST，其余 405
 *  3. 拦截对 *.db / *.sqlite / *.sqlite3 / *.env / .git 等敏感文件的直接 HTTP 访问
 *  4. 拦截常见漏洞利用路径（phpmyadmin / adminer / cgi-bin / webshell 等）
 *  5. 静态文件直接输出，并带缓存头（图片/JS/CSS 缓存 1 小时，HTML 不缓存）
 *  6. 前端控制器回退：找不到文件时自动交给 index.php（伪静态/URL 重写，可自建路由）
 */

// 交给 PHP 执行前开启 gzip 输出缓冲（客户端支持时自动压缩页面输出）
function web_gzip_start() {
    if (function_exists('ob_gzhandler')
        && stripos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false) {
        ob_start('ob_gzhandler');
    }
}

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// 先解码再校验：中文/空格等 URL 编码的文件名需要解码才能命中真实文件，
// 解码后所有安全检查（点文件/穿越/扩展名）都作用于解码后的路径，不留绕过
$path = ltrim(rawurldecode($uri), '/');
$docroot = $_SERVER['DOCUMENT_ROOT'] ?: getcwd();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---------- 1. 安全响应头（所有响应统一带上） ----------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-XSS-Protection: 1; mode=block');

// ---------- 2. 请求方法限制 ----------
// OPTIONS 预检：返回 204 + Allow，不执行任何脚本（跨域 API 预检不再被 405 拦死）
if ($method === 'OPTIONS') {
    http_response_code(204);
    header('Allow: GET, HEAD, POST, OPTIONS');
    return true;
}
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Content-Type: text/plain; charset=utf-8');
    header('Allow: GET, HEAD, POST');
    echo "405 Method Not Allowed";
    return true;
}

// ---------- 3. 拦截敏感后缀 ----------
$blockedExt = ['db', 'sqlite', 'sqlite3', 'db3', 'env', 'ini', 'log', 'sh', 'bak', 'sql', 'conf', 'pem', 'key', 'yaml', 'yml', 'phps', 'phar', 'pht'];
// 拦截点文件（.git, .htaccess, .env, .svn 等）
if (preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden: 敏感文件禁止访问";
    return true;
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (in_array($ext, $blockedExt, true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden: 数据库/配置文件禁止通过网页下载";
    return true;
}

// ---------- 3.1 拦截“敏感扩展名 + 备份后缀”变体 ----------
// 如 config.php~ / config.php.old / config.php.txt / test.db.txt / a.sqlite~ 等，
// 这类文件最终扩展名不是 php/db，若按静态文件下发会直接泄露源码或数据库内容
$baseName = basename($path);
$finalExt = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
$phpExecExts = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'inc'];
// 文件名里出现 PHP 源码扩展名，但最终扩展不是可执行 PHP → 备份/变体源码
// 覆盖 index.php_new / x.php-bak / x.php2024 / x.php~ / x.php.old / photo.php.jpg 等
$hasPhpToken = preg_match('#\.(php\d?|phtml|phps|pht|phar|inc)#i', $baseName) === 1;
// 文件名里出现数据库/配置扩展名，但最终扩展不是这些本身 → 备份文件
$hasDbToken = preg_match('#\.(db|sqlite\d?|db3|env|ini|log|sh|bak|sql|conf|pem|key|yaml|yml)#i', $baseName) === 1;
if (($hasPhpToken && !in_array($finalExt, $phpExecExts, true))
    || ($hasDbToken && !in_array($finalExt, $blockedExt, true))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden: 疑似源码/数据库备份文件，禁止下载";
    return true;
}

// ---------- 4. 拦截常见漏洞利用路径 ----------
// 注意：$path 已去掉前导斜杠，匹配时用 '/'.strtolower($path) 恢复
$lower = '/' . strtolower($path);
$attackPaths = [
    '/phpmyadmin', '/pma', '/myadmin', '/webadmin',
    '/adminer', '/adminer.php',
    '/cgi-bin', '/phpunit', '/laravel/telescope',
    '/shell.php', '/cmd.php', '/webshell', '/hack.php',
    '/eval.php', '/backdoor', '/c99.php', '/r57.php',
    '/wp-config.php', '/configuration.php',
];
foreach ($attackPaths as $ap) {
    if (strpos($lower, $ap) === 0) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: 非法路径";
        return true;
    }
}

// ---------- MIME 表 ----------
$mimeMap = [
    'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
    'js' => 'application/javascript; charset=utf-8', 'mjs' => 'application/javascript; charset=utf-8',
    'css' => 'text/css; charset=utf-8', 'json' => 'application/json; charset=utf-8',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
    'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'webp' => 'image/webp',
    'txt' => 'text/plain; charset=utf-8', 'md' => 'text/markdown; charset=utf-8', 'markdown' => 'text/markdown; charset=utf-8', 'xml' => 'application/xml', 'pdf' => 'application/pdf',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
    'zip' => 'application/zip', 'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
];
$cacheableExt = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'webp', 'css', 'js', 'mjs', 'woff', 'woff2', 'ttf', 'mp3', 'mp4', 'webm', 'zip', 'pdf'];

// ---------- 5.0 PATH_INFO 支持：/xxx.php/yyy/zzz ----------
// php -S 内置服务器不处理 PATH_INFO，这里手动加载目标 php 并注入 PATH_INFO，
// 供 ThinkPHP / CodeIgniter 等使用 /index.php/模块/方法 的程序使用
if (preg_match('#^(.+?\.php)(/.*)$#i', $path, $pi)) {
    $piScript = $pi[1];
    $piFull = $docroot . '/' . $piScript;
    if (is_file($piFull)) {
        $_SERVER['SCRIPT_NAME'] = '/' . $piScript;
        $_SERVER['SCRIPT_FILENAME'] = $piFull;
        $_SERVER['PATH_INFO'] = $pi[2];
        $_SERVER['PHP_SELF'] = '/' . $piScript . $pi[2];
        require $piFull;
        return true;
    }
}

// ---------- 5. 文件处理 ----------
// PHP 扩展名（php/phtml/php3/php4/php5/php7/inc）→ 交给 PHP 执行，绝不当静态文件下发
// 其他扩展名 → 静态文件直接输出（带缓存头）
// 注意：php -S 内置服务器只认 .php 扩展名，其他 PHP 变体（phtml/php3 等）需手动 require 执行
$phpExts = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'inc'];
$full = $docroot . '/' . $path;
if ($path !== '' && is_file($full)) {
    $fext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
    // 兜底：敏感扩展名即使存在也禁止下载
    if (in_array($fext, $blockedExt, true)) {
        http_response_code(403);
        echo "403 Forbidden";
        return true;
    }
    // .php：设置正确的 SCRIPT 信息后交给内置服务器执行（返回 false）
    if ($fext === 'php') {
        $_SERVER['SCRIPT_NAME'] = '/' . $path;
        $_SERVER['SCRIPT_FILENAME'] = $full;
        web_gzip_start();
        return false;
    }
    // 其他 PHP 变体扩展：手动 require 执行
    if (in_array($fext, $phpExts, true)) {
        $_SERVER['SCRIPT_NAME'] = '/' . $path;
        $_SERVER['SCRIPT_FILENAME'] = $full;
        web_gzip_start();
        require $full;
        return true;
    }
    $mime = $mimeMap[$fext] ?? 'application/octet-stream';
    $size = (int)filesize($full);
    $mtime = (int)filemtime($full);
    // gzip：只压文本类、<=512KB、客户端支持、且不是 Range 请求
    $hasRange = isset($_SERVER['HTTP_RANGE']);
    $acceptEnc = $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '';
    $compressible = preg_match('#^(text/|application/(json|javascript|xml)|image/svg\+xml)#i', $mime) === 1;
    $useGzip = !$hasRange && $size >= 256 && $size <= 524288 && $compressible
        && stripos($acceptEnc, 'gzip') !== false && function_exists('gzencode');
    $etag = '"' . dechex($size) . '-' . dechex($mtime) . ($useGzip ? '-gz' : '') . '"';
    header('Content-Type: ' . $mime);
    header('Cache-Control: ' . (in_array($fext, $cacheableExt, true) ? 'public, max-age=3600' : 'no-cache'));
    header('Vary: Accept-Encoding');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('Accept-Ranges: bytes');
    // 304：浏览器缓存仍有效时直传状态码，省流量
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        return true;
    }
    if ($useGzip) {
        $raw = file_get_contents($full);
        $gzBody = ($raw === false) ? false : gzencode($raw, 6);
        if ($gzBody !== false) {
            header('Content-Encoding: gzip');
            header('Content-Length: ' . strlen($gzBody));
            echo $gzBody;
            return true;
        }
    }
    // Range：支持 206 分段（视频拖动进度、断点续传）
    $start = 0; $end = $size - 1; $partial = false;
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $rm)) {
        if ($rm[1] !== '') {
            $start = (int)$rm[1];
            if ($rm[2] !== '') { $end = min((int)$rm[2], $size - 1); }
        } elseif ($rm[2] !== '') {
            $start = max(0, $size - (int)$rm[2]);
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            return true;
        }
        $partial = true;
    }
    if ($partial) {
        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        header('Content-Length: ' . ($end - $start + 1));
    } else {
        header('Content-Length: ' . $size);
    }
    $fp = fopen($full, 'rb');
    if ($fp !== false) {
        if ($start > 0) { fseek($fp, $start); }
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fp)) {
            $chunk = fread($fp, (int)min(8192, $left));
            if ($chunk === false || $chunk === '') { break; }
            echo $chunk;
            $left -= strlen($chunk);
        }
        fclose($fp);
    }
    return true;
}

// ---------- 6. 目录请求：找 index.php / index.html ----------
if ($path === '' || is_dir($docroot . '/' . $path)) {
    $idx = rtrim($docroot . '/' . $path, '/') . '/index.php';
    if (is_file($idx)) {
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['SCRIPT_FILENAME'] = $idx;
        web_gzip_start();
        require $idx;
        return true;
    }
    $idxHtml = rtrim($docroot . '/' . $path, '/') . '/index.html';
    if (is_file($idxHtml)) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile($idxHtml);
        return true;
    }
}

// ---------- 7. 前端控制器回退（伪静态支持） ----------
// 请求的文件不存在时，如果有根目录 index.php 则交给它处理，
// 用于自建路由 / URL 美化（现成框架还需 mbstring/gd/openssl/zip 等扩展，精简版未含）。
$front = $docroot . '/index.php';
if (is_file($front)) {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $front;
    web_gzip_start();
    require $front;
    return true;
}

// ---------- 8. 404 ----------
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>404</title></head><body style='font-family:sans-serif;text-align:center;padding-top:80px;color:#666'><h1 style='font-size:48px'>404</h1><p>页面不存在：" . htmlspecialchars($uri) . "</p></body></html>";
return true;
