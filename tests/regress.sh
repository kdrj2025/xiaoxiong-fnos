#!/bin/bash
# 路由安全 + 鉴权 + 业务冒烟回归
# 用法: regress.sh <项目目录> [端口]
APP="$1"
PORT="${2:-8151}"
PHP_BIN="$APP/app/bin/php-x86_64"
T=/tmp/xiaoxiong-test
rm -rf "$T"; mkdir -p "$T/data"
JAR="$T/cookies.txt"
pass=0; fail=0
c() { curl --noproxy '*' --max-time 10 -s "$@"; }
chk() { if [ "$2" = "$3" ]; then pass=$((pass+1)); echo "PASS $1 => $3"; else fail=$((fail+1)); echo "FAIL $1 expected=[$2] got=[$3]"; fi; }
has() { if printf '%s' "$3" | grep -qE -- "$2"; then pass=$((pass+1)); echo "PASS $1 => $2"; else fail=$((fail+1)); echo "FAIL $1 expected~[$2] got=[$3]"; fi; }
code() { c -o /dev/null -w '%{http_code}' "$@"; }

B="http://127.0.0.1:$PORT"
cd "$APP/app/wwwroot" || exit 1
PHP_WEB_DATA_DIR="$T/data" "$PHP_BIN" -c "$APP/app/php.ini" -d extension="$APP/app/bin/extensions/curl.so" -S "127.0.0.1:$PORT" "$APP/app/router.php" > "$T/server.log" 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT
sleep 1.5

echo "== 鉴权 =="
chk "登录页 200" 200 "$(code $B/login.php)"
chk "未登录首页跳登录" 302 "$(code $B/index.php)"
chk "未登录流水跳登录" 302 "$(code $B/records.php)"

TOK=$(c -c "$JAR" "$B/login.php" | grep -oE 'name="csrf" value="[^"]+"' | sed -E 's/.*value="([^"]+)".*/\1/')
has "错误密码被拒" "密码不正确" "$(c -b "$JAR" -c "$JAR" -d "csrf=$TOK" -d "password=bad" -d "next=index.php" $B/login.php)"
chk "正确密码登录 302" 302 "$(c -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -d "csrf=$TOK" -d "password=liu1553.." -d "next=index.php" $B/login.php)"

echo "== 登录后页面 =="
for p in index.php records.php income.php stats.php cars.php export.php; do
    chk "$p 200" 200 "$(code -b "$JAR" "$B/$p")"
done

echo "== 停车&违章 登记 =="
TOK2=$(c -b "$JAR" -c "$JAR" "$B/record.php?car=1" | grep -oE 'name="csrf" value="[^"]+"' | sed -E 's/.*value="([^"]+)".*/\1/')
chk "提交停车&违章 302" 302 "$(c -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' \
    --data-urlencode "csrf=$TOK2" --data-urlencode "action=save" --data-urlencode "car=1" \
    --data-urlencode "fuel_type=停车&违章" --data-urlencode "rdate=2026-12-21" --data-urlencode "rtime=18:30" \
    --data-urlencode "amount=15.00" --data-urlencode "station=小区门口" --data-urlencode "note=停车费" $B/record.php)"
has "流水页显示停车&违章" "停车&违章" "$(c -b "$JAR" "$B/records.php?car=1")"
has "CSV 含停车&违章" "停车&违章" "$(c -b "$JAR" "$B/export.php?car=1")"

echo "== 安全拦截 =="
for f in xiaoxiong.sqlite .env db.php~ index.php.bak config.phar data/xiaoxiong.sqlite; do
    chk "403 $f" 403 "$(code --path-as-is "$B/$f")"
done
chk "DELETE 405" 405 "$(code -X DELETE $B/index.php)"
chk "PUT 405" 405 "$(code -X PUT $B/index.php)"

echo "== 服务端错误日志 =="
if grep -qiE "Fatal error|Parse error|Uncaught" "$T/server.log"; then
    fail=$((fail+1)); echo "FAIL 服务端出现致命错误:"; grep -iE "Fatal error|Parse error|Uncaught" "$T/server.log"
else
    pass=$((pass+1)); echo "PASS 无 Fatal/Parse/Uncaught"
fi

echo "== 汇总: $([ $fail -eq 0 ] && echo 全部通过 || echo "$fail 组失败") =="
exit $fail
