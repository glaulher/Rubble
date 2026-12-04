-- Migration 089: Plantão (Escala Clima, Plantão Especial, Escala Chiller) e Controle de H.E. / Sobreaviso

ALTER TABLE `equipes`
  ADD COLUMN IF NOT EXISTS `contato` VARCHAR(50) DEFAULT NULL AFTER `contrato`;

CREATE TABLE IF NOT EXISTS `plantao_escalas` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `tipo` ENUM('clima', 'chiller') NOT NULL,
  `periodo_label` VARCHAR(60) NOT NULL DEFAULT 'Segunda - Segunda',
  `data_inicio` DATE NOT NULL,
  `data_fim` DATE NOT NULL,
  `equipe_id` INT DEFAULT NULL,
  `colaboradores_texto` VARCHAR(255) NOT NULL,
  `contato_equipe` VARCHAR(50) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_plantao_escalas_tipo_datas` (`tipo`, `data_inicio`, `data_fim`),
  KEY `idx_plantao_escalas_equipe` (`equipe_id`),
  CONSTRAINT `fk_plantao_escalas_equipe` FOREIGN KEY (`equipe_id`) REFERENCES `equipes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_plantao_escalas_created_by` FOREIGN KEY (`created_by`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `plantao_escala_colaboradores` (
  `escala_id` INT NOT NULL,
  `colaborador_id` INT NOT NULL,
  PRIMARY KEY (`escala_id`, `colaborador_id`),
  KEY `idx_pec_colaborador` (`colaborador_id`),
  CONSTRAINT `fk_pec_escala` FOREIGN KEY (`escala_id`) REFERENCES `plantao_escalas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pec_colaborador` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `plantao_especial` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `data` DATE NOT NULL,
  `horario_inicio` TIME NOT NULL,
  `horario_fim` TIME NOT NULL,
  `colaborador_id` INT DEFAULT NULL,
  `colaborador_nome` VARCHAR(150) NOT NULL,
  `observacao` VARCHAR(255) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_plantao_especial_data` (`data`),
  KEY `idx_plantao_especial_colab` (`colaborador_id`),
  CONSTRAINT `fk_plantao_especial_colab` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_plantao_especial_created_by` FOREIGN KEY (`created_by`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ponto_controle_lancamentos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `colaborador_id` INT NOT NULL,
  `competencia` CHAR(7) NOT NULL,
  `cc` VARCHAR(100) DEFAULT NULL,
  `total_horas_manual_min` INT DEFAULT NULL,
  `total_sobreaviso_manual` DECIMAL(6,2) DEFAULT NULL,
  `lancado` TINYINT(1) NOT NULL DEFAULT 0,
  `data_lancamento` DATE DEFAULT NULL,
  `data_prevista_pagamento` DATE DEFAULT NULL,
  `observacao` TEXT DEFAULT NULL,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_controle_colab_comp` (`colaborador_id`, `competencia`),
  KEY `idx_controle_competencia_lancado` (`competencia`, `lancado`),
  CONSTRAINT `fk_controle_colaborador` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
