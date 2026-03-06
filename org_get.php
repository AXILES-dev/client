<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send(405, ['error' => 'Méthode non autorisée']);
}

$pdo     = db();
$user_id = require_user_id();

// 1) Chercher une organisation existante pour ce user
$sql = "SELECT o.id, o.name, m.role
        FROM organizations o
        JOIN org_members m ON m.org_id = o.id
        WHERE m.user_id = ?
        ORDER BY o.id ASC
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([$user_id]);
$org = $stmt->fetch(PDO::FETCH_ASSOC);

// 2) Si aucune organisation, on en crée une automatiquement
if (!$org) {
    try {
        $pdo->beginTransaction();

        $name = 'Mon organisation';

        $stmtOrg = $pdo->prepare(
            "INSERT INTO organizations (owner_user_id, name, created_at)
             VALUES (?, ?, NOW())"
        );
        $stmtOrg->execute([$user_id, $name]);
        $orgId = (int) $pdo->lastInsertId();

        $stmtMember = $pdo->prepare(
            "INSERT INTO org_members (org_id, user_id, role, created_at, added_by_user_id)
             VALUES (?, ?, 'owner', NOW(), ?)"
        );
        $stmtMember->execute([$orgId, $user_id, $user_id]);

        $pdo->commit();

        $org = [
            'id'   => $orgId,
            'name' => $name,
            'role' => 'owner'
        ];
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        send(500, ['error' => 'Impossible de créer l’organisation', 'details' => $e->getMessage()]);
    }
}

// 3) Charger les settings d’organisation (facultatif)
$settings = null;
try {
    $stmt2 = $pdo->prepare("SELECT * FROM org_settings WHERE org_id = ? LIMIT 1");
    $stmt2->execute([$org['id']]);
    $settings = $stmt2->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (\PDOException $e) {
    // Si la table org_settings n'existe pas encore, on ignore
    $settings = null;
}

// 4) Réponse finale
send(200, [
    'ok'       => true,
    'org'      => [
        'id'   => (int) $org['id'],
        'name' => $org['name'],
    ],
    'role'     => $org['role'],
    'settings' => $settings,
]);
