-- Run this ONCE in phpMyAdmin (database: bluedrop) if you already imported schema.sql earlier.
USE bluedrop;

CREATE TABLE accounts (
  account_id    INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  phone         VARCHAR(15)  NOT NULL UNIQUE,
  address       VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE orders
  ADD COLUMN account_id INT NULL AFTER customer_id,
  ADD CONSTRAINT fk_orders_account FOREIGN KEY (account_id) REFERENCES accounts(account_id);
