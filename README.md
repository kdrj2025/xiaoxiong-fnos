# 小熊油耗（飞牛 fnOS 应用）

本地自用油耗记账工具的飞牛 fnOS 应用包。纯 PHP + SQLite，内置精简 PHP 运行时，不依赖 Docker、不依赖系统 PHP。

## 功能

- 加油 / 充电 / 保养 / 其他费用（停车费、高速通行费、违章罚款等）登记，顺风车收入流水
- 油耗与费用统计、ECharts 图表、CSV 导出
- 内置登录鉴权：6 位数字密码 + 数字键盘登录页，默认密码 `123456`，可在「车辆管理」页修改
- SQLite 数据库持久化在 appdata，升级、卸载均保留数据

## 目录结构

```
xiaoxiong-fnos/
├── manifest            # 应用清单（appname / 端口 / 入口 / 架构）
├── cmd/main            # 启动 / 停止 / 状态脚本
├── config/             # privilege / resource 权限声明
├── app/
│   ├── bin/            # 内置 PHP 二进制 + curl.so
│   ├── wwwroot/        # 应用网页源码（PHP/JS/CSS/静态资源）
│   ├── router.php      # 安全路由（拦截数据库/配置/点文件下载）
│   ├── php.ini         # 运行时配置
│   └── ui/config       # 桌面入口配置
├── wizard/config       # 应用向导说明
└── tests/              # 回归与冒烟测试
```

## 安装后

- 访问地址：`http://<NAS_IP>:8091/`
- 数据库目录：`appdata/xiaoxiong/data/`（HTTP 不可达）
- 默认登录密码：`123456`（6 位纯数字），首次进入后请修改
- 忘记密码：把数据库 `settings` 表的 `app_password_hash` 置空（或删除该行），下次登录时会重新写入默认密码 `123456`

## 构建与测试

```bash
# 回归 + 冒烟
bash tests/run-all.sh

# 打包 fpk
fnpack build -d .
```

## 内置 PHP 扩展

Core, PDO, pdo_sqlite, session, ctype, filter, hash, json, Phar, tokenizer, zlib；curl 由外挂 `bin/extensions/curl.so` 在启动时自动加载。未含 mbstring / gd / openssl / zip。
