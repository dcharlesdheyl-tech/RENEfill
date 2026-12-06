<?php
// RENE Water Refilling Station - ADMIN dashboard: analytics and reports (view only) and team accounts.
// Order statuses are handled by staff on staff.php. Admins only watch what is happening in the store.
require_once __DIR__ . '/api/site.php';
$statuses = ['Received', 'Preparing', 'Out for delivery', 'Delivered'];

// Give an account the staff (or admin) role, creating it if the mobile number is new. Returns an error text or ''.
function make_staff($name, $phone, $addr, $pass, $role = 'staff') {
  $role = $role === 'admin' ? 'admin' : 'staff';
  $phone = preg_replace('/\D/', '', $phone); $name = trim($name); $addr = trim($addr);
  if (strlen($phone) < 10 || strlen($phone) > 12) return 'Enter a valid mobile number, for example 09171234567.';
  $ex = rows("SELECT account_id, role FROM accounts WHERE phone=?", [$phone])[0] ?? null;
  if ($ex) {
    if ($ex['role'] === 'admin' && $role !== 'admin') return 'That account is already an admin.';
    db()->prepare("UPDATE accounts SET role=? WHERE account_id=?")->execute([$role, $ex['account_id']]); return '';
  }
  if (strlen($name) < 2) return 'Enter the full name.';
  if (strlen($addr) < 8) return 'Enter a complete address.';
  if (strlen($pass) < 6) return 'Use a password with at least 6 characters.';
  db()->prepare("INSERT INTO accounts (full_name, phone, address, role, password_hash) VALUES (?,?,?,?,?)")
      ->execute([$name, $phone, $addr, $role, password_hash($pass, PASSWORD_DEFAULT)]);
  return '';
}
function csv_safe($v) { $v = (string)$v; return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v; }
function mins_text($m) { if ($m === null || $m === false) return '–'; $m = (int)round($m); return $m < 60 ? "$m min" : floor($m / 60) . ' h ' . ($m % 60) . ' min'; }
function hbars($items) {
  if (!$items) { echo '<p class="muted">No data yet.</p>'; return; }
  $max = max(array_column($items, 1)) ?: 1;
  foreach ($items as $i) { ?>
<div class="hb"><span><?= h($i[0]) ?></span><span class="hb-t"><span style="width:<?= round($i[1] / $max * 100) ?>%"></span></span><span class="hb-v"><?= h($i[2]) ?></span></div>
<?php } }

// First-ever admin: only while no admin exists
$noAdmin = !db()->query("SELECT 1 FROM accounts WHERE role='admin' LIMIT 1")->fetch();
$cu = current_user();
if ($noAdmin && (!$cu || $cu['role'] === 'customer')) {
  $err = '';
  if (isset($_POST['setup'])) {
    $err = make_staff($_POST['s_name'] ?? '', $_POST['s_phone'] ?? '', $_POST['s_addr'] ?? '', $_POST['s_pass'] ?? '', 'admin');
    if ($err === '') { header('Location: index.html?login=1&next=admin.php'); exit; }
  }
  site_head('Set up'); ?>
<section><div class="wrap" style="max-width:520px">
<h2>Set up the first admin</h2>
<p class="lead">No admin exists yet. Create one now. If this mobile number already has a customer account, that account becomes the admin and keeps its password. Afterwards, log in from the website’s <b>Log in</b> button.</p>
<form class="panel" method="post">
<label for="s_name">Full name</label><input id="s_name" name="s_name">
<label for="s_phone">Mobile number</label><input id="s_phone" name="s_phone" inputmode="tel">
<label for="s_addr">Address</label><input id="s_addr" name="s_addr">
<label for="s_pass">Password</label><input id="s_pass" name="s_pass" type="password" autocomplete="new-password">
<p class="err" role="alert"><?= h($err) ?></p>
<button class="btn" name="setup" value="1">Create admin account</button></form>
</div></section>
<?php site_foot(); exit; }

$me = require_role('admin', 'admin.php');

