<?php
declare(strict_types=1);
/** Read-only report helpers: no wallet mutation, provider call or order execution. */
function report_filters(array $input): array
{
    $today = new DateTimeImmutable('today');
    $dates = [];
    foreach (['from' => $today->modify('-29 days')->format('Y-m-d'), 'to' => $today->format('Y-m-d')] as $key => $default) {
        $value = is_string($input[$key] ?? null) ? $input[$key] : $default;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $dates[$key] = $date && $date->format('Y-m-d') === $value ? $value : $default;
    }
    if ($dates['from'] > $dates['to']) [$dates['from'], $dates['to']] = [$dates['to'], $dates['from']];
    return $dates + ['status' => substr(is_string($input['status'] ?? null) ? $input['status'] : '', 0, 24),
        'q' => substr(trim(is_string($input['q'] ?? null) ? $input['q'] : ''), 0, 100),
        'page' => max(1, min(100000, (int) ($input['page'] ?? 1)))];
}
function report_where(array $f, string $alias, string $statusExpr, array $statuses, string $searchExpr): array
{
    $sql = "$alias.created_at >= ? AND $alias.created_at < ?";
    $args = [$f['from'], (new DateTimeImmutable($f['to']))->modify('+1 day')->format('Y-m-d')];
    if (in_array($f['status'], $statuses, true)) { $sql .= " AND $statusExpr = ?"; $args[] = $f['status']; }
    if ($f['q'] !== '') { $sql .= " AND $searchExpr LIKE ?"; $args[] = '%' . addcslashes($f['q'], '%_\\') . '%'; }
    return [$sql, $args];
}
function report_query(PDO $pdo, string $sql, array $args): array
{
    $s = $pdo->prepare($sql); $s->execute($args); return $s->fetchAll();
}
function report_badge(string $status): string
{
    $tone = in_array($status, ['CREDITED','SUCCESS','success'], true) ? 'good'
        : (in_array($status, ['FAILED','EXPIRED','REFUNDED','failed'], true) ? 'bad' : 'wait');
    return '<span class="ar-badge ar-' . $tone . '">' . admin_h($status) . '</span>';
}
function report_form(array $f, array $statuses, string $placeholder): void
{ ?>
<form class="ar-filters" method="get">
<label>From<input type="date" name="from" value="<?= admin_h($f['from']) ?>"></label>
<label>Through<input type="date" name="to" value="<?= admin_h($f['to']) ?>"></label>
<label>Status<select name="status"><option value="">All statuses</option><?php foreach ($statuses as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?> value="<?= admin_h($s) ?>"><?= admin_h($s) ?></option><?php endforeach ?></select></label>
<label class="ar-search">Search<input name="q" maxlength="100" value="<?= admin_h($f['q']) ?>" placeholder="<?= admin_h($placeholder) ?>"></label>
<button class="ar-button" type="submit">Apply filters</button>
</form>
<?php }
function report_pages(array $f, int $total): void
{
    $pages = max(1, (int) ceil($total / 50));
    echo '<nav class="ar-pages" aria-label="Report pages"><span>' . number_format($total) . ' records · Page ' . $f['page'] . ' of ' . $pages . '</span>';
    foreach (['Previous' => $f['page'] - 1, 'Next' => $f['page'] + 1] as $label => $page) {
        if ($page >= 1 && $page <= $pages) echo '<a class="ar-button" href="?' . admin_h(http_build_query(array_merge($f, ['page' => $page]))) . '">' . $label . '</a>';
    }
    echo '</nav>';
}
function report_card(string $title, string $value, string $sub = ''): void
{
    echo '<article class="ar-kpi"><span>' . admin_h($title) . '</span><strong>' . admin_h($value) . '</strong><small>' . admin_h($sub) . '</small></article>';
}
