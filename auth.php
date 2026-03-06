<?php
declare(strict_types=1);
require __DIR__.'/db.php';

function require_user_id(): int {
  $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
  $token = '';
  if (stripos($hdr, 'Bearer ') === 0) {
    $token = substr($hdr, 7);
  } else {
    $in = json_input();
    $token = (string)($in['token'] ?? '');
  }
  if ($token === '') send(401, ['error' => 'Token manquant']);

  $pdo = db();
  $stmt = $pdo->prepare('SELECT user_id FROM sessions WHERE token = ? AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
  $stmt->execute([$token]);
  $row = $stmt->fetch();
  if (!$row) send(401, ['error' => 'Session invalide/expirée']);
  return (int)$row['user_id'];
}
