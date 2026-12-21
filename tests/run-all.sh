#!/bin/bash
# 一键回归：路由安全/鉴权/业务冒烟 → 生命周期
# 用法: bash tests/run-all.sh
APP="$(cd "$(dirname "$0")/.." && pwd)"
r=0
bash "$APP/tests/regress.sh" "$APP" || r=$((r+1))
bash "$APP/tests/lifecycle.sh" "$APP" || r=$((r+1))
echo "== 汇总: $([ $r -eq 0 ] && echo 全部通过 || echo "$r 组失败") =="
exit $r
