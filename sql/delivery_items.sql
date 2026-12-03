-- Líneas de producto por viaje/entrega parcial
CREATE TABLE IF NOT EXISTS `delivery_items` (
  `delivery_items_id` INT(11) NOT NULL AUTO_INCREMENT,
  `delivery_id` INT(11) NOT NULL,
  `delivery_code` VARCHAR(40) NOT NULL,
  `sale_code` VARCHAR(40) NOT NULL,
  `line_index` INT(11) NOT NULL DEFAULT 0,
  `product_id` INT(11) NOT NULL DEFAULT 0,
  `product_name` VARCHAR(255) NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`delivery_items_id`),
  KEY `idx_delivery_items_delivery` (`delivery_id`),
  KEY `idx_delivery_items_sale` (`sale_code`),
  KEY `idx_delivery_items_line` (`sale_code`, `line_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
