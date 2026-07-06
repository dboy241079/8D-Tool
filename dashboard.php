<?php
require_once __DIR__ . '/auth.php';
require_login();

$db = pdo();
[$locationSql, $locationParams] = location_scope_condition('c');

$dashboardUser = current_user();
$dashboardUserId = (int)($dashboardUser['id'] ?? 0);

$dashboardIsAdmin = ($dashboardUser && (string)($dashboardUser['role'] ?? '') === 'admin');

function dashboard_claim_user_scope_condition(int $userId): array
{
    if ($userId <= 0) {
        return [' AND 1=0', []];
    }

    $user = current_user();

    // Admin darf alles sehen, damit er das System vollständig administrieren kann.
    if ($user && (string)($user['role'] ?? '') === 'admin') {
        return ['', []];
    }

    $conditions = ['c.responsible_user_id = ?'];
    $params = [$userId];

    if (db_table_exists('claim_group_assignments') && db_table_exists('claim_group_members')) {
        $conditions[] = "EXISTS (
            SELECT 1
            FROM claim_group_assignments d_cga
            JOIN claim_group_members d_cgm ON d_cgm.group_id = d_cga.group_id
            WHERE d_cga.claim_id = c.id
              AND d_cgm.user_id = ?
        )";
        $params[] = $userId;
    }

    if (db_table_exists('claim_actions')) {
        $conditions[] = "EXISTS (
            SELECT 1
            FROM claim_actions d_ca
            WHERE d_ca.claim_id = c.id
              AND d_ca.responsible_user_id = ?
              AND d_ca.status NOT IN ('done','cancelled')
        )";
        $params[] = $userId;
    }

    return [' AND (' . implode(' OR ', $conditions) . ')', $params];
}

[$dashboardUserScopeSql, $dashboardUserScopeParams] = dashboard_claim_user_scope_condition($dashboardUserId);

$counts = [
    'new' => 0,
    'in_progress' => 0,
    'overdue' => 0,
    'closed' => 0,
];

foreach ($counts as $status => $_) {
    $stmt = $db->prepare('SELECT COUNT(*) FROM claims c WHERE c.status = ?' . $locationSql . $dashboardUserScopeSql);
    $stmt->execute(array_merge([$status], $locationParams, $dashboardUserScopeParams));
    $counts[$status] = (int)$stmt->fetchColumn();
}

$dashboardActionWhereSql = "WHERE a.status NOT IN ('done','cancelled')" . $locationSql;
$dashboardActionParams = $locationParams;

if (!$dashboardIsAdmin) {
    // Der Bereich "Meine Maßnahmen" zeigt für normale User nur direkt zugewiesene Maßnahmen.
    $dashboardActionWhereSql .= " AND a.responsible_user_id = ?";
    $dashboardActionParams[] = $dashboardUserId;
}

