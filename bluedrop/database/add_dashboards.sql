-- Run ONCE in phpMyAdmin (database: bluedrop) for the separate staff and admin dashboards.
-- It records WHICH staff member changed each order status. Skip it if you import the newest schema.sql on a fresh database.
USE bluedrop;

ALTER TABLE order_status_log
  ADD COLUMN changed_by INT NULL AFTER status,
  ADD CONSTRAINT fk_log_staff FOREIGN KEY (changed_by) REFERENCES accounts(account_id) ON DELETE SET NULL;
