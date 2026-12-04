-- Migration 090: Sobreaviso em minutos (HH:MM), carry-over de horas entre ciclos e oculto por competência

ALTER TABLE `ponto_controle_lancamentos`
  ADD COLUMN IF NOT EXISTS `total_sobreaviso_manual_min` INT DEFAULT NULL AFTER `total_sobreaviso_manual`,
  ADD COLUMN IF NOT EXISTS `carry_over_sobreaviso` TINYINT(1) NOT NULL DEFAULT 0 AFTER `total_sobreaviso_manual_min`,
  ADD COLUMN IF NOT EXISTS `carry_over_sobreaviso_min` INT NOT NULL DEFAULT 0 AFTER `carry_over_sobreaviso`,
  ADD COLUMN IF NOT EXISTS `carry_over_he` TINYINT(1) NOT NULL DEFAULT 0 AFTER `carry_over_sobreaviso_min`,
  ADD COLUMN IF NOT EXISTS `carry_over_he_min` INT NOT NULL DEFAULT 0 AFTER `carry_over_he`,
  ADD COLUMN IF NOT EXISTS `oculto` TINYINT(1) NOT NULL DEFAULT 0 AFTER `observacao`;
