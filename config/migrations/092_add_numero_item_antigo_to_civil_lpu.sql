-- Migration 092: Adiciona numero_item_antigo em civil_lpu para rastreamento de itens apos atualizacao da LPU

ALTER TABLE `civil_lpu`
  ADD COLUMN IF NOT EXISTS `numero_item_antigo` INT(11) DEFAULT NULL AFTER `valor`,
  ADD INDEX IF NOT EXISTS `idx_civil_lpu_numero_item_antigo` (`numero_item_antigo`);
