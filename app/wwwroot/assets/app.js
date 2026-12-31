/* 小熊油耗 · 本地版 交互脚本 */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- 主题：跟随系统 / 白天 / 夜间 ---------- */
    var THEME_KEY = 'xiongyou-theme';
    var THEME_ORDER = ['auto', 'light', 'dark'];
    var THEME_NAMES = { auto: '跟随系统', light: '白天模式', dark: '夜间模式' };
    var themeBtn = document.getElementById('theme-toggle');
    var themeLabel = themeBtn ? themeBtn.querySelector('.theme-label') : null;

    var systemDark = function () {
        return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    };

    var isDarkTheme = function () {
        var t = document.documentElement.getAttribute('data-theme');
        if (t === 'dark') return true;
        if (t === 'light') return false;
        return systemDark();
    };

    var readTheme = function () {
        try {
            var t = localStorage.getItem(THEME_KEY);
            if (t === 'light' || t === 'dark') return t;
        } catch (e) {}
        return 'auto';
    };

    var applyTheme = function (mode, persist) {
        if (mode === 'light' || mode === 'dark') {
            document.documentElement.setAttribute('data-theme', mode);
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
        if (persist) {
            try { localStorage.setItem(THEME_KEY, mode); } catch (e) {}
        }
        if (themeBtn) {
            themeBtn.setAttribute('data-mode', mode);
            themeBtn.title = '主题：' + THEME_NAMES[mode] + '（点击切换）';
            themeBtn.setAttribute('aria-label', '切换主题，当前' + THEME_NAMES[mode]);
        }
        if (themeLabel) themeLabel.textContent = THEME_NAMES[mode];
        var metaTheme = document.querySelector('meta[name="theme-color"]');
        if (metaTheme) metaTheme.setAttribute('content', isDarkTheme() ? '#0e1613' : '#0f9f6e');
        try {
            window.dispatchEvent(new CustomEvent('themechange', { detail: { mode: mode } }));
        } catch (e) {}
    };

    // 首屏的 data-theme 已由 <head> 里的内联脚本定好，这里只同步按钮状态
    applyTheme(readTheme(), false);

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var cur = THEME_ORDER.indexOf(readTheme());
            applyTheme(THEME_ORDER[(cur + 1) % THEME_ORDER.length], true);
        });
    }

    // 系统外观变化：只在“跟随系统”时生效
    if (window.matchMedia) {
        var mqDark = window.matchMedia('(prefers-color-scheme: dark)');
        var onSchemeChange = function () {
            if (readTheme() === 'auto') applyTheme('auto', false);
        };
        if (mqDark.addEventListener) mqDark.addEventListener('change', onSchemeChange);
        else if (mqDark.addListener) mqDark.addListener(onSchemeChange);
    }

    /* ---------- 车辆切换 ---------- */
    document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var f = sel.form;
            if (f) {
                f.submit();
            } else {
                location.href = '?car=' + encodeURIComponent(sel.value);
            }
        });
    });

    /* ---------- 删除确认 ---------- */
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!window.confirm(el.getAttribute('data-confirm'))) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    });

    /* ---------- 全站通用：年月日 时:分 滚筒选择器 ----------
       用法：buildDtPicker({ mode:'datetime'|'date', value:function(){return {y,mo,d,h,mi};},
                            onOk:function(dateStr, timeStr){}, trigger:点击的那个框 })
    */
    function buildDtPicker(opt) {
        opt = opt || {};
        var hasTime = opt.mode !== 'date';
        var curY = new Date().getFullYear();
        var y0 = curY - 12, y1 = curY + 1;
        var root = document.createElement('div');
        root.className = 'dtp' + (hasTime ? '' : ' is-date');
        root.hidden = true;
        root.innerHTML =
            '<div class="dtp-mask" data-dtp="mask"></div>' +
            '<div class="dtp-panel" role="dialog" aria-modal="true" aria-label="选择日期和时间">' +
                '<div class="dtp-head"><b id="dtp-preview"></b><small>' +
                    (hasTime ? '上下滑动选择，中间一行为当前选中' : '上下滑动选择日期，中间一行为当前选中') +
                '</small></div>' +
                '<div class="dtp-labs">' +
                    (hasTime ? '<span>年</span><span>月</span><span>日</span><span>时</span><span>分</span>'
                              : '<span>年</span><span>月</span><span>日</span>') +
                '</div>' +
                '<div class="dtp-cols"><i class="dtp-band"></i></div>' +
                '<div class="dtp-acts">' +
                    '<button type="button" class="dtp-btn" data-dtp="cancel">取消</button>' +
                    '<button type="button" class="dtp-btn" data-dtp="today">今天</button>' +
                    '<button type="button" class="dtp-btn dtp-ok" data-dtp="ok">确定</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(root);

        var colsBox = root.querySelector('.dtp-cols');
        var pv = root.querySelector('#dtp-preview');
        var ITEM = 36;
        var paused = false;
        var cols = {};
        var numList = function (a, b) {
            var out = [];
            for (var i = a; i <= b; i++) out.push(i);
            return out;
        };
        var years = numList(y0, y1);
        var pad2 = function (n) { return (n < 10 ? '0' : '') + n; };
        var daysIn = function (y, mo) { return new Date(y, mo, 0).getDate(); };

        function makeCol(values, fmt, onChange) {
            var el = document.createElement('div');
            el.className = 'dtp-col';
            var padTop = document.createElement('div');
            padTop.className = 'dtp-pad';
            el.appendChild(padTop);
            var padBot = document.createElement('div');
            padBot.className = 'dtp-pad';
            el.appendChild(padBot);

            var api = { el: el, values: values, idx: 0, items: [] };

            api.fill = function (vals) {
                api.values = vals;
                api.items.forEach(function (n) { n.remove(); });
                api.items = [];
                vals.forEach(function (v, i) {
                    var it = document.createElement('div');
                    it.className = 'dtp-item';
                    it.textContent = fmt(v);
                    it.setAttribute('data-i', i);
                    it.addEventListener('click', function () { api.setIdx(i, true); });
                    el.insertBefore(it, padBot);
                    api.items.push(it);
                });
            };
            api.mark = function (i) {
                api.items.forEach(function (n, k) { n.classList.toggle('is-sel', k === i); });
            };
            api.setIdx = function (i, animate) {
                i = Math.max(0, Math.min(api.values.length - 1, i));
                api.idx = i;
                api.mark(i);
                if (el.scrollTo) el.scrollTo({ top: i * ITEM, behavior: animate ? 'smooth' : 'auto' });
                else el.scrollTop = i * ITEM;
                if (onChange) onChange();
            };
            api.find = function (v) {
                for (var k = 0; k < api.values.length; k++) if (api.values[k] === v) return k;
                return -1;
            };
            api.sync = function () {
                var i = Math.round(el.scrollTop / ITEM);
                i = Math.max(0, Math.min(api.values.length - 1, i));
                if (i !== api.idx) { api.idx = i; api.mark(i); if (onChange) onChange(); }
            };
            var timer = 0;
            el.addEventListener('scroll', function () {
                clearTimeout(timer);
                timer = setTimeout(api.sync, 90);
            });

            api.fill(values);
            colsBox.appendChild(el);
            return api;
        }

        var state = { y: curY, mo: 1, d: 1, h: 0, mi: 0 };

        function paint() {
            var day = state.y + '-' + pad2(state.mo) + '-' + pad2(state.d);
            pv.textContent = hasTime ? day + ' ' + pad2(state.h) + ':' + pad2(state.mi) : day;
        }
        function refreshDays(keepDay, animate) {
            var n = daysIn(state.y, state.mo);
            if (cols.d.values.length !== n) {
                cols.d.fill(numList(1, n));
            }
            var day = Math.min(keepDay, n);
            state.d = day;
            cols.d.setIdx(day - 1, !!animate);
        }
        function onChange() {
            if (paused) return;
            state.y = years[cols.y.idx];
            state.mo = cols.m.idx + 1;
            state.d = cols.d.idx + 1;
            if (hasTime) { state.h = cols.h.idx; state.mi = cols.mi.idx; }
            if (daysIn(state.y, state.mo) !== cols.d.values.length) {
                paused = true;
                refreshDays(state.d, false);
                paused = false;
            }
            paint();
        }

        cols.y = makeCol(years, function (v) { return String(v); }, onChange);
        cols.m = makeCol(numList(1, 12), pad2, onChange);
        cols.d = makeCol(numList(1, 31), pad2, onChange);
        if (hasTime) {
            cols.h = makeCol(numList(0, 23), pad2, onChange);
            cols.mi = makeCol(numList(0, 59), pad2, onChange);
        }

        function apply(v) {
            paused = true;
            state.y = v.y; state.mo = v.mo; state.h = v.h; state.mi = v.mi;
            cols.y.setIdx(cols.y.find(v.y), false);
            cols.m.setIdx(v.mo - 1, false);
            refreshDays(v.d, false);
            if (hasTime) {
                cols.h.setIdx(v.h, false);
                cols.mi.setIdx(v.mi, false);
            }
            paused = false;
            paint();
        }

        function close() {
            root.hidden = true;
            if (opt.trigger) {
                opt.trigger.classList.remove('is-open');
                opt.trigger.focus();
            }
            document.body.classList.remove('dtp-open');
        }
        function open() {
            root.hidden = false;
            if (opt.trigger) opt.trigger.classList.add('is-open');
            document.body.classList.add('dtp-open');
            // 先让面板可见拿到布局，再对齐到当前值（隐藏状态下滚动无效）
            var v = opt.value();
            requestAnimationFrame(function () {
                requestAnimationFrame(function () { apply(v); });
            });
            var okBtn = root.querySelector('[data-dtp="ok"]');
            if (okBtn) okBtn.focus();
        }
        function commit() {
            var dateStr = state.y + '-' + pad2(state.mo) + '-' + pad2(state.d);
            var timeStr = pad2(state.h) + ':' + pad2(state.mi);
            close();
            if (opt.onOk) opt.onOk(dateStr, hasTime ? timeStr : '');
        }

        root.addEventListener('click', function (e) {
            var act = e.target.getAttribute && e.target.getAttribute('data-dtp');
            if (!act) return;
            if (act === 'mask' || act === 'cancel') { close(); return; }
            if (act === 'today') {
                var now = new Date();
                apply({
                    y: now.getFullYear(), mo: now.getMonth() + 1, d: now.getDate(),
                    h: state.h, mi: state.mi
                });
                return;
            }
            if (act === 'ok') commit();
        });
        root.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); close(); }
        });

        return { open: open, close: close };
    }

    /* ---------- 加油表单：加油金额（自动）/ 实付金额 / 升数 / 单价 ---------- */
    var form = document.getElementById('fuel-form');
    if (form) {
        var liters = document.getElementById('f-liters');
        var price = document.getElementById('f-price');
        var amount = document.getElementById('f-amount');
        var paid = document.getElementById('f-paid');
        var odo = document.getElementById('f-odo');
        var lastOdo = parseFloat(String(form.getAttribute('data-last-odo') || '').replace(/,/g, ''));
        var preview = document.getElementById('calc-preview');
        var distHint = document.getElementById('dist-hint');

        /* ---------- 加油时间：一个框显示「年月日 时:分」，点开是五列滚筒 ---------- */
        var whenBox = document.getElementById('when-box');
        var whenText = document.getElementById('when-text');
        var dateEl = document.getElementById('f-date');
        var rtimeEl = document.getElementById('f-rtime');

        var readDateTime = function () {
            var now = new Date();
            var dRaw = dateEl ? String(dateEl.value) : '';
            var tRaw = rtimeEl ? String(rtimeEl.value) : '';
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dRaw);
            var tm = /^(\d{1,2}):(\d{1,2})$/.exec(tRaw);
            return {
                y: m ? parseInt(m[1], 10) : now.getFullYear(),
                mo: m ? parseInt(m[2], 10) : now.getMonth() + 1,
                d: m ? parseInt(m[3], 10) : now.getDate(),
                h: tm ? Math.min(23, parseInt(tm[1], 10)) : now.getHours(),
                mi: tm ? Math.min(59, parseInt(tm[2], 10)) : now.getMinutes()
            };
        };

        if (whenBox) {
            var recPicker = buildDtPicker({
                mode: 'datetime',
                trigger: whenBox,
                value: readDateTime,
                onOk: function (dateStr, timeStr) {
                    if (dateEl) dateEl.value = dateStr;
                    if (rtimeEl) rtimeEl.value = timeStr;
                    if (whenText) whenText.textContent = dateStr + ' ' + timeStr;
                }
            });
            whenBox.addEventListener('click', function () { recPicker.open(); });
        }
        // 两个字段都是“手动改过就由它主导”，另一边跟着算
        var amountEdited = false;
        var litersEdited = false;

        // 「加油 / 充电 / 保养 / 其他费用」四种模式
        var kindAttr = form.getAttribute('data-kind');
        var kind = kindAttr === 'maintenance' ? 'maintenance'
            : (kindAttr === 'charge' ? 'charge'
                : (kindAttr === 'extra' ? 'extra' : 'fuel'));
        var fuelLabel = document.getElementById('f-fuel-label');
        var dateLabel = document.getElementById('f-date-label');
        var amountLabel = document.getElementById('f-amount-label');
        var calcLabel = document.getElementById('calc-label');
        var noteBox = document.getElementById('f-note');
        var stationInput = document.getElementById('f-station');
        var titleEl = document.getElementById('form-title');
        var subEl = document.getElementById('form-sub');
        var litLabel = document.getElementById('f-lit-label');
        var litUnit = document.getElementById('f-lit-unit');
        var priceLabel = document.getElementById('f-price-label');
        var priceUnit = document.getElementById('f-price-unit');
        var stationLabel = document.getElementById('f-station-label');
        var isFullBox = form.querySelector('input[name="is_full"]');
        var lowLightBox = form.querySelector('input[name="low_light"]');
        var lightRow = document.getElementById('f-field-light');
        var fieldBoxes = {
            lit: document.getElementById('f-field-lit'),
            price: document.getElementById('f-field-price'),
            paid: document.getElementById('f-field-paid'),
            full: document.getElementById('f-field-full'),
            station: document.getElementById('f-field-station')
        };

        var round2 = function (n) { return Math.round(n * 100) / 100; };
        var num = function (el) { var v = parseFloat(el && el.value); return isNaN(v) ? null : v; };

        var syncPreview = function () {
            if (preview) {
                if (kind === 'maintenance' || kind === 'extra') {
                    var amtM = num(amount);
                    var amtMLabel = kind === 'maintenance' ? '保养金额' : '金额';
                    preview.innerHTML = (amtM !== null && amtM > 0)
                        ? '¥<b>' + amtM.toFixed(2) + '</b><em>元</em>'
                        : '<span>填写' + amtMLabel + '</span>';
                } else if (kind === 'charge') {
                    var amtC = num(amount);
                    var kwh = num(liters);
                    var pk = num(price);
                    if (amtC === null && kwh !== null && pk !== null && kwh > 0 && pk > 0) amtC = round2(kwh * pk);
                    var payC = num(paid);
                    var useC = (payC !== null && payC >= 0 && amtC !== null) ? Math.min(payC, amtC) : amtC;
                    var offC = (amtC !== null && useC !== null) ? round2(amtC - useC) : 0;
                    if (offC < 0) offC = 0;
                    var perKwh = (pk !== null && pk > 0) ? pk.toFixed(2)
                        : ((useC !== null && useC > 0 && kwh !== null && kwh > 0) ? (useC / kwh).toFixed(2) : '');
                    if (useC === null) {
                        preview.innerHTML = '<span>填写度数或金额，另一边自动算</span>';
                    } else {
                        preview.innerHTML = '¥<b>' + useC.toFixed(2) + '</b><em>元</em>'
                            + (perKwh ? ' <em>· ' + perKwh + ' 元/kWh</em>' : '')
                            + (offC > 0 ? ' <em>· 优惠 ' + offC.toFixed(2) + ' 元</em>' : '');
                    }
                } else {
                    var amt = num(amount);
                    var pay = num(paid);
                    var lit = num(liters);
                    var p = num(price);
                    if (amt === null && lit !== null && p !== null && lit > 0 && p > 0) amt = round2(lit * p);
                    var usePaid = (pay !== null && pay >= 0 && amt !== null) ? Math.min(pay, amt) : amt;
                    var off = (amt !== null && usePaid !== null) ? round2(amt - usePaid) : 0;
                    if (off < 0) off = 0;
                    var perL = (p !== null && p > 0) ? p.toFixed(2)
                        : ((usePaid !== null && usePaid > 0 && lit !== null && lit > 0) ? (usePaid / lit).toFixed(2) : '');
                    if (usePaid === null) {
                        preview.innerHTML = '<span>填写升数或金额，另一边自动算</span>';
                    } else {
                        preview.innerHTML = '¥<b>' + usePaid.toFixed(2) + '</b><em>元</em>'
                            + (perL ? ' <em>· ' + perL + ' 元/升</em>' : '')
                            + (off > 0 ? ' <em>· 优惠 ' + off.toFixed(2) + ' 元</em>' : '');
                    }
                }
            }

            if (distHint && !isNaN(lastOdo)) {
                var cur = num(odo);
                if (cur !== null && cur > lastOdo) {
                    distHint.innerHTML = '距上次记录行驶 <b>' + Math.round(cur - lastOdo).toLocaleString('zh-CN') + '</b> 公里';
                } else {
                    distHint.innerHTML = '上次里程表读数 <b>' + Math.round(lastOdo).toLocaleString('zh-CN') + '</b> 公里';
                }
            }
        };

        // 加油量 ↔ 加油金额 双向联动：
        //   填升数 → 按单价算金额；填金额（例如“加 200”）→ 按单价反算升数。
        //   单价变了，保住最后手动填的那一侧，另一边跟着重算。
        var recalcPair = function (source) {
            var lit = num(liters), p = num(price), a = num(amount);

            if (p !== null && p > 0) {
                if (amountEdited && !litersEdited && a !== null && a > 0) {
                    liters.value = round2(a / p);
                    if (liters) litersEdited = false;
                } else if (!amountEdited && source !== 'amount' && lit !== null && lit > 0) {
                    amount.value = round2(lit * p);
                }
            } else if (litersEdited) {
                // 单价空着但填了升数和实付时，用实付反推单价
                var pay0 = num(paid);
                if (pay0 !== null && pay0 > 0 && lit !== null && lit > 0) price.value = round2(pay0 / lit);
            }
            syncPreview();
        };
        var calcAmount = function () { recalcPair(); };

        if (liters) liters.addEventListener('input', function () {
            litersEdited = String(liters.value).trim() !== '';
            amountEdited = false;
            recalcPair('liters');
        });
        if (price) price.addEventListener('input', function () { recalcPair('price'); });
        if (amount) amount.addEventListener('input', function () {
            amountEdited = String(amount.value).trim() !== '';
            litersEdited = false;
            recalcPair('amount');
        });
        if (paid) paid.addEventListener('input', syncPreview);
        if (odo) odo.addEventListener('input', syncPreview);
        syncPreview();

        /* ---------- 单价：今日油价自动填入 ---------- */
        var fuelSel = document.getElementById('f-fuel');
        var priceHint = document.getElementById('price-hint');
        var priceTouched = !!(price && String(price.value).trim() !== '');
        var priceBusy = false;
        if (price) price.addEventListener('input', function () { priceTouched = String(price.value).trim() !== ''; });

        var setPriceHint = function (text, cls, withRefresh) {
            if (!priceHint) return;
            priceHint.className = 'hint' + (cls ? ' ' + cls : '');
            priceHint.innerHTML = text
                + (withRefresh === false ? '' : ' <a href="javascript:;" class="hint-refresh" role="button" data-price-refresh="1" aria-label="刷新单价" title="重新获取最新油价">刷新</a>');
        };

        var loadPrice = function (force, forceFill) {
            if (!fuelSel || !price) return Promise.resolve();
            var fuel = fuelSel.value;
            priceBusy = true;
            setPriceHint(force ? '正在刷新最新油价…' : '正在获取今日油价…', '', false);
            return fetch('api.php?type=oil_price&fuel=' + encodeURIComponent(fuel) + (force ? '&force=1' : ''), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.ok) {
                        setPriceHint((d && d.message) || '没取到今日油价，手动填一下吧', 'warn');
                        return;
                    }
                    if (d.price === null || d.price === undefined) {
                        setPriceHint('油价数据获取失败「' + fuel + '」，手动填', 'warn');
                        return;
                    }
                    if (!priceTouched || forceFill) {
                        if (forceFill) priceTouched = false;
                        price.value = Number(d.price).toFixed(2);
                        if (typeof calcAmount === 'function') calcAmount();
                    }
                    var extra = [];
                    if (d.stale) extra.push('暂未取到新价，先用缓存');
                    if (d.note) extra.push(d.note);
                    if (d.updated) extra.push(d.updated.slice(5) + ' 刷新');
                    setPriceHint('浙江今日 ' + fuel + ' 官方价 <b>' + Number(d.price).toFixed(2) + '</b> 元/升'
                        + (extra.length ? '（' + extra.join('，') + '）' : '')
                        + '，实际有差直接改');
                })
                .catch(function () { setPriceHint('没取到今日油价，手动填一下吧', 'warn'); })
                .then(function () { priceBusy = false; });
        };

        // 点「刷新」只重新拉取油价、更新单价和提示，页面不重载
        if (priceHint) {
            priceHint.addEventListener('click', function (e) {
                var t = e.target && e.target.closest ? e.target.closest('[data-price-refresh]') : null;
                if (!t) return;
                e.preventDefault();
                if (priceBusy) return;
                loadPrice(true, true);
            });
        }

        /* ---------- 加油 / 充电 / 保养 / 其他费用 模式切换 ---------- */
        var odoField = document.getElementById('f-field-odo');
        var applyKind = function (mode) {
            var maint = mode === 'maintenance';
            var charge = mode === 'charge';
            var extra = mode === 'extra';
            kind = maint ? 'maintenance' : (charge ? 'charge' : (extra ? 'extra' : 'fuel'));
            form.setAttribute('data-kind', kind);

            var noLit = maint || extra;
            if (fieldBoxes.lit && liters) {
                fieldBoxes.lit.classList.toggle('field-off', noLit);
                liters.disabled = noLit;
                liters.required = !noLit;
            }
            if (fieldBoxes.price && price) {
                fieldBoxes.price.classList.toggle('field-off', noLit);
                price.disabled = noLit;
            }
            if (fieldBoxes.paid && paid) {
                fieldBoxes.paid.classList.toggle('field-off', noLit);
                paid.disabled = noLit;
            }
            if (fieldBoxes.full && isFullBox) {
                fieldBoxes.full.classList.toggle('field-off', maint || charge || extra);
                isFullBox.disabled = maint || charge || extra;
            }
            // 油量警告灯：只对加油有意义
            if (lightRow) lightRow.hidden = maint || charge || extra;
            if (lowLightBox) lowLightBox.disabled = maint || charge || extra;
            // 里程：其他费用不记里程
            if (odoField) odoField.classList.toggle('field-off', extra);
            if (odo) odo.required = !extra;
            if (fieldBoxes.station) {
                fieldBoxes.station.classList.toggle('field-off', maint);
                if (stationInput) stationInput.disabled = maint;
            }

            // 充电：用历史充电站；加油：用常用加油站 + 查站
            var chipsFuel = document.getElementById('station-chips');
            var chipsChargeEl = document.getElementById('charge-chips');
            var placeRowEl = document.getElementById('f-place-row');
            if (chipsFuel) chipsFuel.hidden = charge || maint || extra || !chipsFuel.children.length;
            if (chipsChargeEl) chipsChargeEl.hidden = !charge || !chipsChargeEl.children.length;
            if (placeRowEl) placeRowEl.hidden = charge || maint || extra;

            var kindWord = maint ? '保养' : (charge ? '充电' : (extra ? '其他费用' : '加油'));
            if (dateLabel) dateLabel.textContent = kindWord + '时间';
            if (fuelLabel) fuelLabel.textContent = (maint || charge || extra) ? '记录类型' : '油品';
            if (amountLabel) {
                amountLabel.innerHTML = maint ? '保养金额 <i>必填</i>'
                    : (charge ? '充电金额' : (extra ? kindWord + '金额 <i>必填</i>' : '加油金额'));
            }
            if (amount) amount.placeholder = maint ? '例如 机油机滤 380'
                : (charge ? '也可以直接填总花费'
                    : (extra ? '例如 15 停车费 / 30 高速费 / 200 罚款' : '也可以直接填 200 / 300'));

            if (noteBox) noteBox.placeholder = maint ? '保养项目、机油型号、下次保养里程…'
                : (charge ? '充电桩功率、电量、优惠券…'
                    : (extra ? '停车位置、高速通行、违章原因、罚单编号…' : '路况、加油站活动、油价变化…'));
            if (calcLabel) calcLabel.textContent = maint ? '本次保养花费'
                : (charge ? '本次充电花费' : (extra ? '本次花费' : '本次实付'));

            if (litLabel) litLabel.textContent = charge ? '充电量' : '加油量';
            if (litUnit) litUnit.textContent = charge ? 'kWh' : '升';
            if (liters) liters.placeholder = charge ? '例如 42.5' : '例如 38.6';
            if (priceLabel) priceLabel.textContent = charge ? '电价' : '单价';
            if (priceUnit) priceUnit.textContent = charge ? '元/kWh' : '元/升';
            if (price) price.placeholder = charge ? '例如 1.20' : '例如 7.68';
            if (stationLabel) stationLabel.textContent = charge ? '充电站' : (extra ? '地点 / 场所' : '加油站');
            if (stationInput) stationInput.placeholder = charge ? '例如 特来电 · 城西广场'
                : (extra ? '例如 万象城车库 / 高速收费站 / 人民路违停' : '例如 中石化 · 环城西路站');
            if (priceHint && (maint || charge || extra)) {
                priceHint.className = 'hint';
                var bat = (document.getElementById('fuel-form') || {}).dataset;
                var batKwh = bat && bat.battery ? bat.battery : '';
                priceHint.innerHTML = charge
                    ? ('按充电桩实际电价填，例如 1.20 元/kWh' + (batKwh ? '（这车电池约 ' + batKwh + ' kWh）' : ''))
                    : '';
            }

            var key = maint ? 'data-maint' : (charge ? 'data-charge' : (extra ? 'data-extra' : 'data-fuel'));
            if (titleEl) {
                var t = titleEl.getAttribute(key);
                if (t) {
                    titleEl.textContent = t;
                    document.title = t + ' · 小熊油耗';
                }
            }
            if (subEl) {
                var s = subEl.getAttribute(key);
                if (s) subEl.textContent = s;
            }

            syncPreview();
        };

        // 两态问句（已跳枪/未跳枪、油灯亮/没有亮）：点按钮写回 hidden input
        form.addEventListener('click', function (e) {
            var btn = e.target.closest ? e.target.closest('.opt') : null;
            if (!btn || btn.disabled || !form.contains(btn)) return;
            var name = btn.getAttribute('data-toggle');
            var box = form.querySelector('input[name="' + name + '"]');
            if (!box) return;
            box.value = btn.getAttribute('data-val');
            var group = btn.parentNode;
            Array.prototype.forEach.call(group.querySelectorAll('.opt'), function (b) {
                b.classList.toggle('is-on', b === btn);
            });
        });

        // 进入页面时：新记录且单价为空 → 自动填
        applyKind(kind);
        if (kind === 'fuel') {
            if (!priceTouched) loadPrice(false);
            else setPriceHint('已按你填的单价，改动后不会被覆盖');
        }

        if (fuelSel) fuelSel.addEventListener('change', function () {
            var mode = fuelSel.value === '保养' ? 'maintenance'
                : (fuelSel.value === '充电' ? 'charge'
                    : ((fuelSel.value === '其他费用' || fuelSel.value === '停车&违章') ? 'extra' : 'fuel'));
            applyKind(mode);
            if (mode !== 'fuel') return;
            if (!priceTouched) { price.value = ''; loadPrice(false); }
            else setPriceHint('油品已经改过，单价请按实际确认');
        });

        /* ---------- 加油站：常用站 + 按地名查站 ---------- */
        var station = document.getElementById('f-station');
        var chipsBox = document.getElementById('station-chips');
        var geoHint = document.getElementById('geo-hint');

        var setGeoHint = function (text, cls) {
            if (!geoHint) return;
            geoHint.hidden = !text;
            geoHint.className = 'hint' + (cls ? ' ' + cls : '');
            geoHint.innerHTML = text;
        };

        var fillStation = function (name) {
            if (!station || !name) return;
            station.value = name;
            station.dispatchEvent(new Event('input', { bubbles: true }));
            var allChips = document.querySelectorAll('#station-chips .chip, #charge-chips .chip');
            Array.prototype.forEach.call(allChips, function (c) {
                c.classList.toggle('is-on', c.getAttribute('data-station') === name);
            });
        };

        Array.prototype.forEach.call(document.querySelectorAll('#station-chips, #charge-chips'), function (box) {
            box.addEventListener('click', function (e) {
                var chip = e.target.closest ? e.target.closest('.chip') : null;
                if (chip) fillStation(chip.getAttribute('data-station'));
            });
        });
        if (station) {
            station.addEventListener('input', function () {
                var allChips = document.querySelectorAll('#station-chips .chip, #charge-chips .chip');
                Array.prototype.forEach.call(allChips, function (c) {
                    c.classList.toggle('is-on', c.getAttribute('data-station') === station.value.trim());
                });
            });
        }

        var renderStations = function (list) {
            if (!chipsBox) return;
            var html = '';
            list.forEach(function (it) {
                var name = it.name || it;
                var dist = it.dist ? '<em>' + (it.dist < 1000 ? it.dist + ' 米' : (it.dist / 1000).toFixed(1) + ' 公里') + '</em>' : '';
                html += '<button type="button" class="chip" data-station="' +
                    String(name).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;') + '">' +
                    String(name).replace(/&/g, '&amp;').replace(/</g, '&lt;') + dist + '</button>';
            });
            chipsBox.innerHTML = html;
            chipsBox.hidden = !list.length;
        };

        var placeInput = document.getElementById('f-place');
        var placeBtn = document.getElementById('btn-place');
        var searchByPlace = function () {
            var q = placeInput ? placeInput.value.trim() : '';
            if (!q) { setGeoHint('先填个地名，比如「温岭市城东街道」，再点查站', 'warn'); return; }
            setGeoHint('正在按「' + q + '」找 3 公里内的加油站…');
            fetch('api.php?type=station_by_place&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.ok) {
                        setGeoHint((d && d.message) || '按地名查站失败，手动填一下吧', 'warn');
                        return;
                    }
                    if (!d.stations || !d.stations.length) {
                        setGeoHint('「' + q + '」附近 3 公里没查到加油站，换个地名或手动填', 'warn');
                        return;
                    }
                    renderStations(d.stations);
                    var nearest = d.stations[0];
                    if (station && station.value.trim() === '') fillStation(nearest.name);
                    var distText = nearest.dist < 1000 ? nearest.dist + ' 米' : (nearest.dist / 1000).toFixed(1) + ' 公里';
                    setGeoHint('已按「' + q + '」查到，最近是「' + nearest.name + '」约 ' + distText + '，点选其他或手动改');
                })
                .catch(function () { setGeoHint('按地名查站失败，手动填一下吧', 'warn'); });
        };

        if (placeBtn) placeBtn.addEventListener('click', searchByPlace);
        if (placeInput) placeInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); searchByPlace(); }
        });

    }

    /* ---------- 图表 ---------- */
    var charts = document.querySelectorAll('[data-chart]');
    if (charts.length && window.echarts) {
        var buildCharts = function () {
        var dark = isDarkTheme();

        var palette = dark ? {
            green: '#3ecf9a',
            deep: '#6fe0b5',
            amber: '#e6a94f',
            ink: '#e8f1ec',
            muted: '#93a69c',
            grid: 'rgba(255,255,255,.08)'
        } : {
            green: '#0f9f6e',
            deep: '#0b7c55',
            amber: '#c9770b',
            ink: '#14231c',
            muted: '#7f8f86',
            grid: '#eef3ef'
        };

        var spotColor = dark ? '#16211c' : '#fff';
        var areaTop = dark ? 'rgba(62,207,154,.24)' : 'rgba(15,159,110,.26)';
        var areaTop2 = dark ? 'rgba(111,224,181,.18)' : 'rgba(11,124,85,.16)';
        var barTop = dark ? '#3ecf9a' : '#17b57d';
        var barBottom = dark ? '#1b8261' : '#0b7c55';

        var axisCommon = {
            axisLine: { lineStyle: { color: dark ? 'rgba(255,255,255,.14)' : '#e1e9e3' } },
            axisTick: { show: false },
            axisLabel: { color: palette.muted, fontSize: 10, margin: 10 },
            splitLine: { lineStyle: { color: palette.grid, type: 'dashed' } }
        };

        var ax = function (opts) { return Object.assign({}, axisCommon, opts || {}); };

        var tooltipStyle = {
            backgroundColor: 'rgba(20,35,28,.94)',
            borderWidth: 0,
            padding: [8, 11],
            textStyle: { color: '#f3fff8', fontSize: 12 },
            extraCssText: 'border-radius:10px;box-shadow:0 8px 20px -10px rgba(0,0,0,.4)'
        };

        var fmt = function (n, d) {
            if (n === null || n === undefined || isNaN(n)) return '—';
            return Number(n).toFixed(d === undefined ? 2 : d);
        };

        charts.forEach(function (el) {
            var type = el.getAttribute('data-chart');
            var car = el.getAttribute('data-car') || '0';
            var inst = window.echarts.init(el, null, { renderer: 'canvas' });
            inst.showLoading({ text: '', maskColor: 'rgba(0,0,0,0)', spinnerRadius: 8, lineWidth: 2, color: palette.green });

            var url = 'api.php?type=' + encodeURIComponent(type) + '&car=' + encodeURIComponent(car);
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    inst.hideLoading();
                    if (!data || data.ok !== true) { return; }
                    if (type === 'trend') { renderTrend(inst, data); }
                    if (type === 'monthly') { renderMonthly(inst, data); }
                    if (type === 'price') { renderPrice(inst, data); }
                })
                .catch(function () { inst.hideLoading(); });
        });

        function renderTrend(inst, data) {
            var points = data.points || [];
            var labels = points.map(function (p) { return p.date.slice(5); });
            var values = points.map(function (p) { return p.cons ? Math.round(p.cons * 100) / 100 : null; });
            var avg = data.avg || 0;
            inst.setOption({
                animationDuration: reduceMotion ? 0 : 600,
                grid: { left: 2, right: 14, top: 14, bottom: 2, containLabel: true },
                tooltip: Object.assign({
                    trigger: 'axis',
                    formatter: function (items) {
                        var p = points[items[0].dataIndex] || {};
                        return '<b>' + (p.date || '') + '</b><br/>油耗 ' + fmt(values[items[0].dataIndex]) + ' 升/百公里<br/>' +
                            '加油 ' + fmt(p.liters, 2) + ' 升 · ' + fmt(p.amount, 2) + ' 元';
                    }
                }, tooltipStyle),
                xAxis: ax({ type: 'category', data: labels, boundaryGap: false }),
                yAxis: ax({ type: 'value', scale: true, axisLabel: { color: palette.muted, fontSize: 10 } }),
                series: [{
                    type: 'line',
                    data: values,
                    smooth: 0.35,
                    symbol: 'circle',
                    symbolSize: 6,
                    showSymbol: values.length <= 18,
                    connectNulls: true,
                    lineStyle: { width: 2.4, color: palette.green },
                    itemStyle: { color: palette.green, borderColor: spotColor, borderWidth: 1.5 },
                    areaStyle: {
                        color: new window.echarts.graphic.LinearGradient(0, 0, 0, 1, [
                            { offset: 0, color: areaTop },
                            { offset: 1, color: dark ? 'rgba(62,207,154,0)' : 'rgba(15,159,110,0)' }
                        ])
                    },
                    markLine: avg > 0 ? {
                        silent: true,
                        symbol: 'none',
                        lineStyle: { color: dark ? 'rgba(230,169,79,.5)' : 'rgba(201,119,11,.55)', type: 'dashed', width: 1 },
                        label: { formatter: '平均 ' + fmt(avg), color: palette.amber, fontSize: 10, position: 'insideEndTop' },
                        data: [{ yAxis: Math.round(avg * 100) / 100 }]
                    } : undefined
                }]
            }, true);
        }

        function renderMonthly(inst, data) {
            var months = data.months || [];
            var labels = months.map(function (m) { return m.month.slice(2).replace('-', '/'); });
            var amounts = months.map(function (m) { return Math.round(m.amount * 100) / 100; });
            var cons = months.map(function (m) { return m.avg_cons ? Math.round(m.avg_cons * 100) / 100 : null; });
            inst.setOption({
                animationDuration: reduceMotion ? 0 : 600,
                grid: { left: 2, right: 8, top: 34, bottom: 2, containLabel: true },
                tooltip: Object.assign({
                    trigger: 'axis',
                    formatter: function (items) {
                        var m = months[items[0].dataIndex] || {};
                        return '<b>' + (m.month || '') + '</b><br/>油费 ' + fmt(m.amount) + ' 元<br/>加油 ' + fmt(m.liters, 1) +
                            ' 升<br/>里程 ' + Math.round(m.km || 0) + ' 公里<br/>油耗 ' + (m.avg_cons ? fmt(m.avg_cons) + ' 升/百公里' : '—');
                    }
                }, tooltipStyle),
                xAxis: ax({ type: 'category', data: labels }),
                yAxis: ax({ type: 'value', axisLabel: { color: palette.muted, fontSize: 10, formatter: function (v) { return v >= 1000 ? (v / 1000) + 'k' : v; } } }),
                series: [
                    {
                        name: '油费',
                        type: 'bar',
                        data: amounts,
                        barMaxWidth: 24,
                        itemStyle: {
                            borderRadius: [5, 5, 0, 0],
                            color: new window.echarts.graphic.LinearGradient(0, 0, 0, 1, [
                                { offset: 0, color: barTop },
                                { offset: 1, color: barBottom }
                            ])
                        },
                        label: { show: true, position: 'top', color: palette.deep, fontSize: 10, formatter: function (p) { return Math.round(p.value); } }
                    }
                ]
            }, true);
        }

        function renderPrice(inst, data) {
            var points = data.points || [];
            inst.setOption({
                animationDuration: reduceMotion ? 0 : 600,
                grid: { left: 2, right: 14, top: 14, bottom: 2, containLabel: true },
                tooltip: Object.assign({
                    trigger: 'axis',
                    formatter: function (items) {
                        var p = points[items[0].dataIndex] || {};
                        return '<b>' + (p.date || '') + '</b><br/>' + fmt(p.price, 2) + ' 元/升';
                    }
                }, tooltipStyle),
                xAxis: ax({ type: 'category', data: points.map(function (p) { return p.date.slice(5); }), boundaryGap: false }),
                yAxis: ax({ type: 'value', scale: true }),
                series: [{
                    type: 'line',
                    data: points.map(function (p) { return p.price ? Math.round(p.price * 100) / 100 : null; }),
                    smooth: 0.3,
                    step: false,
                    symbolSize: 5,
                    lineStyle: { width: 2, color: palette.deep },
                    itemStyle: { color: palette.deep },
                    areaStyle: {
                        color: new window.echarts.graphic.LinearGradient(0, 0, 0, 1, [
                            { offset: 0, color: areaTop2 },
                            { offset: 1, color: dark ? 'rgba(111,224,181,0)' : 'rgba(11,124,85,0)' }
                        ])
                    }
                }]
            }, true);
        }
        };   /* end buildCharts */

        buildCharts();

        window.addEventListener('resize', function () {
            charts.forEach(function (el) {
                var inst = window.echarts.getInstanceByDom(el);
                if (inst) inst.resize();
            });
        });

        // 切换主题后重建图表，让配色跟着变
        window.addEventListener('themechange', function () {
            charts.forEach(function (el) {
                var inst = window.echarts.getInstanceByDom(el);
                if (inst) { inst.dispose(); }
            });
            buildCharts();
        });
    }
    /* ---------- 收入表单：同样用一个框选「年月日 时:分」 ---------- */
    var iwhenBox = document.getElementById('i-when-box');
    if (iwhenBox) {
        var iwhenText = document.getElementById('i-when-text');
        var iDate = document.getElementById('i-date');
        var iTime = document.getElementById('i-rtime');
        var iPicker = buildDtPicker({
            mode: 'datetime',
            trigger: iwhenBox,
            value: function () {
                var now = new Date();
                var dRaw = iDate ? String(iDate.value) : '';
                var tRaw = iTime ? String(iTime.value) : '';
                var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dRaw);
                var tm = /^(\d{1,2}):(\d{1,2})$/.exec(tRaw);
                return {
                    y: m ? parseInt(m[1], 10) : now.getFullYear(),
                    mo: m ? parseInt(m[2], 10) : now.getMonth() + 1,
                    d: m ? parseInt(m[3], 10) : now.getDate(),
                    h: tm ? Math.min(23, parseInt(tm[1], 10)) : now.getHours(),
                    mi: tm ? Math.min(59, parseInt(tm[2], 10)) : now.getMinutes()
                };
            },
            onOk: function (dateStr, timeStr) {
                if (iDate) iDate.value = dateStr;
                if (iTime) iTime.value = timeStr;
                if (iwhenText) iwhenText.textContent = dateStr + ' ' + timeStr;
            }
        });
        iwhenBox.addEventListener('click', function () { iPicker.open(); });
    }

    /* ---------- 动效兜底：系统开了「减少动态效果」时浏览器会直接停掉 CSS animation ---------- */
    (function motionFallback() {
        if (!reduceMotion) return;
        var ring = document.querySelector('.hero-ring i');
        var knob = document.querySelector('.scale-track i');
        if (!ring && !knob) return;
        var RING_MS = 5500;
        var KNOB_MS = 2800;
        var spin = 0, phase = 0, last = 0;
        var step = function (ts) {
            if (!last) last = ts;
            var dt = ts - last;
            last = ts;
            if (dt > 500) dt = 500;   // 切回标签页别一下跳太远
            if (ring) {
                spin = (spin + dt / RING_MS * 360) % 360;
                ring.style.transform = 'translate(-50%,-50%) rotate(' + spin.toFixed(2) + 'deg)';
            }
            if (knob) {
                phase = (phase + dt / KNOB_MS) % 1;
                var k = (1 - Math.cos(phase * Math.PI * 2)) / 2;   // 0..1 一呼一吸
                var dark = isDarkTheme();
                knob.style.transform = 'translateY(-50%) scale(' + (1 + (dark ? 0.07 : 0.06) * k).toFixed(3) + ')';
                knob.style.boxShadow = dark
                    ? '0 0 0 ' + (2 + 0.5 * k).toFixed(2) + 'px rgba(255,255,255,' + (0.38 + 0.17 * k).toFixed(2) + '), 0 0 ' + (11 + 5 * k).toFixed(1) + 'px rgba(200,255,240,' + (0.62 + 0.3 * k).toFixed(2) + '), 0 2px 8px rgba(0,0,0,.38)'
                    : '0 0 0 ' + (2 + 0.5 * k).toFixed(2) + 'px rgba(255,255,255,' + (0.32 + 0.16 * k).toFixed(2) + '), 0 0 ' + (8 + 5 * k).toFixed(1) + 'px rgba(180,255,232,' + (0.55 + 0.33 * k).toFixed(2) + '), 0 2px 8px rgba(0,0,0,.26)';
                knob.style.setProperty('--knob-halo-o', ((dark ? 0.55 : 0.5) + (dark ? 0.3 : 0.32) * k).toFixed(2));
                knob.style.setProperty('--knob-halo-s', (1 + (dark ? 0.14 : 0.12) * k).toFixed(3));
            }
            window.requestAnimationFrame(step);
        };
        window.requestAnimationFrame(step);
    })();

})();
