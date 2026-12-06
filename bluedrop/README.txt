BlueDrop Water Refilling Station - setup (XAMPP)

1. Copy this folder to C:\xampp\htdocs\bluedrop (or your web root).
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin, click Import, choose database/schema.sql, and run it.
4. If your MySQL has a password, edit api/db.php.
5. Customer site:  http://localhost/bluedrop/index.html
   Staff page:     http://localhost/bluedrop/admin.php

Roles and dashboards
  customer - registers on the website, orders water, tracks orders, reorders, sets an auto-refill.
  staff    - Dashboard link opens staff.php. Staff are responsible for the orders: they mark each one
             Received > Preparing > Out for delivery > Delivered. Staff cannot see analytics or accounts.
  admin    - Dashboard link opens admin.php. Analytics and reports (sales, orders, best sellers, busiest days,
             staff activity, CSV download). Admins do not change order statuses. They manage team accounts.

First setup
1. In phpMyAdmin run database/add_staff_role.sql and database/add_dashboards.sql once
   (skip both on a fresh schema.sql import).
2. Open http://localhost/bluedrop/admin.php. While no admin exists it shows "Set up the first admin".
3. Log in from the website's Log in button. A "Dashboard" link appears in the menu.
4. Admins open Dashboard > Team accounts (bottom of the page) to add staff or other admins.

Auto-refill and one-tap Reorder
1. In phpMyAdmin run database/add_refill_features.sql once (skip on a fresh schema.sql import).
2. Customers: log in, then use "Order again" (top of the Order section) or the "Auto-refill" section.
3. Auto-refill orders are created on the chosen days. They are created when anyone opens the
   website or the staff dashboard that day. For reliable early-morning orders, add a daily task:
   Windows Task Scheduler > Create Basic Task > Daily at 5:00 AM > Start a program
     Program:   C:\xampp\php\php.exe
     Arguments: C:\xampp\htdocs\bluedrop\api\run_subscriptions.php
   The runner is safe to run many times: each schedule creates at most one order per day.
