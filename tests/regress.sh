#!/bin/bash
# 路由安全 + 鉴权 + 业务冒烟回归
# 用法: regress.sh <项目目录> [端口]
APP="$1"
PORT="${2:-8151}"
PHP_BIN="$APP/app/bin/php-x86_64"
EXT_DIR="$APP/app/bin/extensions"
T=/tmp/xiaoxiong-test
rm -rf "$T"; mkdir -p "$T"
JAR="$T/cookies.txt"
pass=0; fail=0
c() { curl --noproxy '*' --max-time 10 -s "$@"; }
chk() { if [ "$2" = "$3" ]; then pass=$((pass+1)); echo "PASS $1 => $3"; else fail=$((fail+1)); echo "FAIL $1 expected=[$2] got=[$3]"; fi; }
has() { if printf '%s' "$3" | grep -qE -- "$2"; then pass=$((pass+1)); echo "PASS $1 => $2"; else fail=$((fail+1)); echo "FAIL $1 expected~[$2] got=[$3]"; fi; }
code() { c -o /dev/null -w '%{http_code}' "$@"; }

# MySQL / MariaDB 连接（必需，可用环境变量覆盖）
export XX_DB_HOST="${XX_DB_HOST:-127.0.0.1}"
export XX_DB_PORT="${XX_DB_PORT:-3306}"
export XX_DB_NAME="${XX_DB_NAME:-xiaoxiong_test}"
export XX_DB_USER="${XX_DB_USER:-root}"
export XX_DB_PASS="${XX_DB_PASS:-}"

PHP_EXT_ARGS=""
if [ -f "$EXT_DIR/mysqlnd.so" ] && [ -f "$EXT_DIR/pdo_mysql.so" ]; then
    PHP_EXT_ARGS="-d extension=$EXT_DIR/mysqlnd.so -d extension=$EXT_DIR/pdo_mysql.so"
fi
[ -f "$EXT_DIR/curl.so" ] && PHP_EXT_ARGS="$PHP_EXT_ARGS -d extension=$EXT_DIR/curl.so"

# 清空测试库里的表，保证每次从全新状态开始
"$PHP_BIN" -n $PHP_EXT_ARGS -r '$p=new PDO("mysql:host=".getenv("XX_DB_HOST").";port=".getenv("XX_DB_PORT").";dbname=".getenv("XX_DB_NAME").";charset=utf8mb4",getenv("XX_DB_USER"),(string)getenv("XX_DB_PASS")); $p->exec("SET FOREIGN_KEY_CHECKS=0"); foreach(["incomes","records","cars","settings"] as $t){$p->exec("DROP TABLE IF EXISTS `$t`");} echo "DB cleaned\n";' || { echo "无法连接 MySQL（XX_DB_HOST/PORT/NAME/USER/PASS），跳过回归"; exit 1; }

B="http://127.0.0.1:$PORT"
cd "$APP/app/wwwroot" || exit 1
"$PHP_BIN" -c "$APP/app/php.ini" $PHP_EXT_ARGS -S "127.0.0.1:$PORT" "$APP/app/router.php" > "$T/server.log" 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT
sleep 1.5

echo "== 鉴权 =="
chk "登录页 200" 200 "$(code $B/login.php)"
chk "未登录首页跳登录" 302 "$(code $B/index.php)"
chk "未登录流水跳登录" 302 "$(code $B/records.php)"

LOGIN_HTML=$(c -c "$JAR" "$B/login.php")
TOK=$(printf '%s' "$LOGIN_HTML" | grep -oE 'name="csrf" value="[^"]+"' | head -n1 | sed -E 's/.*value="([^"]+)".*/\1/')
has "登录页含数字键盘" 'id="keypad"' "$LOGIN_HTML"
has "登录页含 6 个密码点" 'id="pinDots"' "$LOGIN_HTML"
has "新装默认密码就是 6 位数字（无原密码入口）" 'id="btnEnter"' "$LOGIN_HTML"
if printf '%s' "$LOGIN_HTML" | grep -q 'id="btnLegacy"'; then fail=$((fail+1)); echo "FAIL 新装登录页不应出现原密码入口"; else pass=$((pass+1)); echo "PASS 新装登录页不出现原密码入口"; fi
has "错误密码被拒" "密码不正确" "$(c -b "$JAR" -c "$JAR" -d "csrf=$TOK" -d "password=bad" -d "next=index.php" $B/login.php)"
has "不足 6 位被拒" "密码不正确" "$(c -b "$JAR" -c "$JAR" -d "csrf=$TOK" -d "password=12345" -d "next=index.php" $B/login.php)"
chk "正确密码登录 302" 302 "$(c -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -d "csrf=$TOK" -d "password=123456" -d "next=index.php" $B/login.php)"

