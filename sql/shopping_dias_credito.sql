-- Plazo y vencimiento de créditos en compras a proveedores
-- Si dias_credito ya existe, ejecuta solo date_due / índice.

ALTER TABLE `shopping`
  ADD COLUMN `dias_credito` INT(11) NOT NULL DEFAULT 0 AFTER `credito`;

ALTER TABLE `shopping`
  ADD COLUMN `date_due` DATE NULL DEFAULT NULL AFTER `dias_credito`;

ALTER TABLE `shopping`
  ADD INDEX `idx_shopping_date_due` (`date_due`);