// Team accounts (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['add_staff']) || isset($_POST['remove_access']))) {
  if (!csrf_ok()) { $_SESSION['flash'] = 'Session expired. Please try again.'; }
  elseif (isset($_POST['add_staff'])) {
    $role = ($_POST['st_role'] ?? 'staff') === 'admin' ? 'admin' : 'staff';
    $e = make_staff($_POST['st_name'] ?? '', $_POST['st_phone'] ?? '', $_POST['st_addr'] ?? '', $_POST['st_pass'] ?? '', $role);
    $_SESSION['flash'] = $e === '' ? ucfirst($role) . ' account saved. That person can now log in from the website.' : $e;
  } else {
    $id = (int)($_POST['account_id'] ?? 0);
    if ($id === $me['id']) { $_SESSION['flash'] = 'You cannot remove your own access.'; }
    else {
      db()->prepare("UPDATE accounts SET role='customer' WHERE account_id=? AND role IN ('staff','admin')")->execute([$id]);
      $_SESSION['flash'] = 'Access removed. That account is now a customer account.';
    }
  }
  header('Location: admin.php'); exit;
}
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

// Report period
$range = in_array($_GET['range'] ?? '7', ['1', '7', '30', 'all'], true) ? ($_GET['range'] ?? '7') : '7';
$rangeLabels = ['1' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', 'all' => 'All time'];
$start = $range === 'all' ? null : date('Y-m-d 00:00:00', strtotime('-' . ((int)$range - 1) . ' day'));
$cond = $start ? "o.created_at >= ?" : "1=1";
$par = $start ? [$start] : [];

// CSV report of the orders in the period
if (($_GET['export'] ?? '') === 'orders') {
  $data = rows("SELECT o.order_no, o.created_at, c.full_name, c.phone, c.address, o.delivery_slot, o.payment_method, o.subtotal, o.delivery_fee, o.total, o.status, o.scheduled_for,
    (SELECT GROUP_CONCAT(CONCAT(oi.qty,' x ',p.name) SEPARATOR '; ') FROM order_items oi JOIN products p ON p.product_id=oi.product_id WHERE oi.order_id=o.order_id) AS items
    FROM orders o JOIN customers c ON c.customer_id=o.customer_id WHERE $cond ORDER BY o.order_id", $par);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="rene-orders-' . $range . '-' . date('Ymd') . '.csv"');
  $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
  fputcsv($f, ['Order no', 'Placed', 'Customer', 'Mobile', 'Address', 'Items', 'Delivery time', 'Payment', 'Subtotal', 'Delivery fee', 'Total', 'Status', 'Type']);
  foreach ($data as $r) fputcsv($f, [$r['order_no'], $r['created_at'], csv_safe($r['full_name']), csv_safe($r['phone']), csv_safe($r['address']), csv_safe($r['items']),
    $r['delivery_slot'], $r['payment_method'], $r['subtotal'], $r['delivery_fee'], $r['total'], $r['status'], $r['scheduled_for'] ? 'Auto-refill' : 'One-time']);
  fclose($f); exit;
}

// ---- Analytics ----
$k = rows("SELECT COUNT(*) n, COALESCE(SUM(total),0) s, COALESCE(AVG(total),0) a, COALESCE(SUM(status='Delivered'),0) d FROM orders o WHERE $cond", $par)[0];
$gal = (int)one("SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.order_id=oi.order_id JOIN products p ON p.product_id=oi.product_id WHERE p.is_gallon=1 AND $cond", $par);
$newCust = (int)one("SELECT COUNT(*) FROM accounts WHERE role='customer'" . ($start ? " AND created_at >= ?" : ""), $par);
$openNow = (int)one("SELECT COUNT(*) FROM orders WHERE status<>'Delivered'");
try { $autoOn = (int)one("SELECT COUNT(*) FROM subscriptions WHERE active=1"); } catch (Throwable $e) { $autoOn = 0; }
$avgMin = one("SELECT AVG(m) FROM (SELECT TIMESTAMPDIFF(MINUTE, o.created_at, MAX(CASE WHEN l.status='Delivered' THEN l.changed_at END)) m
  FROM orders o JOIN order_status_log l ON l.order_id=o.order_id WHERE $cond GROUP BY o.order_id HAVING MAX(l.status='Delivered')=1) t", $par);
$delRate = $k['n'] ? round($k['d'] / $k['n'] * 100) : 0;

$live = array_fill_keys($statuses, 0);
foreach (rows("SELECT status, COUNT(*) n FROM orders GROUP BY status") as $r) $live[$r['status']] = (int)$r['n'];

// Sales per day
$nd = $range === '1' ? 7 : ($range === 'all' ? 30 : (int)$range);
$byDay = [];
foreach (rows("SELECT DATE(created_at) d, COUNT(*) n, COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? GROUP BY DATE(created_at)", [date('Y-m-d 00:00:00', strtotime('-' . ($nd - 1) . ' day'))]) as $r) $byDay[$r['d']] = $r;
$days = []; $maxSales = 0;
for ($i = $nd - 1; $i >= 0; $i--) {
  $t = strtotime("-$i day"); $d = date('Y-m-d', $t); $row = $byDay[$d] ?? ['n' => 0, 's' => 0];
  $days[] = ['label' => date($nd > 14 ? 'j' : 'D j', $t), 'n' => (int)$row['n'], 's' => (float)$row['s'], 'full' => date('D, M j', $t), 'i' => $i];
  $maxSales = max($maxSales, (float)$row['s']);
}

$best = array_map(fn($r) => [$r['name'], (int)$r['q'], $r['q'] . ' sold · ₱' . number_format($r['s'])],
  rows("SELECT p.name, SUM(oi.qty) q, SUM(oi.qty*oi.unit_price) s FROM order_items oi JOIN orders o ON o.order_id=oi.order_id JOIN products p ON p.product_id=oi.product_id WHERE $cond GROUP BY p.product_id, p.name ORDER BY q DESC LIMIT 8", $par));
$wk = array_fill_keys([2, 3, 4, 5, 6, 7, 1], 0); $wn = [2 => 'Monday', 3 => 'Tuesday', 4 => 'Wednesday', 5 => 'Thursday', 6 => 'Friday', 7 => 'Saturday', 1 => 'Sunday'];
foreach (rows("SELECT DAYOFWEEK(o.created_at) d, COUNT(*) n FROM orders o WHERE $cond GROUP BY d", $par) as $r) $wk[(int)$r['d']] = (int)$r['n'];
$weekly = []; foreach ($wk as $d => $n) $weekly[] = [$wn[$d], $n, $n . ' orders'];
$pay  = array_map(fn($r) => [$r['payment_method'], (int)$r['n'], $r['n'] . ' orders'], rows("SELECT o.payment_method, COUNT(*) n FROM orders o WHERE $cond GROUP BY o.payment_method ORDER BY n DESC", $par));
$slot = array_map(fn($r) => [$r['delivery_slot'], (int)$r['n'], $r['n'] . ' orders'], rows("SELECT o.delivery_slot, COUNT(*) n FROM orders o WHERE $cond GROUP BY o.delivery_slot ORDER BY n DESC", $par));
$ty = rows("SELECT COALESCE(SUM(o.scheduled_for IS NOT NULL),0) a, COALESCE(SUM(o.scheduled_for IS NULL),0) b FROM orders o WHERE $cond", $par)[0];
$type = [['One-time orders', (int)$ty['b'], $ty['b'] . ' orders'], ['Auto-refill orders', (int)$ty['a'], $ty['a'] . ' orders']];
$topCust = rows("SELECT MAX(c.full_name) name, c.phone, COUNT(*) n, SUM(o.total) s FROM orders o JOIN customers c ON c.customer_id=o.customer_id WHERE $cond GROUP BY c.phone ORDER BY s DESC LIMIT 5", $par);
try {
  $activity = array_map(fn($r) => [$r['full_name'], (int)$r['n'], $r['n'] . ' updates'],
    rows("SELECT a.full_name, COUNT(*) n FROM order_status_log l JOIN accounts a ON a.account_id=l.changed_by WHERE l.status<>'Received'" . ($start ? " AND l.changed_at >= ?" : "") . " GROUP BY a.account_id, a.full_name ORDER BY n DESC LIMIT 8", $par));
} catch (Throwable $e) { $activity = null; }
$recent = rows("SELECT o.order_no, o.status, o.total, o.payment_method, o.created_at, o.scheduled_for, c.full_name,
  (SELECT GROUP_CONCAT(CONCAT(oi.qty,' x ',p.name) SEPARATOR ', ') FROM order_items oi JOIN products p ON p.product_id=oi.product_id WHERE oi.order_id=o.order_id) AS items
  FROM orders o JOIN customers c ON c.customer_id=o.customer_id ORDER BY o.order_id DESC LIMIT 12");
$team = rows("SELECT account_id, full_name, phone, role FROM accounts WHERE role IN ('admin','staff') ORDER BY role, account_id");

site_head('Admin dashboard', $me); ?>
<section><div class="wrap">
<div class="dash-top"><div><h2>Admin dashboard</h2>
<p class="lead">Analytics and reports for <?= h(strtolower($rangeLabels[$range])) ?>. This view is read-only: staff handle the orders.</p></div>
<div class="noprint" style="display:grid;gap:10px;justify-items:end">
<div class="range"><?php foreach ($rangeLabels as $key => $lab): ?><a href="admin.php?range=<?= h($key) ?>" class="<?= $range === (string)$key ? 'on' : '' ?>"><?= h($lab) ?></a><?php endforeach; ?></div>
<div class="range"><a href="admin.php?export=orders&amp;range=<?= h($range) ?>">Download orders (CSV)</a><a href="#" onclick="window.print();return false">Print report</a></div>
</div></div>
<?php if ($flash): ?><div class="flash" role="status"><?= h($flash) ?></div><?php endif; ?>

<div class="kpis">
<div class="kpi"><span>Sales</span><b>₱<?= number_format($k['s'], 2) ?></b><small><?= h($rangeLabels[$range]) ?></small></div>
<div class="kpi"><span>Orders</span><b><?= (int)$k['n'] ?></b><small><?= (int)$k['d'] ?> delivered (<?= $delRate ?>%)</small></div>
<div class="kpi"><span>Average order</span><b>₱<?= number_format($k['a'], 2) ?></b><small>per order</small></div>
<div class="kpi"><span>Gallons sold</span><b><?= $gal ?></b><small>refills and new gallons</small></div>
<div class="kpi"><span>Average time to deliver</span><b><?= h(mins_text($avgMin)) ?></b><small>order placed to delivered</small></div>
<div class="kpi"><span>Open orders now</span><b><?= $openNow ?></b><small>not yet delivered</small></div>
<div class="kpi"><span>New customers</span><b><?= $newCust ?></b><small>registered accounts</small></div>
<div class="kpi"><span>Active auto-refills</span><b><?= $autoOn ?></b><small>customers on a schedule</small></div>
</div>

<div class="grid2">
<div class="panel"><h3>Sales per day</h3>
<div class="vchart<?= $nd > 14 ? ' many' : '' ?>" role="img" aria-label="Sales per day for the last <?= $nd ?> days">
<?php foreach ($days as $d): $pct = $maxSales ? round($d['s'] / $maxSales * 100) : 0; ?>
<div class="vcol" title="<?= h($d['full']) ?>: ₱<?= number_format($d['s']) ?> · <?= $d['n'] ?> orders"><span class="vval"><?= $d['s'] ? '₱' . number_format($d['s']) : '' ?></span><div class="vbar" style="height:<?= $pct ?>%"></div><span class="vlab"><?= ($nd > 14 && $d['i'] % 5) ? '' : h($d['label']) ?></span></div>
<?php endforeach; ?></div>
<p class="muted" style="margin:8px 0 0;font-size:.85rem">Last <?= $nd ?> days. Hover a bar for details.</p></div>
<div class="panel"><h3>Orders right now</h3>
<?php hbars(array_map(fn($st) => [$st, $live[$st], (string)$live[$st]], $statuses)); ?>
<p class="muted" style="margin:10px 0 0;font-size:.85rem">All orders by their current step. Staff move them forward.</p></div>
</div>

<div class="grid2">
<div class="panel"><h3>Best-selling products</h3><?php hbars($best); ?></div>
<div class="panel"><h3>Busiest days of the week</h3><?php hbars($weekly); ?></div>
</div>

<div class="grid3">
<div class="panel"><h3>Payment methods</h3><?php hbars($pay); ?></div>
<div class="panel"><h3>Popular delivery times</h3><?php hbars($slot); ?></div>
<div class="panel"><h3>One-time vs auto-refill</h3><?php hbars($type); ?></div>
</div>

<div class="grid2">
<div class="panel"><h3>Top customers</h3>
<?php if (!$topCust): ?><p class="muted">No orders yet.</p><?php else: ?>
<div class="t-wrap"><table class="t"><tr><th>Customer</th><th>Orders</th><th>Spent</th></tr>
<?php foreach ($topCust as $c): ?><tr><td><?= h($c['name']) ?><br><span class="muted"><?= h($c['phone']) ?></span></td><td><?= (int)$c['n'] ?></td><td>₱<?= number_format($c['s'], 2) ?></td></tr><?php endforeach; ?>
</table></div><?php endif; ?></div>
<div class="panel"><h3>Staff activity</h3>
<?php if ($activity === null): ?><p class="muted">Run <code>database/add_dashboards.sql</code> once to see which staff member handled each order.</p>
<?php else: hbars($activity); ?><p class="muted" style="margin:10px 0 0;font-size:.85rem">Status updates made by each staff member in this period.</p><?php endif; ?></div>
</div>

<h3 style="margin:8px 0 12px">Recent orders</h3>
<div class="t-wrap"><table class="t"><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Placed</th></tr>
<?php foreach ($recent as $r): ?><tr><td><b><?= h($r['order_no']) ?></b><?php if ($r['scheduled_for']): ?> <span class="badge">Auto-refill</span><?php endif; ?></td>
<td><?= h($r['full_name']) ?></td><td><?= h($r['items']) ?></td><td>₱<?= number_format($r['total'], 2) ?></td><td><?= h($r['payment_method']) ?></td>
<td><span class="badge <?= h(explode(' ', $r['status'])[0]) ?>"><?= h($r['status']) ?></span></td><td><?= h($r['created_at']) ?></td></tr>
<?php endforeach; if (!$recent): ?><tr><td colspan="7">No orders yet.</td></tr><?php endif; ?>
</table></div>

<details class="staff"><summary>Team accounts (<?= count($team) ?>)</summary>
<p class="muted" style="font-size:.92rem;margin:8px 0 0"><b>Staff</b> prepare and deliver orders on the staff dashboard. <b>Admin</b> sees analytics and reports and manages these accounts.</p>
<div class="t-wrap" style="margin-top:10px"><table class="t"><tr><th>Name</th><th>Mobile</th><th>Role</th><th></th></tr>
<?php foreach ($team as $m): ?><tr><td><?= h($m['full_name']) ?></td><td><?= h($m['phone']) ?></td><td><span class="badge <?= $m['role'] === 'admin' ? 'Out' : 'Preparing' ?>"><?= $m['role'] === 'admin' ? 'Admin' : 'Staff' ?></span></td>
<td><?php if ((int)$m['account_id'] !== $me['id']): ?><form method="post" onsubmit="return confirm('Remove this person\'s access?')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="account_id" value="<?= (int)$m['account_id'] ?>"><button class="btn sm" name="remove_access" value="1">Remove access</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table></div>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
<p class="muted" style="font-size:.92rem;margin:14px 0 0">Add an account. If the mobile number already has a customer account, that account is given the role and keeps its password.</p>
<div class="staff-grid">
<div><label for="st_name">Full name</label><input id="st_name" name="st_name"></div>
<div><label for="st_phone">Mobile number</label><input id="st_phone" name="st_phone" inputmode="tel" required></div>
<div><label for="st_addr">Address</label><input id="st_addr" name="st_addr"></div>
<div><label for="st_pass">Password</label><input id="st_pass" name="st_pass" type="password" autocomplete="new-password"></div>
<div><label for="st_role">Role</label><select id="st_role" name="st_role"><option value="staff">Staff</option><option value="admin">Admin</option></select></div>
</div>
<button class="btn sm" name="add_staff" value="1" style="margin-top:14px">Save account</button></form></details>
</div></section>
<?php site_foot(); ?>
