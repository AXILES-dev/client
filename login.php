<?php
declare(strict_types=1);
require __DIR__.'/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  send(405, ['error' => 'Méthode non autorisée']);
}

$in       = json_input();
$login    = trim(strtolower($in['login'] ?? ''));
$password = (string)($in['password'] ?? '');

if ($login === '' || $password === '') {
  send(400, ['error' => 'Champs requis']);
}

$pdo = db();

// recherche du user par email OU username
$stmt = $pdo->prepare('SELECT id, email, username, password_hash FROM users WHERE email = ? OR username = ? LIMIT 1');
$stmt->execute([$login, $login]);
$u = $stmt->fetch();

if (!$u || !password_verify($password, $u['password_hash'])) {
  send(401, ['error' => 'Identifiants incorrects']);
}

// création du token de session
$token = bin2hex(random_bytes(16));
$exp   = (new DateTime('+7 days'))->format('Y-m-d H:i:s');

$pdo->prepare('INSERT INTO sessions (token, user_id, expires_at) VALUES (?, ?, ?)')
    ->execute([$token, (int)$u['id'], $exp]);

// récupération de la première organisation liée à ce user (si Team Space activé)
$stmtOrg = $pdo->prepare(
  'SELECT o.id, o.name, m.role
   FROM organizations o
   JOIN org_members m ON m.org_id = o.id
   WHERE m.user_id = ?
   ORDER BY o.id ASC
   LIMIT 1'
);
$stmtOrg->execute([(int)$u['id']]);
$org = $stmtOrg->fetch();

$response = [
  'ok'    => true,
  'token' => $token,
  'user'  => [
    'id'       => (int)$u['id'],
    'email'    => $u['email'],
    'username' => $u['username'],
  ]
];

if ($org) {
  $response['org'] = [
    'id'   => (int)$org['id'],
    'name' => $org['name'],
  ];
  $response['role'] = $org['role'];
} else {
  $response['org']  = null;
  $response['role'] = null;
}

send(200, $response);
