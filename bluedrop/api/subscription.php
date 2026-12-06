<?php
// Auto-refill schedule of the logged-in customer: ?action=get | save | toggle | delete
session_start();
require_once __DIR__ . '/lib.php';
if (empty($_SESSION['account_id'])) out(['error' => 'Please log in first.'], 401);
$acc = (int)$_SESSION['account_id'];
$action = $_GET['action'] ?? 'get';
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$ALL = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$tomorrow = date('Y-m-d', strtotime('+1 day'));

function next_delivery($sub) {
  if (!$sub['active']) return null;
  $from = max(strtotime(date('Y-m-d')), strtotime($sub['start_date']));
  $days = explode(',', $sub['days']);
  $chk = db()->prepare("SELECT 1 FROM orders WHERE subscription_id=? AND scheduled_for=?");
  for ($i = 0; $i < 8; $i++) {
    $t = strtotime("+$i day", $from);
    if (in_array(date('D', $t), $days, true)) {
      $chk->execute([$sub['subscription_id'], date('Y-m-d', $t)]);
      if (!$chk->fetch()) return date('l, M j', $t);
    }
  }
  return null;
}
function load_sub($acc) {
  $s = db()->prepare("SELECT * FROM subscriptions WHERE account_id=?"); $s->execute([$acc]); $r = $s->fetch();
  if (!$r) return null;
  $it = db()->prepare("SELECT product_id, qty FROM subscription_items WHERE subscription_id=?"); $it->execute([$r['subscription_id']]);
  $cart = []; foreach ($it->fetchAll() as $x) $cart[$x['product_id']] = $x['qty'];
  $sum = cart_summary($cart);
  return ['days' => explode(',', $r['days']), 'slot' => $r['delivery_slot'], 'payment' => $r['payment_method'], 'address' => $r['address'],
          'active' => (bool)$r['active'], 'items' => $sum['items'], 'total' => $sum['total'], 'next_delivery' => next_delivery($r)];
}

try {
  if ($action === 'get') out(['subscription' => load_sub($acc)]);

  if ($action === 'save') {
    $days = array_values(array_intersect($ALL, (array)($in['days'] ?? [])));
    $slot = trim($in['slot'] ?? ''); $pay = trim($in['pay'] ?? ''); $addr = trim($in['address'] ?? '');
    $cart = is_array($in['cart'] ?? null) ? $in['cart'] : [];
    if (!$days) out(['error' => 'Pick at least one delivery day.'], 422);
    if (!cart_summary($cart)['items']) out(['error' => 'Add at least one item to deliver.'], 422);
    if ($slot === '' || $pay === '') out(['error' => 'Choose a delivery time and payment method.'], 422);
    if (strlen($addr) < 8) out(['error' => 'Enter a complete delivery address.'], 422);
    $pdo = db(); $pdo->beginTransaction();
    try {
      $pdo->prepare("INSERT INTO subscriptions (account_id, days, delivery_slot, payment_method, address, active, start_date) VALUES (?,?,?,?,?,1,?)
                     ON DUPLICATE KEY UPDATE days=VALUES(days), delivery_slot=VALUES(delivery_slot), payment_method=VALUES(payment_method),
                     address=VALUES(address), active=1, start_date=VALUES(start_date)")
          ->execute([$acc, implode(',', $days), $slot, $pay, $addr, $tomorrow]);
      $id = $pdo->prepare("SELECT subscription_id FROM subscriptions WHERE account_id=?"); $id->execute([$acc]); $sid = $id->fetchColumn();
      $pdo->prepare("DELETE FROM subscription_items WHERE subscription_id=?")->execute([$sid]);
      $ins = $pdo->prepare("INSERT INTO subscription_items (subscription_id, product_id, qty) VALUES (?,?,?)");
      foreach (cart_summary($cart)['items'] as $i) $ins->execute([$sid, $i['product_id'], $i['qty']]);
      $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    out(['subscription' => load_sub($acc)]);
  }

  if ($action === 'toggle') {
    $on = !empty($in['active']) ? 1 : 0;
    db()->prepare("UPDATE subscriptions SET active=?, start_date=IF(?=1, ?, start_date) WHERE account_id=?")->execute([$on, $on, $tomorrow, $acc]);
    out(['subscription' => load_sub($acc)]);
  }
  if ($action === 'delete') {
    db()->prepare("DELETE FROM subscriptions WHERE account_id=?")->execute([$acc]);
    out(['subscription' => null]);
  }
  out(['error' => 'Unknown action.'], 400);
} catch (Exception $e) { out(['error' => 'Database error. Run database/add_refill_features.sql in phpMyAdmin first.'], 500); }
