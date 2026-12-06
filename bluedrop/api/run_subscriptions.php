<?php
// Creates today's auto-refill orders. Run daily with Windows Task Scheduler (see README.txt).
require_once __DIR__ . '/lib.php';
try { $n = run_due_subscriptions(); $msg = date('Y-m-d H:i') . " - auto-refill orders created: $n"; }
catch (Throwable $e) { $msg = 'Error: ' . $e->getMessage(); }
if (PHP_SAPI === 'cli') { echo $msg, PHP_EOL; } else { out(['result' => $msg]); }
