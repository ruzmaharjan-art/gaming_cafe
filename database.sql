-- Database creation
CREATE DATABASE IF NOT EXISTS `gaming_cafe_db`;
USE `gaming_cafe_db`;

-- Users table
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` VARCHAR(20) NOT NULL
);

-- Customers table
CREATE TABLE IF NOT EXISTS `customers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) DEFAULT NULL UNIQUE,
  `phone` VARCHAR(20) NOT NULL,
  `tier` VARCHAR(20) DEFAULT 'Standard',
  `balance` DECIMAL(10, 2) DEFAULT 0.00,
  `profile_image` VARCHAR(255) DEFAULT NULL
);

-- Stations table
CREATE TABLE IF NOT EXISTS `stations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(50) NOT NULL,
  `type` VARCHAR(100) NOT NULL,
  `status` VARCHAR(20) DEFAULT 'free',
  `user` VARCHAR(100) DEFAULT '-'
);

-- Bookings table
CREATE TABLE IF NOT EXISTS `bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer` VARCHAR(100) NOT NULL,
  `station` VARCHAR(100) NOT NULL,
  `date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `status` VARCHAR(20) DEFAULT 'Pending',
  `payment_id` INT DEFAULT NULL
);

-- Sessions table
CREATE TABLE IF NOT EXISTS `sessions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer` VARCHAR(100) NOT NULL,
  `station` VARCHAR(100) NOT NULL,
  `date` DATE NOT NULL,
  `start` VARCHAR(20) NOT NULL,
  `duration` VARCHAR(20) NOT NULL,
  `cost` DECIMAL(10, 2) DEFAULT 0.00,
  `status` VARCHAR(20) DEFAULT 'Active'
);

-- Payments table
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `inv` VARCHAR(20) NOT NULL,
  `customer` VARCHAR(100) NOT NULL,
  `amount` DECIMAL(10, 2) NOT NULL,
  `method` VARCHAR(20) NOT NULL,
  `gateway` VARCHAR(20) DEFAULT NULL,
  `transaction_uuid` VARCHAR(100) DEFAULT NULL,
  `transaction_id` VARCHAR(100) DEFAULT NULL,
  `paid_at` DATETIME DEFAULT NULL,
  `status` VARCHAR(20) DEFAULT 'Paid'
);

-- Insert initial customers
INSERT INTO `customers` (`name`, `email`, `phone`, `tier`, `balance`) VALUES
('Demo Customer', 'customer@gmail.com', '9800000005', 'Standard', 0.00),
('Alex Kim', 'alex@mail.com', '9800000001', 'Premium', 42.50),
('Jordan Lee', 'jordan@mail.com', '9800000002', 'Standard', 0.00),
('Sam Carter', 'sam@mail.com', '9800000003', 'Premium', 18.00),
('Riya Patel', 'riya@mail.com', '9800000004', 'Standard', 5.25);

-- Insert initial stations
INSERT INTO `stations` (`name`, `type`, `status`, `user`) VALUES
('Station 01', 'PC - RTX 4080', 'busy', 'Alex Kim'),
('Station 02', 'PC - RTX 4070', 'free', '-'),
('Station 03', 'Console - PS5', 'busy', 'Sam Carter'),
('Station 04', 'PC - RTX 4090', 'maint', '-'),
('Station 05', 'Console - Xbox', 'free', '-'),
('Station 06', 'PC - RTX 4070', 'busy', 'Riya Patel');

-- Insert initial bookings
INSERT INTO `bookings` (`customer`, `station`, `date`, `start_time`, `end_time`, `status`) VALUES
('Jordan Lee', 'Station 02', CURDATE(), '14:00:00', '16:00:00', 'Confirmed'),
('Riya Patel', 'Station 06', CURDATE(), '16:30:00', '18:00:00', 'Pending'),
('Alex Kim', 'Station 01', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', '12:00:00', 'Confirmed');

-- Insert initial sessions
INSERT INTO `sessions` (`customer`, `station`, `date`, `start`, `duration`, `cost`, `status`) VALUES
('Alex Kim', 'Station 01', CURDATE(), '13:05', '1h 42m', 17.00, 'Active'),
('Sam Carter', 'Station 03', CURDATE(), '12:30', '2h 17m', 22.83, 'Active'),
('Riya Patel', 'Station 06', CURDATE(), '11:00', '1h 05m', 10.83, 'Ended');

-- Insert initial payments
INSERT INTO `payments` (`inv`, `customer`, `amount`, `method`, `status`) VALUES
('#INV-1042', 'Alex Kim', 17.00, 'Card', 'Paid'),
('#INV-1041', 'Sam Carter', 22.83, 'Cash', 'Pending'),
('#INV-1040', 'Riya Patel', 10.83, 'Wallet', 'Paid'),
('#INV-1039', 'Jordan Lee', 31.00, 'Card', 'Paid');