$dueStmt = $db->prepare("SELECT a.*, c.claim_number, c.short_description, c.standort_id, u.name AS responsible_name
    FROM claim_actions a
    JOIN claims c ON c.id = a.claim_id
    LEFT JOIN users u ON u.id = a.responsible_user_id
    " . $dashboardActionWhereSql . "
    ORDER BY CASE WHEN a.due_date IS NULL THEN 1 ELSE 0 END, a.due_date ASC
    LIMIT 10");
$dueStmt->execute($dashboardActionParams);
$actions = $dueStmt->fetchAll();

$myActionStmt = $db->prepare("SELECT
    COALESCE(SUM(CASE WHEN a.status IN ('open','in_progress') THEN 1 ELSE 0 END), 0) AS open_count,
    COALESCE(SUM(CASE WHEN a.status IN ('open','in_progress') AND a.due_date IS NOT NULL AND a.due_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count,
    COALESCE(SUM(CASE WHEN a.status IN ('open','in_progress') AND a.due_date = CURDATE() THEN 1 ELSE 0 END), 0) AS today_count,
    COALESCE(SUM(CASE WHEN a.status IN ('open','in_progress') AND (a.due_date IS NOT NULL AND a.due_date < CURDATE() OR DATEDIFF(CURDATE(), DATE(a.created_at)) >= 11) THEN 1 ELSE 0 END), 0) AS red_count
    FROM claim_actions a
    JOIN claims c ON c.id = a.claim_id
    WHERE a.responsible_user_id = ?" . $locationSql);
$myActionStmt->execute(array_merge([(int)current_user()['id']], $locationParams));
$myActionCounts = $myActionStmt->fetch() ?: ['open_count' => 0, 'overdue_count' => 0, 'today_count' => 0, 'red_count' => 0];

$latestStmt = $db->prepare("SELECT c.*, u.name AS responsible_name
    FROM claims c
    LEFT JOIN users u ON u.id = c.responsible_user_id
    WHERE 1=1" . $locationSql . $dashboardUserScopeSql . "
    ORDER BY c.created_at DESC
    LIMIT 8");
$latestStmt->execute(array_merge($locationParams, $dashboardUserScopeParams));
$latestClaims = $latestStmt->fetchAll();

$selectedLocationName = locations_enabled() ? (selected_location()['name'] ?? 'Alle Standorte') : null;

$dashboardHeadline = $dashboardIsAdmin ? 'Admin-Dashboard' : 'Mein Dashboard';
$dashboardScopeBadge = $dashboardIsAdmin ? 'Admin-Gesamtansicht' : 'Mein Bereich';
$dashboardScopeText = $dashboardIsAdmin
    ? 'Du siehst als Admin alle Reklamationen und Maßnahmen im aktuell erlaubten Standortbereich.'
    : 'Du siehst hier alles, was dir direkt zugeteilt ist, über deine Gruppe in deinen Verantwortungsbereich fällt oder bei dem dir eine Maßnahme zugewiesen wurde.';
$dashboardInfoText = $dashboardIsAdmin
    ? 'Admin-Übersicht über alle Reklamationen, Fristen und Maßnahmen im erlaubten Standortbereich.'
    : 'Persönliche Übersicht über deine eigenen Maßnahmen und Reklamationen aus deinem Verantwortungs-, Gruppen- oder Maßnahmenbereich.';

function dashboard_claim_href(int $claimId): string
{
    return 'claim_view.php?id=' . $claimId;
}

function dashboard_action_href(array $action): string
{
    $claimId = (int)($action['claim_id'] ?? 0);
    $actionId = (int)($action['id'] ?? 0);

    if ($actionId > 0 && $claimId > 0 && file_exists(__DIR__ . '/action_read_open.php')) {
        return 'action_read_open.php?action_id=' . $actionId . '&claim_id=' . $claimId;
    }

    return 'claim_view.php?id=' . $claimId . '#actions';
}

function dashboard_info(string $text): string
{
    return '<span class="dashboard-info-wrap no-print">'
        . '<button type="button" class="dashboard-info-icon" aria-label="Info anzeigen" title="Info">i</button>'
        . '<span class="dashboard-info-text" role="tooltip">' . e($text) . '</span>'
        . '</span>';
}

require __DIR__ . '/header.php';
?>


<style>
    .dashboard-user-focus .dashboard-hero {
        border: 0;
        border-radius: 28px;
        overflow: hidden;
        background:
            radial-gradient(circle at top right, rgba(13, 110, 253, .16), transparent 34%),
            linear-gradient(135deg, #ffffff 0%, #f8fbff 58%, #eef5ff 100%);
        box-shadow: 0 18px 60px rgba(15, 23, 42, .08);
    }

    .dashboard-user-focus .dashboard-scope-badge {
        display: inline-flex;
        align-items: center;
        padding: .42rem .75rem;
        border-radius: 999px;
        background: #fff;
        border: 1px solid rgba(148, 163, 184, .28);
        color: #475569;
        font-size: .78rem;
        font-weight: 900;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .05);
    }

    .dashboard-user-focus .dashboard-actions {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: .6rem;
    }

    .dashboard-user-focus .dashboard-actions .btn {
        border-radius: 999px;
        font-weight: 800;
        padding: .72rem 1rem;
    }

    .dashboard-user-focus .dashboard-section-head {
        display: flex;
        justify-content: space-between;
        align-items: end;
        gap: 1rem;
        margin-bottom: .9rem;
    }

    .dashboard-user-focus .dashboard-section-kicker {
        color: #0d6efd;
        font-size: .76rem;
        line-height: 1;
        font-weight: 950;
        letter-spacing: .08em;
        text-transform: uppercase;
        margin-bottom: .35rem;
    }

    .dashboard-user-focus .dashboard-section-head h2 {
        margin: 0;
        color: #0f172a;
        font-size: 1.22rem;
        font-weight: 950;
        letter-spacing: -.02em;
    }

    .dashboard-user-focus .dashboard-section-head p {
        margin: .25rem 0 0;
        color: #64748b;
        font-size: .92rem;
    }

    .dashboard-user-focus .my-action-strip {
        margin-top: .85rem;
        margin-bottom: 1.5rem;
    }

    .dashboard-user-focus .my-action-chip,
    .dashboard-user-focus .stat-card,
    .dashboard-user-focus .content-card {
        transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
    }

    .dashboard-user-focus .my-action-chip:hover,
    .dashboard-user-focus .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 34px rgba(15, 23, 42, .075);
    }

    .dashboard-user-focus .stat-card,
    .dashboard-user-focus .content-card {
        border: 1px solid rgba(148, 163, 184, .18);
        border-radius: 22px;
        box-shadow: 0 10px 26px rgba(15, 23, 42, .045);
    }

    .dashboard-user-focus .content-card {
        overflow: hidden;
    }

    .dashboard-user-focus .dashboard-click-row {
        cursor: pointer;
    }

    .dashboard-user-focus .dashboard-click-row:hover td {
        background: #f8fbff;
    }

    @media (max-width: 991.98px) {
        .dashboard-user-focus .dashboard-actions {
            justify-content: flex-start;
        }

        .dashboard-user-focus .dashboard-section-head {
            align-items: flex-start;
            flex-direction: column;
        }
    }

    @media (max-width: 575.98px) {
        .dashboard-user-focus .dashboard-hero {
            border-radius: 22px;
        }

        .dashboard-user-focus .dashboard-hero .card-body {
            padding: 1.1rem !important;
        }

        .dashboard-user-focus .dashboard-actions {
            display: grid;
            grid-template-columns: 1fr;
            width: 100%;
        }

        .dashboard-user-focus .dashboard-actions .btn {
            width: 100%;
        }
    }
</style>


<div class="dashboard-shell dashboard-user-focus">
    <?php if (current_user()['email'] === 'admin@example.com'): ?>
        <div class="alert alert-warning">
            Du bist noch mit dem Demo-Admin angemeldet. Bitte ändere unter <a href="profile.php" class="alert-link">Mein Profil</a> die E-Mail und das Passwort.
        </div>
    <?php endif; ?>

    <div class="card dashboard-hero mb-4">
        <div class="card-body p-4 p-lg-5">
            <div class="row g-4 align-items-center">
                <div class="col-lg-8">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <div class="dashboard-kicker mb-0">
                            Übersicht<?= $selectedLocationName ? ' · ' . e($selectedLocationName) : '' ?>
                        </div>
                        <span class="dashboard-scope-badge"><?= e($dashboardScopeBadge) ?></span>
                    </div>
                    <h1 class="dashboard-title display-6 fw-bold mb-2 dashboard-label-with-info"><?= e($dashboardHeadline) ?><?= dashboard_info($dashboardInfoText) ?></h1>
                    <div class="dashboard-subtitle">
                        <?= e($dashboardScopeText) ?>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="dashboard-actions">
                        <a href="my_actions.php" class="btn btn-outline-primary">Meine Maßnahmen</a>
                        <a href="claims.php" class="btn btn-outline-secondary">Reklamationen</a>
                        <?php if (can_edit()): ?>
                            <a href="claim_create.php" class="btn btn-primary">+ Neue Reklamation</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="dashboard-section-head mt-4">
                <div>
                    <div class="dashboard-section-kicker">Meine Aufgaben</div>
                    <h2>Meine Maßnahmen</h2>
                    <p>Direkt an dich zugewiesene Maßnahmen mit Fristen und Ampelstatus.</p>
                </div>
                <a href="my_actions.php" class="btn btn-sm btn-outline-primary rounded-pill">Zur Maßnahmenliste</a>
            </div>

            <div class="my-action-strip">
                <a href="my_actions.php?status=open" class="my-action-chip primary">
                    <span class="label dashboard-label-with-info">Offen<?= dashboard_info('Alle Maßnahmen, die dir zugeordnet sind und den Status Offen oder In Bearbeitung haben.') ?></span>
                    <span class="num"><?= (int)($myActionCounts['open_count'] ?? 0) ?></span>
                </a>
                <a href="my_actions.php?status=overdue" class="my-action-chip danger">
                    <span class="label dashboard-label-with-info">Überfällig<?= dashboard_info('Deine offenen Maßnahmen, deren Fristdatum bereits überschritten ist.') ?></span>
                    <span class="num"><?= (int)($myActionCounts['overdue_count'] ?? 0) ?></span>
                </a>
                <a href="my_actions.php?status=today" class="my-action-chip warning">
                    <span class="label dashboard-label-with-info">Heute<?= dashboard_info('Deine offenen Maßnahmen, die heute fällig sind.') ?></span>
                    <span class="num"><?= (int)($myActionCounts['today_count'] ?? 0) ?></span>
                </a>
                <a href="my_actions.php" class="my-action-chip danger">
                    <span class="label dashboard-label-with-info">Rot<?= dashboard_info('Rote Maßnahmen sind offen oder in Bearbeitung und entweder überfällig oder seit mindestens 11 Tagen offen.') ?></span>
                    <span class="num"><?= (int)($myActionCounts['red_count'] ?? 0) ?></span>
                </a>
            </div>
        </div>
    </div>

    <div class="dashboard-section-head mb-3">
        <div>
            <div class="dashboard-section-kicker"><?= $dashboardIsAdmin ? 'Alle Fälle' : 'Mein Bereich' ?></div>
            <h2><?= $dashboardIsAdmin ? 'Reklamationen gesamt' : 'Reklamationen in meinem Bereich' ?></h2>
            <p><?= $dashboardIsAdmin ? 'Statusübersicht aller Reklamationen im erlaubten Standortbereich.' : 'Reklamationen, für die du verantwortlich bist, deren Gruppe dir zugeordnet ist oder in denen dir eine Maßnahme zugewiesen wurde.' ?></p>
        </div>
        <a href="claims.php" class="btn btn-sm btn-outline-primary rounded-pill">Reklamationen öffnen</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="text-muted small fw-semibold dashboard-label-with-info">Neu<?= dashboard_info('Neue Reklamationen, die erfasst wurden, aber noch nicht aktiv bearbeitet werden.') ?></div>
                        <div class="value"><?= (int)$counts['new'] ?></div>
                    </div>
                    <div class="stat-icon text-primary">N</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="text-muted small fw-semibold dashboard-label-with-info">In Bearbeitung<?= dashboard_info('Reklamationen, an denen bereits gearbeitet wird. D-Schritte oder Maßnahmen sind in Bearbeitung.') ?></div>
                        <div class="value"><?= (int)$counts['in_progress'] ?></div>
                    </div>
                    <div class="stat-icon text-primary">↻</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="text-muted small fw-semibold dashboard-label-with-info">Überfällig<?= dashboard_info('Reklamationen mit Status Überfällig. Diese Fälle brauchen besondere Aufmerksamkeit.') ?></div>
                        <div class="value text-danger"><?= (int)$counts['overdue'] ?></div>
                    </div>
                    <div class="stat-icon text-danger">!</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="text-muted small fw-semibold dashboard-label-with-info">Abgeschlossen<?= dashboard_info('Geschlossene Reklamationen. Diese Fälle sind fachlich abgeschlossen und dokumentiert.') ?></div>
                        <div class="value text-success"><?= (int)$counts['closed'] ?></div>
                    </div>
                    <div class="stat-icon text-success">✓</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card content-card">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span class="dashboard-label-with-info"><?= $dashboardIsAdmin ? 'Aktuelle Reklamationen' : 'Aktuelle Reklamationen in meinem Bereich' ?><?= dashboard_info($dashboardIsAdmin ? 'Die zuletzt angelegten Reklamationen im erlaubten Standortbereich.' : 'Die zuletzt angelegten Reklamationen, die dir direkt oder über deine Gruppe zugeordnet sind.') ?></span>
                    <a href="claims.php" class="btn btn-sm btn-outline-primary">Alle anzeigen</a>
                </div>

                <!-- Desktop / Tablet groß: Tabelle -->
                <div class="table-responsive d-none d-lg-block">
                    <table class="table table-hover align-middle mb-0 table-modern">
                        <thead class="table-light">
                        <tr>
                            <th>Nr.</th>
                            <th>Partner</th>
                            <th>Problem</th>
                            <th>Status</th>
                            <th>Verantwortlich</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($latestClaims as $claim): ?>
                            <?php $claimHref = dashboard_claim_href((int)$claim['id']); ?>
                            <tr class="dashboard-click-row" data-href="<?= e($claimHref) ?>">
                                <td>
                                    <a href="<?= e($claimHref) ?>" class="fw-bold"><?= e($claim['claim_number']) ?></a>
                                    <div class="mt-1"><?= location_badge(isset($claim['standort_id']) ? (int)$claim['standort_id'] : null) ?></div>
                                </td>
                                <td><?= e($claim['partner_name']) ?></td>
                                <td><?= e($claim['short_description']) ?></td>
                                <td><?= status_badge($claim['status']) ?></td>
                                <td><?= e($claim['responsible_name'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$latestClaims): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Keine Reklamationen in deinem Bereich.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Smartphone / Tablet klein: Karten -->
                <div class="mobile-card-list d-lg-none">
                    <?php foreach ($latestClaims as $claim): ?>
                        <a href="<?= e(dashboard_claim_href((int)$claim['id'])) ?>" class="mobile-item-card">
                            <div class="mobile-item-top">
                                <div class="mobile-item-number"><?= e($claim['claim_number']) ?></div>
                                <div><?= status_badge($claim['status']) ?></div>
                            </div>

                            <div class="mobile-item-title"><?= e($claim['short_description']) ?></div>

                            <div class="mobile-meta">
                                <div class="mobile-meta-row">
                                    <span class="mobile-meta-label">Partner:</span>
                                    <span><?= e($claim['partner_name']) ?></span>
                                </div>
                                <div class="mobile-meta-row">
                                    <span class="mobile-meta-label">Verantw.:</span>
                                    <span><?= e($claim['responsible_name'] ?? '-') ?></span>
                                </div>
                            </div>

                            <div class="mobile-card-footer">
                                <?= location_badge(isset($claim['standort_id']) ? (int)$claim['standort_id'] : null) ?>
                                <span class="badge text-bg-light">Öffnen</span>
                            </div>
                        </a>
                    <?php endforeach; ?>

                    <?php if (!$latestClaims): ?>
                        <div class="mobile-empty">Keine Reklamationen in deinem Bereich.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card content-card">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span class="dashboard-label-with-info"><?= $dashboardIsAdmin ? 'Offene Maßnahmen' : 'Meine offenen Maßnahmen' ?><?= dashboard_info($dashboardIsAdmin ? 'Die nächsten offenen Maßnahmen im erlaubten Standortbereich.' : 'Die nächsten offenen Maßnahmen, die dir direkt zugewiesen sind.') ?></span>
                    <a href="my_actions.php" class="btn btn-sm btn-outline-primary">Meine Liste</a>
                </div>

                <!-- Desktop / Tablet groß: Liste -->
                <div class="list-group list-group-flush action-list d-none d-lg-block">
                    <?php foreach ($actions as $action): ?>
                        <?php $actionHref = dashboard_action_href($action); ?>
                        <a class="list-group-item list-group-item-action <?= e(action_row_class($action)) ?>" href="<?= e($actionHref) ?>">
                            <div class="d-flex justify-content-between gap-2">
                                <strong><?= e($action['title']) ?></strong>
                                <span class="badge bg-secondary"><?= e($action['step_key']) ?></span>
                            </div>
                            <div class="small text-muted">
                                <?= e($action['claim_number']) ?> · <?= e($action['short_description']) ?> <?= location_badge(isset($action['standort_id']) ? (int)$action['standort_id'] : null) ?>
                            </div>
                            <div class="small mt-1 d-flex flex-wrap gap-2 align-items-center">
                                <span>Verantwortlich: <?= e($action['responsible_name'] ?? '-') ?></span>
                                <span>Frist: <?= e($action['due_date'] ?: '-') ?></span>
                                <?= action_traffic_badge($action) ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$actions): ?>
                        <div class="p-4 text-center text-muted">Keine offenen Maßnahmen in deinem Bereich.</div>
                    <?php endif; ?>
                </div>

                <!-- Smartphone / Tablet klein: Karten -->
                <div class="mobile-card-list d-lg-none">
                    <?php foreach ($actions as $action): ?>
                        <?php
                            $trafficClass = action_row_class($action);
                            $mobileActionClass = strpos((string)$trafficClass, 'danger') !== false ? 'red' : (strpos((string)$trafficClass, 'warning') !== false ? 'yellow' : '');
                        ?>
                        <a class="mobile-item-card mobile-action-card <?= e($mobileActionClass) ?>" href="<?= e(dashboard_action_href($action)) ?>">
                            <div class="mobile-item-top">
                                <div class="mobile-item-number"><?= e($action['claim_number']) ?></div>
                                <span class="badge bg-secondary"><?= e($action['step_key']) ?></span>
                            </div>

                            <div class="mobile-item-title"><?= e($action['title']) ?></div>

                            <div class="mobile-meta">
                                <div class="mobile-meta-row">
                                    <span class="mobile-meta-label">Problem:</span>
                                    <span><?= e($action['short_description']) ?></span>
                                </div>
                                <div class="mobile-meta-row">
                                    <span class="mobile-meta-label">Verantw.:</span>
                                    <span><?= e($action['responsible_name'] ?? '-') ?></span>
                                </div>
                                <div class="mobile-meta-row">
                                    <span class="mobile-meta-label">Frist:</span>
                                    <span><?= e($action['due_date'] ?: '-') ?></span>
                                </div>
                            </div>

                            <div class="mobile-card-footer">
                                <?= action_traffic_badge($action) ?>
                                <?= location_badge(isset($action['standort_id']) ? (int)$action['standort_id'] : null) ?>
                                <span class="badge text-bg-light">Zur Maßnahme</span>
                            </div>
                        </a>
                    <?php endforeach; ?>

                    <?php if (!$actions): ?>
                        <div class="mobile-empty">Keine offenen Maßnahmen in deinem Bereich.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>


<script>
document.addEventListener('click', function (event) {
    const clickedInfoButton = event.target.closest('.dashboard-info-icon');

    document.querySelectorAll('.dashboard-info-wrap.is-open').forEach(function (wrap) {
        if (!clickedInfoButton || !wrap.contains(clickedInfoButton)) {
            wrap.classList.remove('is-open');
        }
    });

    if (clickedInfoButton) {
        event.preventDefault();
        event.stopPropagation();

        const wrap = clickedInfoButton.closest('.dashboard-info-wrap');
        if (wrap) {
            wrap.classList.toggle('is-open');
        }
        return;
    }

    const row = event.target.closest('.dashboard-click-row');
    if (row && !event.target.closest('a, button, form, input, select, textarea, label')) {
        const href = row.getAttribute('data-href');
        if (href) {
            window.location.href = href;
        }
    }
});
</script>

<?php require __DIR__ . '/footer.php'; ?>