echo "== 登录后页面 =="
for p in index.php records.php income.php stats.php cars.php export.php; do
    chk "$p 200" 200 "$(code -b "$JAR" "$B/$p")"
done

echo "== 其他费用 登记 =="
TOK2=$(c -b "$JAR" -c "$JAR" "$B/record.php?car=1" | grep -oE 'name="csrf" value="[^"]+"' | sed -E 's/.*value="([^"]+)".*/\1/')
chk "提交其他费用 302" 302 "$(c -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' \
    --data-urlencode "csrf=$TOK2" --data-urlencode "action=save" --data-urlencode "car=1" \
    --data-urlencode "fuel_type=其他费用" --data-urlencode "rdate=2026-12-21" --data-urlencode "rtime=18:30" \
    --data-urlencode "amount=15.00" --data-urlencode "station=小区门口" --data-urlencode "note=停车费" $B/record.php)"
has "流水页显示其他费用" "其他费用" "$(c -b "$JAR" "$B/records.php?car=1")"
has "CSV 含其他费用" "其他费用" "$(c -b "$JAR" "$B/export.php?car=1")"

echo "== 安全拦截 =="
for f in xiaoxiong.sqlite .env db.php~ index.php.bak config.phar data/xiaoxiong.sqlite; do
    chk "403 $f" 403 "$(code --path-as-is "$B/$f")"
done
chk "DELETE 405" 405 "$(code -X DELETE $B/index.php)"
chk "PUT 405" 405 "$(code -X PUT $B/index.php)"

echo "== 改密码（6 位纯数字） =="
CTOK=$(c -b "$JAR" -c "$JAR" "$B/cars.php" | grep -oE 'name="csrf" value="[^"]+"' | head -n1 | sed -E 's/.*value="([^"]+)".*/\1/')
has "非数字新密码被拒" "6 位纯数字" "$(c -b "$JAR" -c "$JAR" --data-urlencode "csrf=$CTOK" --data-urlencode "action=password" --data-urlencode "old_password=123456" --data-urlencode "new_password=abcdef" --data-urlencode "confirm_password=abcdef" $B/cars.php)"
chk "改成 654321 成功跳登录" 302 "$(c -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' --data-urlencode "csrf=$CTOK" --data-urlencode "action=password" --data-urlencode "old_password=123456" --data-urlencode "new_password=654321" --data-urlencode "confirm_password=654321" $B/cars.php)"
J2="$T/cookies2.txt"
TOK3=$(c -c "$J2" "$B/login.php?pw=1" | grep -oE 'name="csrf" value="[^"]+"' | head -n1 | sed -E 's/.*value="([^"]+)".*/\1/')
has "改密后旧密码失效" "密码不正确" "$(c -b "$J2" -c "$J2" -d "csrf=$TOK3" -d "password=123456" -d "next=index.php" $B/login.php)"
chk "改密后新密码登录 302" 302 "$(c -b "$J2" -c "$J2" -o /dev/null -w '%{http_code}' -d "csrf=$TOK3" -d "password=654321" -d "next=index.php" $B/login.php)"
chk "改密后首页可访问 200" 200 "$(code -b "$J2" "$B/index.php")"

echo "== 服务端错误日志 =="
if grep -qiE "Fatal error|Parse error|Uncaught" "$T/server.log"; then
    fail=$((fail+1)); echo "FAIL 服务端出现致命错误:"; grep -iE "Fatal error|Parse error|Uncaught" "$T/server.log"
else
    pass=$((pass+1)); echo "PASS 无 Fatal/Parse/Uncaught"
fi

echo "== 汇总: $([ $fail -eq 0 ] && echo 全部通过 || echo "$fail 组失败") =="
exit $fail
