<?php
// Shared helpers for reorder, auto-refill and the daily runner.
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/db.php';

// Items (product_id => qty) with current prices and the delivery fee rule.
function cart_summary($cart) {
  $items = []; $sub = 0; $gal = 0;
  $q = db()->prepare("SELECT product_id, name, price, is_gallon FROM products WHERE product_id=? AND active=1");
  foreach ($cart as $pid => $qty) {
    $qty = (int)$qty; if ($qty < 1 || $qty > 50) continue;
    $q->execute([(int)$pid]); $p = $q->fetch(); if (!$p) continue;
    $items[] = ['product_id' => (int)$p['product_id'], 'name' => $p['name'], 'qty' => $qty];
    $sub += $p['price'] * $qty; if ($p['is_gallon']) $gal += $qty;
  }
  $fee = ($items && $gal < 5) ? 20 : 0;
  return ['items' => $items, 'subtotal' => (float)$sub, 'fee' => $fee, 'total' => (float)($sub + $fee), 'gallons' => $gal];
}

// Saves a customer row, an order, its items and the first status log entry. Prices always come from the database.
function create_order($accountId, $name, $phone, $addr, $slot, $pay, $cart, $subId = null, $schedFor = null) {
  $pdo = db(); $sub = 0; $gal = 0; $lines = [];
  $q = $pdo->prepare("SELECT product_id, price, is_gallon FROM products WHERE product_id=? AND active=1");
  foreach ($cart as $pid => $qty) {
    $qty = (int)$qty; if ($qty < 1 || $qty > 50) continue;
    $q->execute([(int)$pid]); $pr = $q->fetch(); if (!$pr) continue;
    $sub += $pr['price'] * $qty; if ($pr['is_gallon']) $gal += $qty;
    $lines[] = [$pr['product_id'], $qty, $pr['price']];
  }
  if (!$lines) throw new Exception('None of the items in that order are available any more.');
  $fee = $gal < 5 ? 20 : 0; $total = $sub + $fee;
  $pdo->beginTransaction();
  try {
    $pdo->prepare("INSERT INTO customers (full_name, phone, address) VALUES (?,?,?)")->execute([$name, preg_replace('/\D/', '', $phone), $addr]);
    $cid = $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO orders (customer_id, account_id, subscription_id, scheduled_for, delivery_slot, payment_method, subtotal, delivery_fee, total) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$cid, $accountId, $subId, $schedFor, $slot, $pay, $sub, $fee, $total]);
    $oid = $pdo->lastInsertId(); $no = 'BD-' . (1000 + $oid);
    $pdo->prepare("UPDATE orders SET order_no=? WHERE order_id=?")->execute([$no, $oid]);
    $ins = $pdo->prepare("INSERT INTO order_items (order_id, product_id, qty, unit_price) VALUES (?,?,?,?)");
    foreach ($lines as $l) $ins->execute([$oid, $l[0], $l[1], $l[2]]);
    $pdo->prepare("INSERT INTO order_status_log (order_id, status) VALUES (?, 'Received')")->execute([$oid]);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  return ['order_no' => $no, 'total' => (float)$total, 'gallons' => $gal];
}

// Creates today's orders for every active auto-refill that is due. Safe to call many times a day:
// the unique key (subscription_id, scheduled_for) allows only one order per schedule per day.
function run_due_subscriptions() {
  $today = date('Y-m-d'); $made = 0;
  $s = db()->prepare("SELECT s.*, a.full_name, a.phone FROM subscriptions s JOIN accounts a ON a.account_id=s.account_id
                      WHERE s.active=1 AND s.start_date<=? AND FIND_IN_SET(?, s.days)");
  $s->execute([$today, date('D')]);
  foreach ($s->fetchAll() as $sub) {
    $it = db()->prepare("SELECT product_id, qty FROM subscription_items WHERE subscription_id=?");
    $it->execute([$sub['subscription_id']]);
    $cart = []; foreach ($it->fetchAll() as $r) $cart[$r['product_id']] = $r['qty'];
    try {
      create_order($sub['account_id'], $sub['full_name'], $sub['phone'], $sub['address'], $sub['delivery_slot'], $sub['payment_method'], $cart, $sub['subscription_id'], $today);
      $made++;
    } catch (Throwable $e) { /* already created today, or items unavailable: skip */ }
  }
  return $made;
}
