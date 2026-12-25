-- eSewa ePay v2 integration schema upgrade for an existing database.
-- New installs using the updated database.sql already include these columns.
USE `gaming_cafe_db`;

ALTER TABLE `bookings`
  ADD COLUMN `payment_id` INT NULL DEFAULT NULL;

ALTER TABLE `payments`
  ADD COLUMN `gateway` VARCHAR(20) NULL DEFAULT NULL AFTER `method`,
  ADD COLUMN `transaction_uuid` VARCHAR(100) NULL DEFAULT NULL AFTER `gateway`,
  ADD COLUMN `transaction_id` VARCHAR(100) NULL DEFAULT NULL AFTER `transaction_uuid`,
  ADD COLUMN `paid_at` DATETIME NULL DEFAULT NULL AFTER `transaction_id`;
