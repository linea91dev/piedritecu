-- Estado de suspensión IGSS en empleados (salario manual en planilla)
ALTER TABLE `admin`
  ADD COLUMN `igss_suspendido` TINYINT(1) NOT NULL DEFAULT 0 AFTER `complemento`;
