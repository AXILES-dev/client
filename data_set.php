<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';

/**
 * POST /api/data_set.php
 * Body JSON :
 * {
 *   "section": "projects",
 *   "data":    { ... n’importe quel JSON ... }
 * }
 *
 * Écrit les données pour l’orga du user connecté.
 * - owner / collaborator : OK
 * - viewer : interdit (403)
 */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send(405, ['error' => 'Méthode non autorisée']);
}

$in      = json_input();
$section = trim((string)($in['section'] ?? ''));
$data    = $in['data'] ?? null;

if ($section === '') {
    send(400, ['error' => 'Section manquante']);
}

$pdo    = db();
$userId = require_user_id();

$allowedSections = ['projects','tasks','invoices','events','accounting'];


/** même fonction que dans data_get.php */
function resolve_org_context(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare(
        "SELECT m.role, m.org_id, o.owner_user_id
         FROM org_members m
         JOIN organizations o ON o.id = m.org_id
         WHERE m.user_id = ?
         ORDER BY m.created_at ASC
         LIMIT 1"
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        return [
            'data_owner_user_id' => (int)$row['owner_user_id'],
            'role'               => (string)$row['role'],
            'org_id'             => (int)$row['org_id'],
        ];
    }

    return [
        'data_owner_user_id' => $userId,
        'role'               => 'owner',
        'org_id'             => null,
    ];
}

$ctx     = resolve_org_context($pdo, $userId);
$ownerId = $ctx['data_owner_user_id'];
$role    = $ctx['role'];

// 🔒 Un viewer ne peut pas écrire
if ($role === 'viewer') {
    send(403, ['error' => 'Accès en écriture interdit pour ce rôle (viewer).']);
}

$json = json_encode($data, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    send(400, ['error' => 'Impossible de sérialiser les données']);
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO user_data (user_id, section, data, updated_at)
         VALUES (?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE
           data = VALUES(data),
           updated_at = VALUES(updated_at)"
    );
    $stmt->execute([$ownerId, $section, $json]);

    send(200, ['ok' => true]);

} catch (PDOException $e) {
    send(500, ['error' => 'Erreur lors de l’enregistrement des données']);
}
