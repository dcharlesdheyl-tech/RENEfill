<?php
// Accounts with roles: ?action=me | register | login | logout
// Registration always creates a customer. Admin accounts are set in the database (see README).
session_start();
require 'db.php';
$action = $_GET['action'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$user = fn($a) => ['name' => $a['full_name'], 'phone' => $a['phone'], 'address' => $a['address'], 'role' => $a['role']];

try {
  if ($action === 'me') {
    if (empty($_SESSION['account_id'])) out(['user' => null]);
    $s = db()->prepare("SELECT full_name, phone, address, role FROM accounts WHERE account_id=?");
    $s->execute([$_SESSION['account_id']]); $a = $s->fetch();
    if ($a) $_SESSION['role'] = $a['role'];
    out(['user' => $a ? $user($a) : null]);
  }
  if ($action === 'logout') { unset($_SESSION['account_id'], $_SESSION['role']); out(['ok' => true]); }

  $phone = preg_replace('/\D/', '', $in['phone'] ?? '');
  $pass  = $in['password'] ?? '';
  if (strlen($phone) < 10 || strlen($phone) > 12) out(['error' => 'Enter a valid mobile number, for example 09171234567.'], 422);

  if ($action === 'register') {
    $name = trim($in['name'] ?? ''); $addr = trim($in['address'] ?? '');
    $role = 'customer';   // everyone who registers on the site is a customer
    if (strlen($name) < 2) out(['error' => 'Enter your full name.'], 422);
    if (strlen($addr) < 8) out(['error' => 'Enter a complete address.'], 422);
    if (strlen($pass) < 6) out(['error' => 'Use a password with at least 6 characters.'], 422);
    $c = db()->prepare("SELECT 1 FROM accounts WHERE phone=?"); $c->execute([$phone]);
    if ($c->fetch()) out(['error' => 'That mobile number already has an account. Log in instead.'], 409);
    db()->prepare("INSERT INTO accounts (full_name, phone, address, role, password_hash) VALUES (?,?,?,?,?)")
        ->execute([$name, $phone, $addr, $role, password_hash($pass, PASSWORD_DEFAULT)]);
    session_regenerate_id(true);
    $_SESSION['account_id'] = (int)db()->lastInsertId(); $_SESSION['role'] = $role;
    out(['user' => ['name' => $name, 'phone' => $phone, 'address' => $addr, 'role' => $role]]);
  }
  if ($action === 'login') {
    $s = db()->prepare("SELECT * FROM accounts WHERE phone=?"); $s->execute([$phone]); $a = $s->fetch();
    if (!$a || !password_verify($pass, $a['password_hash'])) out(['error' => 'Wrong mobile number or password.'], 401);
    session_regenerate_id(true);
    $_SESSION['account_id'] = (int)$a['account_id']; $_SESSION['role'] = $a['role'];
    out(['user' => $user($a)]);
  }
  out(['error' => 'Unknown action.'], 400);
} catch (Exception $e) { out(['error' => 'Database error. Run database/add_roles.sql in phpMyAdmin first.'], 500); }
