<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/claim_close_notify.php';

require_login();
require_csrf();

if (!can_edit()) {
    http_response_code(403);
    die('Keine Berechtigung.');
}

$claimId = (int)($_POST['claim_id'] ?? 0);
require_claim_access($claimId);

$status = (string)($_POST['status'] ?? 'new');
$allowed = ['new','in_progress','waiting','overdue','closed','rejected','archived'];

if (!in_array($status, $allowed, true)) {
    flash('danger', 'Ungültiger Status.');
    redirect('claim_view.php?id=' . $claimId);
}

$db = pdo();

$stmt = $db->prepare("SELECT
        c.*,
        responsible.name AS responsible_name,
        responsible.email AS responsible_email,
        creator.name AS creator_name,
        creator.email AS creator_email
    FROM claims c
    LEFT JOIN users responsible ON responsible.id = c.responsible_user_id
    LEFT JOIN users creator ON creator.id = c.created_by
    WHERE c.id = ?");
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

if (!$claim) {
    flash('danger', 'Reklamation wurde nicht gefunden.');
    redirect('claims.php');
}

$user = current_user();
$userId = (int)($user['id'] ?? 0);
$oldStatus = (string)($claim['status'] ?? '');

$setParts = ['status = ?'];
$params = [$status];

if ($status === 'closed') {
    if (function_exists('db_column_exists') && db_column_exists('claims', 'closed_by')) {
        $setParts[] = 'closed_by = ?';
        $params[] = $userId;
    }
    if (function_exists('db_column_exists') && db_column_exists('claims', 'closed_at')) {
        $setParts[] = 'closed_at = NOW()';
    }
} else {
    if (function_exists('db_column_exists') && db_column_exists('claims', 'closed_by')) {
        $setParts[] = 'closed_by = NULL';
    }
    if (function_exists('db_column_exists') && db_column_exists('claims', 'closed_at')) {
        $setParts[] = 'closed_at = NULL';
    }
}

$params[] = $claimId;

$updateStmt = $db->prepare('UPDATE claims SET ' . implode(', ', $setParts) . ' WHERE id = ?');
$updateStmt->execute($params);

$mailInfo = ['attempted' => 0, 'sent' => 0, 'failed' => 0];

if ($oldStatus !== $status) {
    $oldLabel = function_exists('status_label') ? status_label($oldStatus) : $oldStatus;
    $newLabel = function_exists('status_label') ? status_label($status) : $status;

    if (function_exists('build_change_details')) {
        $details = build_change_details([
            'Fallstatus' => [$oldLabel, $newLabel],
        ]);
    } else {
        $details = 'Fallstatus: ' . $oldLabel . ' → ' . $newLabel;
    }

    if (function_exists('log_history')) {
        log_history($claimId, $status === 'closed' ? 'Fall abgeschlossen' : 'Fallstatus geändert', $details);
    }

    if ($status === 'closed') {
        $mailInfo = claim_close_send_notifications($db, $claim, $user);

        if (function_exists('log_history')) {
            $mailDetails = 'Benachrichtigung beim Abschluss: '
                . (int)$mailInfo['sent'] . ' gesendet'
                . ((int)$mailInfo['failed'] > 0 ? ', ' . (int)$mailInfo['failed'] . ' fehlgeschlagen' : '')
                . '.';
            log_history($claimId, 'Abschluss-Benachrichtigung versendet', $mailDetails);
        }
    }
}

if ($status === 'closed') {
    if ((int)$mailInfo['attempted'] > 0) {
        flash('success', 'Reklamation wurde abgeschlossen. Benachrichtigung: ' . (int)$mailInfo['sent'] . ' E-Mail(s) gesendet.');
    } else {
        flash('warning', 'Reklamation wurde abgeschlossen. Es wurden keine gültigen E-Mail-Empfänger gefunden.');
    }
} else {
    flash('success', 'Fallstatus wurde gespeichert.');
}

redirect('claim_view.php?id=' . $claimId);
