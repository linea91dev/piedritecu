-- VNTJB1W9Z: crédito con estado 5 (Aplicado/Guardado) en lugar de 1 (Crédito activo)
-- También corrige otros créditos pendientes que quedaron en estado 5.

UPDATE `sales`
SET `estado` = 1
WHERE `code` = 'VNTJB1W9Z'
  AND `credito` = 1
  AND `status` = 1
  AND `estado` = 5;

-- Reparación general: créditos activos mal marcados como aplicado/guardado
UPDATE `sales`
SET `estado` = 1
WHERE `credito` = 1
  AND `status` = 1
  AND `estado` = 5
  AND IFNULL(`total_pagado`, 0) < IFNULL(`total`, 0);
