<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php'; // db(), send()

/**
 * me.php
 * - Auth via token (Authorization: Bearer <token> OR ?token=)
 * - Retourne user + entitlements (workflow / laurayhost) selon table subscriptions
 */

function get_bearer_token(): ?string {
  // 1) Authorization header
  $headers = function_exists('getallheaders') ? getallheaders() : [];
  $auth = $headers['Authorization'] ?? $headers['authorization'] ?? null;

  if ($auth && preg_match('/Bearer\s+(.+)/i', $auth, $m)) {
    return trim($m[1]);
  }

  // 2) fallback query param (pratique en debug)
  if (!empty($_GET['token'])) return trim((string)$_GET['token']);

  return null;
}

$token = get_bearer_token();
if (!$token) {
  send(401, ["ok" => false, "error" => "Missing token"]);
}

try {
  $pdo = db();

  // 1) Session -> user
  $st = $pdo->prepare("
    SELECT s.user_id, s.expires_at
    FROM sessions s
    WHERE s.token = ?
    LIMIT 1
  ");
  $st->execute([$token]);
  $session = $st->fetch();

  if (!$session) {
    send(401, ["ok" => false, "error" => "Invalid session"]);
  }
  if (!empty($session['expires_at']) && strtotime($session['expires_at']) < time()) {
    send(401, ["ok" => false, "error" => "Session expired"]);
  }

  $userId = (int)$session['user_id'];

  // 2) User info
  $st = $pdo->prepare("SELECT id, email, username, created_at FROM users WHERE id = ? LIMIT 1");
  $st->execute([$userId]);
  $user = $st->fetch();

  if (!$user) {
    send(404, ["ok" => false, "error" => "User not found"]);
  }

  // 3) Subscriptions actives
  $st = $pdo->prepare("
    SELECT
      id, user_id, org_id, product_type,
      stripe_customer_id, stripe_subscription_id, stripe_price_base_id,
      plan_key, workflow_tier, service_ref,
      addon_priority, addon_backup, ptero_server_id,
      status, current_period_end,
      created_at, updated_at
    FROM subscriptions
    WHERE user_id = ?
      AND status IN ('active','trialing')
    ORDER BY created_at DESC
  ");
  $st->execute([$userId]);
  $subs = $st->fetchAll();

  // 4) Déduction des accès
  $workflow = [
    "active" => false,
    "tier"   => null, // solo/team
  ];

  $laurayhost = [
    "active" => false,
    "panel_url" => "https://panel.laurayhost.fr",
    "servers" => [], // liste des souscriptions host actives (pack + addons + ptero_server_id)
  ];

  foreach ($subs as $s) {
    $plan = (string)($s['plan_key'] ?? '');
    $ptype = (string)($s['product_type'] ?? '');

    // ---- WORKFLOW
    $isWorkflow =
      ($ptype === 'workflow') ||
      ($plan === 'wf-solo' || $plan === 'wf-team');

    if ($isWorkflow) {
      $workflow['active'] = true;

      // Tier: champ workflow_tier si tu l’utilises, sinon déduit du plan_key
      $tier = (string)($s['workflow_tier'] ?? '');
      if ($tier === 'solo' || $tier === 'team') {
        $workflow['tier'] = $tier;
      } else {
        $workflow['tier'] = ($plan === 'wf-team') ? 'team' : 'solo';
      }
      continue;
    }

    // ---- HOSTING (LaurayHost)
    $isHost =
      ($ptype === 'hosting') ||
      (str_starts_with($plan, 'mc-') || str_starts_with($plan, 'fivem-'));

    if ($isHost) {
      $laurayhost['active'] = true;

      $laurayhost['servers'][] = [
        "subscription_id" => $s['stripe_subscription_id'],
        "plan_key"        => $plan,
        "service_ref"     => $s['service_ref'] ?? null,
        "addon_priority"  => (int)($s['addon_priority'] ?? 0),
        "addon_backup"    => (int)($s['addon_backup'] ?? 0),
        "ptero_server_id" => $s['ptero_server_id'] ?? null,
        "current_period_end" => $s['current_period_end'] ?? null,
        "status"          => $s['status'] ?? null,
      ];
    }
  }

  // 5) Réponse
  send(200, [
    "ok" => true,
    "user" => [
      "id" => (int)$user["id"],
      "email" => $user["email"],
      "username" => $user["username"],
      "created_at" => $user["created_at"] ?? null,
    ],
    "entitlements" => [
      "workflow" => $workflow,
      "laurayhost" => $laurayhost,
    ],
    "subscriptions_active" => $subs, // optionnel, mais pratique pour debug/UI
  ]);

} catch (Throwable $e) {
  // En prod tu peux logguer $e->getMessage()
  send(500, ["ok" => false, "error" => "Server error"]);
}
