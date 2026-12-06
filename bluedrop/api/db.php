<?php
// Database connection (XAMPP defaults). Change if your MySQL login differs.
$DB_HOST = 'localhost';
$DB_NAME = 'bluedrop';
$DB_USER = 'root';
$DB_PASS = '';


function db() {
  static $pdo = null;
  if (!$pdo) {
    global $DB_HOST, $DB_NAME, $DB_USER, $DB_PASS;
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  }
  return $pdo;
}

function out($data, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json');
  echo json_encode($data);
  exit;
}
