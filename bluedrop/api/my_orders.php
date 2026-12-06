<?php
// The logged-in customer's recent orders.
session_start();
require 'db.php';
if (empty($_SESSION['account_id'])) out(['orders' => []]);
try {
  $s = db()->prepare("SELECT order_no, status, total, created_at FROM orders WHERE account_id=? ORDER BY order_id DESC LIMIT 10");
  $s->execute([$_SESSION['account_id']]);
  out(['orders' => $s->fetchAll()]);
} catch (Exception $e) { out(['error' => 'Database error.'], 500); }
