-- Run ONCE in phpMyAdmin (database: bluedrop) to add Auto-refill and one-tap Reorder.
-- Skip this file if you imported the newest schema.sql on a fresh database.
USE bluedrop;

CREATE TABLE subscriptions (
  subscription_id INT AUTO_INCREMENT PRIMARY KEY,
  account_id      INT NOT NULL UNIQUE,
  days            VARCHAR(27) NOT NULL,          -- for example 'Mon,Thu'
  delivery_slot   VARCHAR(40) NOT NULL,
  payment_method  VARCHAR(30) NOT NULL,
  address         VARCHAR(255) NOT NULL,
  active          TINYINT(1) NOT NULL DEFAULT 1,
  start_date      DATE NOT NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (account_id) REFERENCES accounts(account_id) ON DELETE CASCADE
);

CREATE TABLE subscription_items (
  item_id         INT AUTO_INCREMENT PRIMARY KEY,
  subscription_id INT NOT NULL,
  product_id      INT NOT NULL,
  qty             INT NOT NULL,
  FOREIGN KEY (subscription_id) REFERENCES subscriptions(subscription_id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(product_id)
);

ALTER TABLE orders
  ADD COLUMN subscription_id INT NULL AFTER account_id,
  ADD COLUMN scheduled_for DATE NULL AFTER subscription_id,
  ADD UNIQUE KEY uq_sub_day (subscription_id, scheduled_for),
  ADD CONSTRAINT fk_orders_sub FOREIGN KEY (subscription_id) REFERENCES subscriptions(subscription_id) ON DELETE SET NULL;
