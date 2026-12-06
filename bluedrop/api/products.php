<?php
// Returns active products and today's gallon count.
require_once __DIR__ . '/lib.php';
try { run_due_subscriptions(); } catch (Throwable $e) { /* auto-refill tables not installed yet */ }
try {
  $p = db()->query("SELECT product_id AS id, name, description AS d, price AS p, is_gallon AS g FROM products WHERE active=1 ORDER BY product_id")->fetchAll();
  $g = db()->query("SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi
                    JOIN orders o ON o.order_id=oi.order_id
                    JOIN products pr ON pr.product_id=oi.product_id
                    WHERE pr.is_gallon=1 AND DATE(o.created_at)=CURDATE()")->fetchColumn();
  out(['products' => $p, 'gallons_today' => (int)$g]);
} catch (Exception $e) { out(['error' => 'Database error. Check api/db.php and that schema.sql was imported.'], 500); }
