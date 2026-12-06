<?php
session_start();
// Saves a customer, an order, its items and the first status log entry.
require 'db.php';
$in = json_decode(file_get_contents('php://input'), true);
$name = trim($in['name'] ?? ''); $phone = preg_replace('/\D/', '', $in['phone'] ?? '');
$addr = trim($in['addr'] ?? ''); $slot = trim($in['slot'] ?? ''); $pay = trim($in['pay'] ?? '');
$cart = $in['cart'] ?? [];

if ($name === '' || strlen($phone) < 10 || strlen($phone) > 12 || strlen($addr) < 8 || $slot === '' || $pay === '')
  out(['error' => 'Please complete all delivery details.'], 422);
if (!is_array($cart) || !$cart) out(['error' => 'Add at least one item to your order.'], 422);

try {
  $pdo = db(); $pdo->beginTransaction();
  $sub = 0; $gal = 0; $lines = [];
  $q = $pdo->prepare("SELECT product_id, price, is_gallon FROM products WHERE product_id=? AND active=1");
  foreach ($cart as $pid => $qty) {
    $qty = (int)$qty; if ($qty < 1 || $qty > 50) continue;
    $q->execute([(int)$pid]); $pr = $q->fetch();
    if (!$pr) continue;                       // prices always come from the database
    $sub += $pr['price'] * $qty; if ($pr['is_gallon']) $gal += $qty;
    $lines[] = [$pr['product_id'], $qty, $pr['price']];
  }
  if (!$lines) { $pdo->rollBack(); out(['error' => 'No valid items in your order.'], 422); }
  $fee = $gal < 5 ? 20 : 0; $total = $sub + $fee;

  $pdo->prepare("INSERT INTO customers (full_name, phone, address) VALUES (?,?,?)")->execute([$name, $phone, $addr]);
  $cid = $pdo->lastInsertId();
  $pdo->prepare("INSERT INTO orders (customer_id, account_id, delivery_slot, payment_method, subtotal, delivery_fee, total) VALUES (?,?,?,?,?,?,?)")
      ->execute([$cid, $_SESSION['account_id'] ?? null, $slot, $pay, $sub, $fee, $total]);
  $oid = $pdo->lastInsertId(); $no = 'BD-' . (1000 + $oid);
  $pdo->prepare("UPDATE orders SET order_no=? WHERE order_id=?")->execute([$no, $oid]);
  $ins = $pdo->prepare("INSERT INTO order_items (order_id, product_id, qty, unit_price) VALUES (?,?,?,?)");
  foreach ($lines as $l) $ins->execute([$oid, $l[0], $l[1], $l[2]]);
  $pdo->prepare("INSERT INTO order_status_log (order_id, status) VALUES (?, 'Received')")->execute([$oid]);
  $pdo->commit();
  out(['order_no' => $no, 'total' => (float)$total, 'gallons' => $gal]);
} catch (Exception $e) {
  if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
  out(['error' => 'Could not save your order. Please try again.'], 500);
}
