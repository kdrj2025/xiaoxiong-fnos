<?php
/**
 * 小熊油耗 · 可复用片段
 */
if (!defined('APP_BOOT')) {
    http_response_code(404);
    exit('Not Found');
}

function log_item(array $r, $cons, bool $editable = true, array $postExtra = []): string
{
    $date = $r['rdate'];
    $isMaint = record_is_maint($r);
    $isCharge = record_is_charge($r);
    $isExtra = record_is_extra($r);
    $extraW = extra_label($r);
    $isFull = (int)$r['is_full'] === 1;
    $price = (float)$r['price'] > 0 ? (float)$r['price'] : ((float)$r['liters'] > 0 ? (float)$r['amount'] / (float)$r['liters'] : 0);
    $station = trim((string)$r['station']);
    $note = trim((string)$r['note']);
    $kindWord = $isMaint ? '保养' : ($isCharge ? '充电' : ($isExtra ? $extraW : '加油'));
    // 副行拆成 span，手机上可隐藏加油站/备注，避免被挤成省略号
    $segs = [];
    if (!$isExtra && (float)$r['odo'] > 0) {
        $segs[] = '<span class="mi">' . nfmt($r['odo'], 0) . ' 公里</span>';
    }
    if (!$isMaint && !$isCharge && !$isExtra && !empty($r['low_light'])) $segs[] = '<span class="mi">油灯亮</span>';
    if (!$isMaint && !$isExtra) {
        if ($price > 0) $segs[] = '<span class="mi">' . slim($price, 2) . ($isCharge ? ' 元/kWh' : ' 元/升') . '</span>';
    }
    if ($station !== '') $segs[] = '<span class="mi opt">' . h($station) . '</span>';
    if ($note !== '') $segs[] = '<span class="mi opt">' . h($note) . '</span>';
    $subHtml = implode('<span class="mi-sep"> · </span>', $segs);
    $carId = (int)$r['car_id'];

    ob_start();
    ?>
    <div class="logitem<?= $isMaint ? ' is-maint' : ($isCharge ? ' is-charge' : ($isExtra ? ' is-extra' : '')) ?>">
        <div class="log-date">
            <b><?= h(substr($date, 5)) ?></b>
            <span class="log-wd"><?= h(substr($date, 0, 4)) ?> · <?= h(weekday_cn($date)) ?></span>
            <?php if (!empty($r['rtime'])): ?><span class="log-time"><?= h($r['rtime']) ?></span><?php endif; ?>
        </div>
        <div class="log-main">
            <div class="log-head">
                <?php if ($isMaint): ?>
                    <span class="tag-maint">保养</span>
                    <span class="yuan">¥<?= money($r['amount']) ?></span>
                <?php elseif ($isCharge): ?>
                    <span class="tag-charge">充电</span>
                    <span class="liters"><?= slim($r['liters'], 2) ?></span><span class="u">kWh</span>
                    <?php $disc = (float)($r['discount'] ?? 0); $paid = max(0, (float)$r['amount'] - $disc); ?>
                    <?php if ($disc > 0.005): ?>
                        <span class="yuan has-off"><s>¥<?= money($r['amount']) ?></s><em>−¥<?= money($disc) ?>=</em><b>¥<?= money($paid) ?></b></span>
                    <?php else: ?>
                        <span class="yuan">¥<?= money($r['amount']) ?></span>
                    <?php endif; ?>
                <?php elseif ($isExtra): ?>
                    <span class="tag-extra"><?= h($extraW) ?></span>
                    <span class="yuan">¥<?= money($r['amount']) ?></span>
                <?php else: ?>
                    <span class="liters"><?= slim($r['liters'], 2) ?></span><span class="u">升</span>
                    <?php $disc = (float)($r['discount'] ?? 0); $paid = max(0, (float)$r['amount'] - $disc); ?>
                    <?php if ($disc > 0.005): ?>
                        <span class="yuan has-off"><s>¥<?= money($r['amount']) ?></s><em>−¥<?= money($disc) ?>=</em><b>¥<?= money($paid) ?></b></span>
                    <?php else: ?>
                        <span class="yuan">¥<?= money($r['amount']) ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <div class="log-sub"><?= $subHtml ?></div>
        </div>
        <div class="log-cons">
            <?php if ($isMaint || $isExtra): ?>
                <b class="na">—</b><small>不计油耗</small>
            <?php elseif ($isCharge): ?>
                <b class="na">—</b><small>不计油耗</small>
            <?php elseif ($cons !== null): ?>
                <b><?= nfmt($cons, 2) ?></b><small>升/百公里</small>
            <?php else: ?>
                <b class="na">—</b><small><?= $isFull ? '待累计' : '未加满' ?></small>
            <?php endif; ?>
        </div>
        <?php if ($editable): ?>
        <div class="log-act">
            <a class="iconbtn" href="record.php?car=<?= $carId ?>&id=<?= (int)$r['id'] ?>" title="编辑" aria-label="编辑"><?= icon('edit') ?></a>
            <form method="post" action="records.php" style="display:contents">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="car" value="<?= $carId ?>">
                <?php foreach ($postExtra as $pk => $pv): ?>
                    <?php if ($pv !== '' && $pv !== null): ?>
                        <input type="hidden" name="<?= h($pk) ?>" value="<?= h($pv) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <button class="iconbtn danger" type="submit" title="删除" aria-label="删除"
                        data-confirm="删除 <?= h($date) ?> 这条<?= $kindWord ?>记录？<?= $isMaint || $isCharge ? '' : '删除后油耗统计会重算。' ?>"><?= icon('trash') ?></button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

function log_list(array $records, array $intervals, int $limit = 0, bool $editable = true, array $postExtra = []): string
{
    $out = '';
    $n = 0;
    foreach ($records as $r) {
        if ($limit && $n >= $limit) break;
        $cons = $intervals[(int)$r['id']]['cons'] ?? null;
        $out .= log_item($r, $cons, $editable, $postExtra);
        $n++;
    }
    return $out;
}

/**
 * 通用分页条：$base 为页面地址，$pageKey 为页码参数名，$extra 为需要保留的查询参数。
 * 只有一页时返回空字符串。
 */
function pager(string $base, string $pageKey, int $page, int $total, int $perPage = 50, array $extra = [], string $unit = '条'): string
{
    $pages = (int)ceil($total / max(1, $perPage));
    if ($pages <= 1) return '';
    $page = max(1, min($page, $pages));

    $mk = function (int $p) use ($base, $pageKey, $extra): string {
        $params = $extra;
        $params[$pageKey] = $p;
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) unset($params[$k]);
        }
        $qs = http_build_query($params);
        return $base . ($qs !== '' ? '?' . $qs : '');
    };

    $left = max(1, $page - 2);
    $right = min($pages, $page + 2);
    $items = [];
    if ($left > 1) {
        $items[] = 1;
        if ($left > 2) $items[] = 0;   // 0 表示省略号
    }
    for ($i = $left; $i <= $right; $i++) $items[] = $i;
    if ($right < $pages) {
        if ($right < $pages - 1) $items[] = 0;
        $items[] = $pages;
    }

    ob_start();
    ?>
    <nav class="pager" aria-label="分页">
        <div class="pager-info">共 <b><?= (int)$total ?></b> <?= h($unit) ?> · 第 <?= $page ?>/<?= $pages ?> 页</div>
        <div class="pager-btns">
            <?php if ($page > 1): ?>
                <a class="pgbtn prev" href="<?= h($mk($page - 1)) ?>" rel="prev" aria-label="上一页"><?= icon('chev') ?><span>上一页</span></a>
            <?php else: ?>
                <span class="pgbtn prev is-off" aria-hidden="true"><?= icon('chev') ?><span>上一页</span></span>
            <?php endif; ?>
            <?php foreach ($items as $it): ?>
                <?php if ($it === 0): ?>
                    <span class="pgdot" aria-hidden="true">…</span>
                <?php elseif ($it === $page): ?>
                    <span class="pgbtn num is-on" aria-current="page"><?= $it ?></span>
                <?php else: ?>
                    <a class="pgbtn num" href="<?= h($mk($it)) ?>"><?= $it ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($page < $pages): ?>
                <a class="pgbtn next" href="<?= h($mk($page + 1)) ?>" rel="next" aria-label="下一页"><span>下一页</span><?= icon('chev') ?></a>
            <?php else: ?>
                <span class="pgbtn next is-off" aria-hidden="true"><span>下一页</span><?= icon('chev') ?></span>
            <?php endif; ?>
        </div>
    </nav>
    <?php
    return ob_get_clean();
}

