<?php
// Shared pieces of the staff and admin dashboards (session, role checks, page header and footer).
session_start();
require_once __DIR__ . '/lib.php';
try { run_due_subscriptions(); } catch (Throwable $e) { /* auto-refill tables not installed yet */ }

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

if (isset($_GET['logout'])) { unset($_SESSION['account_id'], $_SESSION['role']); header('Location: index.html'); exit; }

// The signed-in account, always read from the database.
function current_user() {
  static $u = false;
  if ($u !== false) return $u;
  $u = null;
  if (!empty($_SESSION['account_id'])) {
    $q = db()->prepare("SELECT account_id, role, full_name FROM accounts WHERE account_id=?");
    $q->execute([$_SESSION['account_id']]);
    if ($r = $q->fetch()) { $u = ['id' => (int)$r['account_id'], 'role' => $r['role'], 'name' => $r['full_name']]; $_SESSION['role'] = $r['role']; }
  }
  return $u;
}
function home_for($role) { return $role === 'admin' ? 'admin.php' : ($role === 'staff' ? 'staff.php' : 'index.html'); }

// Only accounts with this exact role may open the page. Everyone else is sent to the right place.
function require_role($role, $page) {
  $u = current_user();
  if (!$u) { header('Location: index.html?login=1&next=' . urlencode($page)); exit; }
  if ($u['role'] !== $role) { header('Location: ' . home_for($u['role'])); exit; }
  $_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(16));
  return $u;
}
function csrf_ok() { return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? ''); }

function site_head($title, $user = null) { ?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title) ?> – RENE Water Refilling Station</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;700;800&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="dash.css">
</head><body>
<header class="hero"><div class="wrap"><nav><a class="logo" href="index.html"><span class="drop"></span>RENE Refill</a><div>
<a class="keep" href="index.html#order">Order</a><a class="keep" href="index.html#track">Track</a><a href="index.html#system">About the system</a>
<?php if ($user): ?><a class="keep" href="<?= h(home_for($user['role'])) ?>">Dashboard</a><a class="keep" href="?logout=1" onclick="try{sessionStorage.removeItem('rene_landed')}catch(e){}">Log out</a><?php endif; ?>
</div></nav></div></header>
<?php if ($user): ?><script>try{sessionStorage.setItem('rene_landed','1')}catch(e){}</script><?php endif; ?>
<?php }

function site_foot() { ?>
<footer><div class="wrap">RENE Water Refilling Station · Online Ordering and Delivery System.</div></footer>
</body></html>
<?php }

function rows($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function one($sql, $p = [])  { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
