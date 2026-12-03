-- Plazo y vencimiento de créditos en ventas
ALTER TABLE `sales`
  ADD COLUMN `dias_credito` INT(11) NOT NULL DEFAULT 0 AFTER `credito`;

ALTER TABLE `sales`
  ADD COLUMN `date_due` DATE NULL DEFAULT NULL AFTER `dias_credito`;

ALTER TABLE `sales`
  ADD INDEX `idx_sales_date_due` (`date_due`);