function empty_art(): string
{
    return '<svg class="art" viewBox="0 0 120 120" fill="none" aria-hidden="true">
        <ellipse cx="60" cy="98" rx="38" ry="7" fill="#e8f1ea"/>
        <path d="M30 78V44a6 6 0 0 1 6-6h30a6 6 0 0 1 6 6v34" stroke="#cfe0d6" stroke-width="2.4" stroke-linejoin="round"/>
        <path d="M26 78h52" stroke="#cfe0d6" stroke-width="2.4" stroke-linecap="round"/>
        <path d="M38 54h22" stroke="#cfe0d6" stroke-width="2.4" stroke-linecap="round"/>
        <path d="M72 52l8 4.5a4 4 0 0 1 2 3.4v12a5 5 0 0 0 10 0" stroke="#cfe0d6" stroke-width="2.4" stroke-linecap="round"/>
        <path d="M58 60c0 0 9 10.6 9 16.6a9 9 0 0 1-18 0c0-6 9-16.6 9-16.6z" fill="#0f9f6e" fill-opacity=".18" stroke="#0f9f6e" stroke-width="2"/>
    </svg>';
}

function empty_state(string $title, string $desc, string $btn = '', string $href = ''): string
{
    ob_start();
    ?>
    <div class="empty">
        <?= empty_art() ?>
        <h3><?= h($title) ?></h3>
        <p><?= h($desc) ?></p>
        <?php if ($btn !== ''): ?>
            <a class="btn btn-primary" href="<?= h($href) ?>"><?= icon('plus') ?><?= h($btn) ?></a>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
