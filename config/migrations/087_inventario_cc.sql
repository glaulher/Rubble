-- 087_inventario_cc.sql
-- Adiciona coluna cc (Centro de Custo) à tabela inventario e cria tabela de opções gerenciadas

ALTER TABLE `inventario`
  ADD COLUMN IF NOT EXISTS `cc` VARCHAR(100) DEFAULT NULL AFTER `tecnico_nome`;

CREATE INDEX IF NOT EXISTS `idx_inventario_cc` ON `inventario` (`cc`);

CREATE TABLE IF NOT EXISTS `inventario_cc_options` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `valor` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventario_cc_valor` (`valor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
