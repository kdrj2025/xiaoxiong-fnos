#!/bin/bash
# cmd/main 生命周期回归（启动 / 状态 / 停止 / 端口校验 / 异常处理）
# 用法: lifecycle.sh <项目目录>
APP="$1"
T=/tmp/xiaoxiong-lc
rm -rf "$T"; mkdir -p "$T/pkgvar"
export TRIM_PKGVAR="$T/pkgvar" TRIM_APPDEST="$APP/app" TRIM_TEMP_LOGFILE="$T/tmplog"
export XX_DB_HOST="${XX_DB_HOST:-127.0.0.1}"
export XX_DB_PORT="${XX_DB_PORT:-3306}"
export XX_DB_NAME="${XX_DB_NAME:-xiaoxiong_test}"
export XX_DB_USER="${XX_DB_USER:-root}"
export XX_DB_PASS="${XX_DB_PASS:-}"
pass=0; fail=0
c() { curl --noproxy '*' --max-time 10 -s "$@"; }
chk() { if [ "$2" = "$3" ]; then pass=$((pass+1)); echo "PASS $1 => $3"; else fail=$((fail+1)); echo "FAIL $1 expected=[$2] got=[$3]"; fi; }
has() { if printf '%s' "$3" | grep -q "$2"; then pass=$((pass+1)); echo "PASS $1 => $2"; else fail=$((fail+1)); echo "FAIL $1 expected~[$2] got=[$3]"; fi; }

echo "== 启动 / 状态 =="
web_port=8152 bash "$APP/cmd/main" start; chk "start exit 0" 0 $?
bash "$APP/cmd/main" status; chk "status exit 0" 0 $?
PID=$(cat "$TRIM_PKGVAR/app.pid"); chk "pid alive" 0 "$(kill -0 $PID 2>/dev/null; echo $?)"
chk "首页 200" 200 "$(c -o /dev/null -w '%{http_code}' http://127.0.0.1:8152/login.php)"

echo "== 重复启动（幂等）=="
web_port=8152 bash "$APP/cmd/main" start; chk "second start exit 0" 0 $?
chk "pid unchanged" "$PID" "$(cat "$TRIM_PKGVAR/app.pid")"

echo "== 停止 =="
bash "$APP/cmd/main" stop; chk "stop exit 0" 0 $?
bash "$APP/cmd/main" status; chk "status after stop exit 3" 3 $?
chk "pid gone" 1 "$(kill -0 $PID 2>/dev/null; echo $?)"

echo "== 非法端口 =="
for p in abc 0 70000 65536 -1; do
  web_port=$p bash "$APP/cmd/main" start; rc=$?
  chk "port $p exit 1" 1 $rc; has "port $p 提示" "端口配置无效" "$(cat "$TRIM_TEMP_LOGFILE")"
done

echo "== 端口冲突 =="
python3 -m http.server 8153 >/dev/null 2>&1 & PY=$!; sleep 1
web_port=8153 bash "$APP/cmd/main" start; chk "conflict exit 1" 1 $?
has "conflict 提示" "PHP 服务启动失败" "$(cat "$TRIM_TEMP_LOGFILE")"
bash "$APP/cmd/main" stop >/dev/null 2>&1; kill $PY 2>/dev/null; sleep 0.5

echo "== PID 失效 =="
echo 999999 > "$TRIM_PKGVAR/app.pid"
bash "$APP/cmd/main" status; chk "stale pid status exit 3" 3 $?
[ -f "$TRIM_PKGVAR/app.pid" ] && chk "stale pid removed" removed kept || { pass=$((pass+1)); echo "PASS stale pid removed"; }

echo "== 未知命令 =="
bash "$APP/cmd/main" frobnicate; chk "unknown cmd exit 1" 1 $?

echo "== 汇总: $([ $fail -eq 0 ] && echo 全部通过 || echo "$fail 组失败") =="
exit $fail
