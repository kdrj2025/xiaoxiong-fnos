<?php
/**
 * 小熊油耗 · 数据库连接配置（MariaDB / MySQL）
 * 这个文件放在网站目录里也安全：通过浏览器访问时只会被 PHP 执行，不会输出任何内容。
 */
// 把本文件复制为 db-config.php（去掉 .example），再改成你的连接信息 —— 站点必须要有 db-config.php 才能运行
return [
    'driver' => 'mysql',   // 固定为 mysql（MariaDB 也用它）
    'host'   => 'localhost',
    'port'   => 3306,
    'name'   => 'xiaoxiong',
    'user'   => 'xiaoxiong',
    'pass'   => '数据库密码',
];
