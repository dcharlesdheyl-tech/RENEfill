<?php
// Returns the current status and status history of one order.
require 'db.php';
$no = strtoupper(trim($_GET['order_no'] ?? ''));
try {
  $s = db()->prepare("SELECT order_id, order_no, status, total FROM orders WHERE order_no=?");
  $s->execute([$no]); $o = $s->fetch();
  if (!$o) out(['error' => 'We could not find that order number. Check it and try again.'], 404);
  $l = db()->prepare("SELECT status, changed_at FROM order_status_log WHERE order_id=? ORDER BY log_id");
  $l->execute([$o['order_id']]);
  out(['order_no' => $o['order_no'], 'status' => $o['status'], 'total' => (float)$o['total'], 'log' => $l->fetchAll()]);
} catch (Exception $e) { out(['error' => 'Database error.'], 500); }
