-- BlueDrop Water Refilling Station - MySQL / MariaDB (XAMPP)
CREATE DATABASE IF NOT EXISTS bluedrop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bluedrop;

CREATE TABLE customers (
  customer_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name   VARCHAR(100) NOT NULL,
  phone       VARCHAR(15)  NOT NULL,
  address     VARCHAR(255) NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (phone)
);

CREATE TABLE products (
  product_id  INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  description VARCHAR(255),
  price       DECIMAL(8,2) NOT NULL,
  is_gallon   TINYINT(1) NOT NULL DEFAULT 0,
  active      TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE accounts (
  account_id    INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  phone         VARCHAR(15)  NOT NULL UNIQUE,
  address       VARCHAR(255) NOT NULL,
  role          ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE subscriptions (
  subscription_id INT AUTO_INCREMENT PRIMARY KEY,
  account_id      INT NOT NULL UNIQUE,
  days            VARCHAR(27) NOT NULL,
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

CREATE TABLE orders (
  order_id       INT AUTO_INCREMENT PRIMARY KEY,
  order_no       VARCHAR(12) UNIQUE,
  customer_id    INT NOT NULL,
  account_id     INT NULL,
  subscription_id INT NULL,
  scheduled_for  DATE NULL,
  delivery_slot  VARCHAR(40) NOT NULL,
  payment_method VARCHAR(30) NOT NULL,
  subtotal       DECIMAL(9,2) NOT NULL,
  delivery_fee   DECIMAL(6,2) NOT NULL,
  total          DECIMAL(9,2) NOT NULL,
  status         ENUM('Received','Preparing','Out for delivery','Delivered') NOT NULL DEFAULT 'Received',
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
  UNIQUE KEY uq_sub_day (subscription_id, scheduled_for),
  FOREIGN KEY (account_id) REFERENCES accounts(account_id),
  FOREIGN KEY (subscription_id) REFERENCES subscriptions(subscription_id) ON DELETE SET NULL
);

CREATE TABLE order_items (
  item_id    INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT NOT NULL,
  product_id INT NOT NULL,
  qty        INT NOT NULL,
  unit_price DECIMAL(8,2) NOT NULL,
  FOREIGN KEY (order_id)   REFERENCES orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(product_id)
);

CREATE TABLE order_status_log (
  log_id     INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT NOT NULL,
  status     VARCHAR(20) NOT NULL,
  changed_by INT NULL,
  changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES accounts(account_id) ON DELETE SET NULL
);

INSERT INTO products (name, description, price, is_gallon) VALUES
('Slim gallon refill','5-gallon slim container, purified',25,1),
('Round gallon refill','5-gallon round container, purified',30,1),
('New gallon with water','Container and first refill included',220,1),
('1-liter bottles, case of 12','Ready-to-drink bottled water',150,0),
('500 ml bottles, case of 24','Ready-to-drink bottled water',190,0);
