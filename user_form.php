<?php
require_once __DIR__ . '/auth.php';
require_admin();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$returnStandortRaw = trim((string)($_GET['standort_id'] ?? ''));
$userRow = null;

$returnUsersUrl = 'users.php';
if ($returnStandortRaw === 'all') {
    $returnUsersUrl = 'users.php?standort_id=all';
} elseif (ctype_digit($returnStandortRaw) && (int)$returnStandortRaw > 0) {
    $returnUsersUrl = 'users.php?standort_id=' . (int)$returnStandortRaw;
}

if ($id > 0) {
    $stmt = pdo()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $userRow = $stmt->fetch();
    if (!$userRow) {
        flash('error', 'Benutzer wurde nicht gefunden.');
        redirect('users.php');
    }
}

$roles = role_options();
$locations = locations_enabled() ? get_locations(true) : [];

if ($userRow) {
    $userLocationIds = user_location_ids((int)$userRow['id']);
} elseif (ctype_digit($returnStandortRaw) && (int)$returnStandortRaw > 0) {
    $requestedLocationId = (int)$returnStandortRaw;
    $validLocationIds = array_map(static fn(array $loc): int => (int)$loc['id'], $locations);
    $userLocationIds = in_array($requestedLocationId, $validLocationIds, true) ? [$requestedLocationId] : [];
} else {
    $userLocationIds = array_map(static fn(array $loc): int => (int)$loc['id'], $locations);
}

$defaultLocationId = 0;
if ($userRow && db_table_exists('user_standorte')) {
    $stmt = pdo()->prepare('SELECT standort_id FROM user_standorte WHERE user_id = ? AND is_default = 1 LIMIT 1');
    $stmt->execute([(int)$userRow['id']]);
    $defaultLocationId = (int)($stmt->fetchColumn() ?: 0);
}
if (!$defaultLocationId && ctype_digit($returnStandortRaw) && (int)$returnStandortRaw > 0 && in_array((int)$returnStandortRaw, $userLocationIds, true)) {
    $defaultLocationId = (int)$returnStandortRaw;
}
if (!$defaultLocationId && $locations) {
    $defaultLocationId = (int)($userLocationIds[0] ?? $locations[0]['id']);
}
require __DIR__ . '/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1"><?= $userRow ? 'Benutzer bearbeiten' : 'Benutzer anlegen' ?></h1>
        <div class="text-muted"><?= $userRow ? 'Stammdaten und Rolle des Benutzers ändern.' : 'Neuen Zugang für das 8D-Tool erstellen.' ?></div>
    </div>
    <a href="<?= e($returnUsersUrl) ?>" class="btn btn-outline-secondary">Zurück</a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-7 col-xl-6">
        <div class="card">
            <div class="card-body p-4">
                <form method="post" action="user_save.php" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)($userRow['id'] ?? 0) ?>">
                    <?php if ($returnStandortRaw !== ''): ?>
                        <input type="hidden" name="return_standort_id" value="<?= e($returnStandortRaw) ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label">Name *</label>
                        <input type="text" name="name" class="form-control" required maxlength="120" value="<?= e($userRow['name'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">E-Mail *</label>
                        <input type="email" name="email" class="form-control" required maxlength="190" value="<?= e($userRow['email'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Rolle *</label>
                        <select name="role" class="form-select" required>
                            <?php foreach ($roles as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= (($userRow['role'] ?? 'employee') === $key) ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            Admin = alles · Qualität = Reklamationen abschließen · Mitarbeiter = bearbeiten · Leser = nur ansehen.
                        </div>
                    </div>

                    <?php if (!$userRow): ?>
                        <div class="mb-3">
                            <label class="form-label">Start-Passwort *</label>
                            <input type="password" name="password" class="form-control" required minlength="8">
                            <div class="form-text"><?= e(password_rules_hint()) ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Start-Passwort wiederholen *</label>
                            <input type="password" name="password_repeat" class="form-control" required minlength="8">
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info mb-3">
                            Das Passwort wird separat über den Button <strong>Passwort</strong> in der Benutzerliste geändert.
                        </div>
                    <?php endif; ?>

                    <?php if (locations_enabled()): ?>
                        <div class="mb-3">
                            <label class="form-label">Standorte *</label>
                            <div class="border rounded p-3 bg-light">
                                <?php foreach ($locations as $loc): ?>
                                    <div class="form-check d-flex align-items-center gap-2 mb-2">
                                        <input class="form-check-input" type="checkbox" name="standort_ids[]" value="<?= (int)$loc['id'] ?>" id="loc<?= (int)$loc['id'] ?>" <?= in_array((int)$loc['id'], $userLocationIds, true) ? 'checked' : '' ?>>
                                        <label class="form-check-label flex-grow-1" for="loc<?= (int)$loc['id'] ?>"><?= e($loc['kuerzel']) ?> · <?= e($loc['name']) ?></label>
                                        <label class="small text-muted mb-0">
                                            <input type="radio" name="default_standort_id" value="<?= (int)$loc['id'] ?>" <?= $defaultLocationId === (int)$loc['id'] ? 'checked' : '' ?>> Standard
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-text">Benutzer sehen später nur die Standorte, denen sie zugeordnet sind. Admins können zusätzlich „Alle Standorte“ wählen.</div>
                        </div>
                    <?php endif; ?>

                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" type="checkbox" role="switch" name="active" value="1" id="activeSwitch" <?= (int)($userRow['active'] ?? 1) === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activeSwitch">Benutzer ist aktiv</label>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?= e($returnUsersUrl) ?>" class="btn btn-outline-secondary">Abbrechen</a>
                        <button class="btn btn-primary">Speichern</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
