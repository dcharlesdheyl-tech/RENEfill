-- Run ONCE in phpMyAdmin (database: bluedrop) to add the separate 'staff' role.
-- Skip this file if you imported the newest schema.sql on a fresh database.
USE bluedrop;

ALTER TABLE accounts
  MODIFY role ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer';
