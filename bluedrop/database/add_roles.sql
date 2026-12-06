-- Run ONCE in phpMyAdmin (database: bluedrop) to add roles to accounts.
-- Skip this file if you imported the newest schema.sql on a fresh database.
USE bluedrop;

ALTER TABLE accounts
  ADD COLUMN role ENUM('customer','admin') NOT NULL DEFAULT 'customer' AFTER address;
