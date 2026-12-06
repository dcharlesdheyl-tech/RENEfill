<?php
// RENE Water Refilling Station - STAFF dashboard.
// Staff are responsible for moving each customer order through: Received > Preparing > Out for delivery > Delivered.
require_once __DIR__ . '/api/site.php';
$statuses = ['Received', 'Preparing', 'Out for delivery', 'Delivered'];
$me = require_role('staff', 'staff.php');

// Save the new status and WHO changed it (falls back if the changed_by column is not installed yet).
function log_status($orderId, $status, $by) {
  try { db()->prepare("INSERT INTO order_status_log (order_id, status, changed_by) VALUES (?,?,?)")->execute([$orderId, $status, $by]); }
  catch (Throwable $e) { db()->prepare("INSERT INTO order_status_log (order_id, status) VALUES (?,?)")->execute([$orderId, $status]); }
}
function ago($ts) {
  $m = max(0, (int)floor((time() - strtotime($ts)) / 60));
  return $m < 1 ? 'just now' : ($m < 60 ? "$m min ago" : floor($m / 60) . ' h ' . ($m % 60) . ' min ago');
}

$views = array_merge(['open'], $statuses);

// Move an order one step forward (or one step back to fix a mistake)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_no'], $_POST['dir'])) {
  $back = in_array($_POST['back'] ?? '', $views, true) ? $_POST['back'] : '';
  if (!csrf_ok()) { $_SESSION['flash'] = 'Session expired. Please try again.'; }
  else {
    $o = rows("SELECT order_id, status FROM orders WHERE order_no=?", [$_POST['order_no']])[0] ?? null;
    if ($o) {
      $i = array_search($o['status'], $statuses, true);
      $j = ($_POST['dir'] === 'back') ? $i - 1 : $i + 1;
      if ($i !== false && $j >= 0 && $j < count($statuses)) {
        db()->prepare("UPDATE orders SET status=? WHERE order_id=?")->execute([$statuses[$j], $o['order_id']]);
        log_status($o['order_id'], $statuses[$j], $me['id']);
        $_SESSION['flash'] = "Order {$_POST['order_no']}: {$statuses[$i]} → {$statuses[$j]}.";
      }
    }
  }
  header('Location: staff.php' . ($back && $back !== 'open' ? '?view=' . urlencode($back) : '')); exit;
}
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

$view = in_array($_GET['view'] ?? 'open', $views, true) ? ($_GET['view'] ?? 'open') : 'open';
$counts = array_fill_keys($statuses, 0);
foreach (rows("SELECT status, COUNT(*) n FROM orders GROUP BY status") as $r) $counts[$r['status']] = (int)$r['n'];
$openCount = $counts['Received'] + $counts['Preparing'] + $counts['Out for delivery'];

$sql = "SELECT o.order_no, o.status, o.total, o.delivery_slot, o.payment_method, o.created_at, o.scheduled_for, c.full_name, c.phone, c.address,
  (SELECT GROUP_CONCAT(CONCAT(oi.qty,' x ',p.name) SEPARATOR '|') FROM order_items oi JOIN products p ON p.product_id=oi.product_id WHERE oi.order_id=o.order_id) AS items
  FROM orders o JOIN customers c ON c.customer_id=o.customer_id
  WHERE " . ($view === 'open' ? "o.status<>'Delivered'" : "o.status=?") . "
  ORDER BY o.order_id " . ($view === 'Delivered' ? 'DESC' : 'ASC') . " LIMIT 60";
$orders = rows($sql, $view === 'open' ? [] : [$view]);
$next = ['Received' => 'Start preparing', 'Preparing' => 'Out for delivery', 'Out for delivery' => 'Mark delivered'];

site_head('Staff dashboard', $me); ?>
<section><div class="wrap">
<div class="dash-top"><div><h2>Staff dashboard</h2>
<p class="lead">Hi <?= h($me['name']) ?>. You handle the orders: tap the button on an order to move it to its next step. Customers see every change on their tracking page. This page refreshes every 30 seconds.</p></div></div>
<?php if ($flash): ?><div class="flash" role="status"><?= h($flash) ?></div><?php endif; ?>

<div class="tabs">
<a href="staff.php" class="<?= $view === 'open' ? 'on' : '' ?>">Open orders<b><?= $openCount ?></b></a>
<?php foreach ($statuses as $st): ?><a href="staff.php?view=<?= urlencode($st) ?>" class="<?= $view === $st ? 'on' : '' ?>"><?= h($st) ?><b><?= $counts[$st] ?></b></a><?php endforeach; ?>
</div>

<?php if (!$orders): ?><div class="panel"><p style="margin:0"><?= $view === 'open' ? 'No open orders right now. New orders appear here automatically.' : 'No orders in this step.' ?></p></div><?php endif; ?>
<div class="cards">
<?php foreach ($orders as $r): $cls = explode(' ', $r['status'])[0]; ?>
<article class="ocard <?= h($cls) ?>">
<div class="ocard-h"><div><span class="no"><?= h($r['order_no']) ?></span><div class="meta">Placed <?= h(ago($r['created_at'])) ?></div></div>
<span><span class="badge <?= h($cls) ?>"><?= h($r['status']) ?></span><?php if ($r['scheduled_for']): ?> <span class="badge">Auto-refill</span><?php endif; ?></span></div>
<ul><?php foreach (explode('|', (string)$r['items']) as $it): ?><li><?= h($it) ?></li><?php endforeach; ?></ul>
<div class="meta"><b><?= h($r['full_name']) ?></b> · <a href="tel:<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a></div>
<div class="meta"><?= h($r['address']) ?></div>
<div class="meta"><?= h($r['delivery_slot']) ?> · <?= h($r['payment_method']) ?> · <b>₱<?= number_format($r['total'], 2) ?></b></div>
<div class="acts">
<?php if (isset($next[$r['status']])): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="order_no" value="<?= h($r['order_no']) ?>"><input type="hidden" name="back" value="<?= h($view) ?>"><button class="btn go" name="dir" value="next"><?= h($next[$r['status']]) ?></button></form>
<?php endif; ?>
<?php if ($r['status'] !== 'Received'): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="order_no" value="<?= h($r['order_no']) ?>"><input type="hidden" name="back" value="<?= h($view) ?>"><button class="btn sm ghost" name="dir" value="back" title="Move back one step if you tapped by mistake">Undo</button></form>
<?php endif; ?>
</div>
</article>
<?php endforeach; ?>
</div>
</div></section>
<script>setInterval(function(){ if(!document.hidden) location.reload(); }, 30000);</script>
<?php site_foot(); ?>
