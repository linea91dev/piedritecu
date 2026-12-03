-- Código alterno de productos
ALTER TABLE `products`
  ADD COLUMN `code_alt` VARCHAR(60) NULL DEFAULT NULL AFTER `code`;

ALTER TABLE `products`
  ADD INDEX `idx_products_code_alt` (`code_alt`);
