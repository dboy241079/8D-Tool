<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_login();

$user = current_user();
$db = pdo();
[$locationSql, $locationParams] = location_scope_condition('c');

$status = trim((string)($_GET['status'] ?? 'open'));
$q = trim((string)($_GET['q'] ?? ''));
$allowedFilters = ['open', 'overdue', 'today', 'in_progress', 'done', 'all'];
if (!in_array($status, $allowedFilters, true)) {
    $status = 'open';
}

$countStmt = $db->prepare("SELECT
    SUM(CASE WHEN a.status IN ('open','in_progress') THEN 1 ELSE 0 END) AS open_count,
    SUM(CASE WHEN a.status IN ('open','in_progress') AND a.due_date IS NOT NULL AND a.due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_count,
    SUM(CASE WHEN a.status IN ('open','in_progress') AND a.due_date = CURDATE() THEN 1 ELSE 0 END) AS today_count,
    SUM(CASE WHEN a.status = 'done' THEN 1 ELSE 0 END) AS done_count
    FROM claim_actions a
    JOIN claims c ON c.id = a.claim_id
    WHERE a.responsible_user_id = ?" . $locationSql);
$countStmt->execute(array_merge([(int)$user['id']], $locationParams));
$counts = $countStmt->fetch() ?: [];
$openCount = (int)($counts['open_count'] ?? 0);
$overdueCount = (int)($counts['overdue_count'] ?? 0);
$todayCount = (int)($counts['today_count'] ?? 0);
$doneCount = (int)($counts['done_count'] ?? 0);

$signalStmt = $db->prepare("SELECT a.status, a.due_date, a.created_at
    FROM claim_actions a
    JOIN claims c ON c.id = a.claim_id
    WHERE a.responsible_user_id = ? AND a.status IN ('open','in_progress')" . $locationSql);
$signalStmt->execute(array_merge([(int)$user['id']], $locationParams));
$signalCounts = ['green' => 0, 'yellow' => 0, 'red' => 0];
foreach ($signalStmt->fetchAll() as $signalAction) {
    $level = action_traffic_level($signalAction);
    if (isset($signalCounts[$level])) {
        $signalCounts[$level]++;
    }
}

$sql = "SELECT
        a.*,
        r.read_at AS action_read_at,
        c.claim_number,
        c.short_description,
        c.partner_name,
        c.priority,
        c.status AS claim_status,
        c.standort_id,
        cs.title AS step_title,
        creator.name AS created_by_name
    FROM claim_actions a
    JOIN claims c ON c.id = a.claim_id
    LEFT JOIN claim_steps cs ON cs.claim_id = a.claim_id AND cs.step_key = a.step_key
    LEFT JOIN users creator ON creator.id = a.created_by
    LEFT JOIN claim_action_reads r ON r.action_id = a.id AND r.user_id = ?
    WHERE a.responsible_user_id = ?";
$params = array_merge([(int)$user['id'], (int)$user['id']], $locationParams);
$sql .= $locationSql;

if ($status === 'open') {
    $sql .= " AND a.status IN ('open','in_progress')";
} elseif ($status === 'overdue') {
    $sql .= " AND a.status IN ('open','in_progress') AND a.due_date IS NOT NULL AND a.due_date < CURDATE()";
} elseif ($status === 'today') {
    $sql .= " AND a.status IN ('open','in_progress') AND a.due_date = CURDATE()";
} elseif ($status === 'in_progress') {
    $sql .= " AND a.status = 'in_progress'";
} elseif ($status === 'done') {
    $sql .= " AND a.status = 'done'";
}

if ($q !== '') {
    $sql .= " AND (a.title LIKE ? OR a.description LIKE ? OR c.claim_number LIKE ? OR c.partner_name LIKE ? OR c.short_description LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$sql .= " ORDER BY
    CASE WHEN a.status = 'done' THEN 2 ELSE 0 END,
    CASE WHEN a.due_date IS NULL THEN 1 ELSE 0 END,
    a.due_date ASC,
    a.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$actions = $stmt->fetchAll();

$returnTo = 'my_actions.php?status=' . rawurlencode($status) . ($q !== '' ? '&q=' . rawurlencode($q) : '');

require __DIR__ . '/header.php';
?>
<style>
    .action-click-row {
        cursor: pointer;
    }

    .claim-open-link {
        text-decoration: none;
    }

    .claim-open-link:hover .claim-open-title {
        text-decoration: underline;
    }

    .action-btn-group {
        display: inline-flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: .35rem;
    }

    .action-read-row {
        background: transparent !important;
    }

    .action-read-row > * {
        background: transparent !important;
    }

    .action-read-row .claim-open-title {
        color: #334155;
    }
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Meine Maßnahmen</h1>
        <div class="text-muted">Alle Aufgaben, für die du als Verantwortlicher eingetragen bist<?= locations_enabled() ? ' · Standort: ' . e(selected_location()['name'] ?? 'Alle Standorte') : '' ?>.</div>
    </div>
    <a href="claims.php" class="btn btn-outline-primary">Zu den Reklamationen</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <a class="text-decoration-none" href="my_actions.php?status=open">
            <div class="card stat-card p-3 h-100 <?= $status === 'open' ? 'border-primary' : '' ?>">
                <div class="text-muted">Offen</div>
                <div class="value"><?= $openCount ?></div>
            </div>
        </a>
    </div>
    <div class="col-md-3">
        <a class="text-decoration-none" href="my_actions.php?status=overdue">
            <div class="card stat-card p-3 h-100 <?= $status === 'overdue' ? 'border-danger' : '' ?>">
                <div class="text-muted">Überfällig</div>
                <div class="value text-danger"><?= $overdueCount ?></div>
            </div>
        </a>
    </div>
    <div class="col-md-3">
        <a class="text-decoration-none" href="my_actions.php?status=today">
            <div class="card stat-card p-3 h-100 <?= $status === 'today' ? 'border-warning' : '' ?>">
                <div class="text-muted">Heute fällig</div>
                <div class="value text-warning"><?= $todayCount ?></div>
            </div>
        </a>
    </div>
    <div class="col-md-3">
        <a class="text-decoration-none" href="my_actions.php?status=done">
            <div class="card stat-card p-3 h-100 <?= $status === 'done' ? 'border-success' : '' ?>">
                <div class="text-muted">Erledigt</div>
                <div class="value text-success"><?= $doneCount ?></div>
            </div>
        </a>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
        <div>
            <div class="fw-bold">Ampel für offene Maßnahmen</div>
            <div class="small text-muted">Grün = innerhalb 5 Tage, Gelb = Tag 6–10, Rot = ab Tag 11 oder Frist überschritten.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-success">Grün: <?= (int)$signalCounts['green'] ?></span>
            <span class="badge bg-warning text-dark">Gelb: <?= (int)$signalCounts['yellow'] ?></span>
            <span class="badge bg-danger">Rot: <?= (int)$signalCounts['red'] ?></span>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form class="row g-2">
            <div class="col-md-7">
                <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Suche nach Maßnahme, Reklamation, Partner oder Problem">
            </div>
            <div class="col-md-3">
                <select class="form-select" name="status">
                    <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Offene Maßnahmen</option>
                    <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>Überfällig</option>
                    <option value="today" <?= $status === 'today' ? 'selected' : '' ?>>Heute fällig</option>
                    <option value="in_progress" <?= $status === 'in_progress' ? 'selected' : '' ?>>In Bearbeitung</option>
                    <option value="done" <?= $status === 'done' ? 'selected' : '' ?>>Erledigt</option>
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Alle</option>
                </select>
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-outline-primary">Filtern</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
        <span>Maßnahmenliste</span>
        <span class="badge bg-light text-dark"><?= count($actions) ?> Treffer</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>Frist</th>
                <th>Maßnahme</th>
                <th>Reklamation</th>
                <th>D-Schritt</th>
                <th>Status</th>
                <th class="text-end">Aktion</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($actions as $action): ?>
                <?php
                    $claimUrl = 'action_read_open.php?action_id=' . (int)$action['id'] . '&claim_id=' . (int)$action['claim_id'];
                    $isRead = !empty($action['action_read_at']);
                    $rowClass = $isRead ? '' : action_row_class($action);
                ?>
                <tr class="<?= e($rowClass) ?> action-click-row <?= $isRead ? 'action-read-row' : '' ?>" data-claim-url="<?= e($claimUrl) ?>">
                    <td class="text-nowrap">
                        <?= action_due_hint($action) ?>
                        <div class="mt-1">
                            <?php if ($isRead): ?>
                                <span class="badge bg-light text-dark border">Gelesen</span>
                            <?php else: ?>
                                <?= action_traffic_badge($action) ?>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <strong><?= e($action['title']) ?></strong>
                        <?php if ($action['description']): ?>
                            <div class="small text-muted"><?= e($action['description']) ?></div>
                        <?php endif; ?>
                        <div class="small text-muted mt-1">Angelegt von: <?= e($action['created_by_name'] ?? '-') ?> · Alter: <?= action_age_days($action) ?> Tage</div>
                    </td>
                    <td>
                        <a href="<?= e($claimUrl) ?>" class="claim-open-link">
                            <span class="fw-bold claim-open-title"><?= e($action['claim_number']) ?></span>
                            <span class="badge text-bg-light ms-1">Reklamation öffnen</span>
                        </a>
                        <div class="mt-1"><?= location_badge(isset($action['standort_id']) ? (int)$action['standort_id'] : null) ?></div>
                        <div class="small text-muted"><?= e($action['partner_name']) ?> · <?= e($action['short_description']) ?></div>
                        <div class="small mt-1">
                            Priorität: <?= e(priority_label($action['priority'])) ?> · Fallstatus: <?= status_badge($action['claim_status']) ?>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-secondary"><?= e($action['step_key']) ?></span>
                        <div class="small text-muted mt-1"><?= e($action['step_title'] ?? '') ?></div>
                    </td>
                    <td><?= status_badge($action['status']) ?></td>
                    <td class="text-end text-nowrap">
                        <div class="action-btn-group">
                            <a href="<?= e($claimUrl) ?>" class="btn btn-sm btn-outline-dark">Reklamation öffnen</a>

                            <?php if (can_edit()): ?>
                                <?php if ($action['status'] !== 'done'): ?>
                                    <form method="post" action="action_update.php" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="claim_id" value="<?= (int)$action['claim_id'] ?>">
                                        <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
                                        <input type="hidden" name="status" value="in_progress">
                                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                        <button class="btn btn-sm btn-outline-primary">In Arbeit</button>
                                    </form>
                                    <form method="post" action="action_update.php" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="claim_id" value="<?= (int)$action['claim_id'] ?>">
                                        <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
                                        <input type="hidden" name="status" value="done">
                                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                        <button class="btn btn-sm btn-success">Erledigt</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" action="action_update.php" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="claim_id" value="<?= (int)$action['claim_id'] ?>">
                                        <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
                                        <input type="hidden" name="status" value="open">
                                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                        <button class="btn btn-sm btn-outline-secondary">Wieder öffnen</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$actions): ?>
                <tr><td colspan="6" class="text-center text-muted py-5">Keine passenden Maßnahmen gefunden.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('click', function (event) {
    const row = event.target.closest('tr.action-click-row');

    if (!row) {
        return;
    }

    if (event.target.closest('a, button, form, input, select, textarea, label')) {
        return;
    }

    const url = row.getAttribute('data-claim-url');

    if (url) {
        window.location.href = url;
    }
});
</script>
<?php require __DIR__ . '/footer.php'; ?>
