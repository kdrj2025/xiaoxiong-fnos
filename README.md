# 小熊油耗（MySQL / MariaDB 版）

自用油耗记账工具，纯 PHP + MariaDB/MySQL（`PDO`），站点源码在 `app/wwwroot/`。**仅支持 MySQL / MariaDB，不再使用 SQLite。**

## 功能

- 加油 / 充电 / 保养 / 其他费用（停车费、高速通行费、违章罚款等）登记，顺风车收入流水
- 油耗与费用统计、ECharts 图表、CSV 导出
- 内置登录鉴权：6 位数字密码 + 数字键盘登录页，默认密码 `123456`，可在「车辆管理」页修改

## 部署（独立站点）

1. 把 `app/wwwroot/` 里的文件放到站点根目录（如 `/xiaoxiong/`）。
2. 复制 `_lib/db-config.example.php` 为 `_lib/db-config.php`，填写 MariaDB/MySQL 连接信息：
   `host`、`port`、`name`（库名 `xiaoxiong`）、`user`、`pass`。**没有 `db-config.php` 站点会直接提示缺少配置**。
3. 浏览器打开 `/xiaoxiong/login.php`，默认密码 `123456`（6 位纯数字），首次登录后请在「车辆管理」页修改。
4. 忘记密码：把库中 `settings` 表的 `app_password_hash` 清空（或删除该行），下次登录会重新写入默认密码 `123456`。

环境变量 `XX_DB_HOST / XX_DB_PORT / XX_DB_NAME / XX_DB_USER / XX_DB_PASS` 可覆盖 `_lib/db-config.php` 里的连接信息。

## 目录结构

```
xiaoxiong-fnos/
├── app/
│   ├── wwwroot/        # 站点源码（PHP/JS/CSS/静态资源）
│   ├── router.php      # 开发/内置服务器路由（拦截数据库、配置、点文件下载）
│   ├── php.ini
│   └── bin/            # 内置 PHP 8.5.14 x86_64 + 外挂扩展（mysqlnd / pdo_mysql / curl）
├── tests/              # 回归测试（需要可连的 MariaDB/MySQL）
├── cmd/main, manifest  # 仅飞牛 fnOS 打包用，独立站点部署不需要
└── README.md
```

## 测试

```bash
# 需要先准备一个 MariaDB/MySQL（或兼容 MySQL 协议的 Dolt），用环境变量指定：
XX_DB_HOST=127.0.0.1 XX_DB_PORT=3306 XX_DB_NAME=xiaoxiong_test XX_DB_USER=root XX_DB_PASS=   bash tests/run-all.sh
```

## 内置 PHP 扩展

Core, PDO, pdo_sqlite(未使用), session, ctype, filter, hash, json, Phar, tokenizer, zlib；
外挂 `bin/extensions/`：`mysqlnd.so`、`pdo_mysql.so`（mysqlnd 先于 pdo_mysql）、`curl.so`。
