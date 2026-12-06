<?php
// One-tap reorder. ?action=preview shows the last order; ?action=place (POST) repeats it right away.
session_start();
require_once __DIR__ . '/lib.php';
$action = $_GET['action'] ?? 'preview';
if (empty($_SESSION['account_id'])) { $action === 'place' ? out(['error' => 'Please log in first.'], 401) : out(['last' => null]); }
$acc = (int)$_SESSION['account_id'];
try {
  $s = db()->prepare("SELECT o.order_id, o.order_no, o.delivery_slot, o.payment_method, c.full_name, c.phone, c.address
                      FROM orders o JOIN customers c ON c.customer_id=o.customer_id
                      WHERE o.account_id=? ORDER BY o.order_id DESC LIMIT 1");
  $s->execute([$acc]); $o = $s->fetch();
  if (!$o) { $action === 'place' ? out(['error' => 'You have no earlier order to repeat.'], 404) : out(['last' => null]); }
  $it = db()->prepare("SELECT product_id, qty FROM order_items WHERE order_id=?"); $it->execute([$o['order_id']]);
  $cart = []; foreach ($it->fetchAll() as $r) $cart[$r['product_id']] = $r['qty'];

  if ($action === 'place') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Use POST.'], 405);
    out(create_order($acc, $o['full_name'], $o['phone'], $o['address'], $o['delivery_slot'], $o['payment_method'], $cart));
  }
  $sum = cart_summary($cart);
  if (!$sum['items']) out(['last' => null]);
  out(['last' => ['order_no' => $o['order_no'], 'items' => $sum['items'], 'total' => $sum['total'],
                  'address' => $o['address'], 'slot' => $o['delivery_slot'], 'payment' => $o['payment_method']]]);
} catch (Exception $e) { out(['error' => $e->getMessage() ?: 'Could not repeat the order.'], 500); }
