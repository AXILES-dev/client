<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';

/**
 * GET /api/data_get.php?section=...
 *
 * Retourne les données JSON de la section demandée
 * pour l'organisation du user connecté (ou son espace perso s'il n'a pas d'orga).
 */

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send(405, ['error' => 'Méthode non autorisée']);
}

$section = trim((string)($_GET['section'] ?? ''));
if ($section === '') {
    send(400, ['error' => 'Section manquante']);
}

$pdo    = db();
$userId = require_user_id();

$allowedSections = ['projects','tasks','invoices','events','accounting'];


/**
 * Résout le contexte d’organisation pour un user :
 * - data_owner_user_id : user_id qui possède les données (owner)
 * - role               : rôle du user dans l’orga (owner/collaborator/viewer)
 * - org_id             : id de l’organisation (ou null)
 */
function resolve_org_context(PDO $pdo, int $userId): array {
    // Chercher une orga à laquelle le user appartient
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

    // Pas d’organisation => on reste en mode "perso"
    return [
        'data_owner_user_id' => $userId,
        'role'               => 'owner',
        'org_id'             => null,
    ];
}

$ctx       = resolve_org_context($pdo, $userId);
$ownerId   = $ctx['data_owner_user_id'];

$stmt = $pdo->prepare(
    "SELECT data 
     FROM user_data
     WHERE user_id = ? AND section = ?
     LIMIT 1"
);
$stmt->execute([$ownerId, $section]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    send(200, [
        'section' => $section,
        'data'    => null,
    ]);
}

$json = $row['data'] ?? null;
$decoded = null;

if (is_string($json) && $json !== '') {
    $tmp = json_decode($json, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $decoded = $tmp;
    }
}

send(200, [
    'section' => $section,
    'data'    => $decoded,
]);
