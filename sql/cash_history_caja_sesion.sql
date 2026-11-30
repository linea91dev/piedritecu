-- Vincula cada corte histórico con la sesión de caja
-- (también se aplica automáticamente vía ensure_caja_tables en PHP)
ALTER TABLE `cash_history`
  ADD COLUMN `caja_sesion_id` INT(11) NULL DEFAULT NULL AFTER `id`;

ALTER TABLE `cash_history`
  ADD INDEX `idx_cash_sesion` (`caja_sesion_id`);
