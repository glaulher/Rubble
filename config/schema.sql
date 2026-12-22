-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: db:3306
-- Tempo de geração: 14/06/2026 às 20:38
-- Versão do servidor: 11.4.11-MariaDB-ubu2404
-- Versão do PHP: 8.3.31

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `manutencao`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `civil_lpu`
--

CREATE TABLE `civil_lpu` (
  `id` int(11) NOT NULL,
  `numero_item` int(11) NOT NULL,
  `descricao` mediumtext DEFAULT NULL,
  `unidade` varchar(50) DEFAULT NULL,
  `valor` decimal(10,2) DEFAULT NULL,
  `numero_item_antigo` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `cron_controle`
--

CREATE TABLE `cron_controle` (
  `id` int(11) NOT NULL,
  `ultima_execucao` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `enderecos`
--

CREATE TABLE `enderecos` (
  `id` int(11) NOT NULL,
  `local_do_endereco` varchar(150) DEFAULT NULL,
  `endereco` varchar(255) DEFAULT NULL,
  `uf` varchar(2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `equipamentos`
--

CREATE TABLE `equipamentos` (
  `id` int(11) NOT NULL,
  `local` varchar(100) DEFAULT NULL,
  `equipamento` varchar(100) DEFAULT NULL,
  `capacidade` decimal(10,2) DEFAULT NULL,
  `localidade` varchar(255) DEFAULT NULL,
  `endereco_id` int(11) DEFAULT NULL,
  `local_scm` varchar(100) DEFAULT NULL,
  `mercado` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `equipamento_precos`
--

CREATE TABLE `equipamento_precos` (
  `id` int(11) NOT NULL,
  `nome` varchar(50) NOT NULL,
  `equipamento_pattern` varchar(100) DEFAULT NULL,
  `locais_especiais` text DEFAULT NULL,
  `mercado` varchar(50) DEFAULT NULL,
  `valor` decimal(12,2) NOT NULL,
  `ativo` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `material_chiller_lpu`
--

CREATE TABLE `material_chiller_lpu` (
  `id` int(11) NOT NULL,
  `numero_item` int(11) NOT NULL,
  `descricao` mediumtext DEFAULT NULL,
  `unidade` varchar(50) DEFAULT NULL,
  `valor` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `material_clima_lpu`
--

CREATE TABLE `material_clima_lpu` (
  `id` int(11) NOT NULL,
  `numero_item` int(11) NOT NULL,
  `descricao` mediumtext DEFAULT NULL,
  `unidade` varchar(50) DEFAULT NULL,
  `valor` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `preventive_cycle_items`
--

CREATE TABLE `preventive_cycle_items` (
  `id` int(11) NOT NULL,
  `ciclo` varchar(7) NOT NULL COMMENT 'YYYY-MM',
  `equipamento_id` int(11) NOT NULL,
  `observacao` text DEFAULT NULL,
  `scm_number` varchar(100) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `pv`
--

CREATE TABLE `pv` (
  `id` int(11) NOT NULL,
  `numero_pv` varchar(10) NOT NULL,
  `data` date DEFAULT NULL,
  `ciclo` varchar(7) DEFAULT NULL,
  `local` varchar(255) NOT NULL,
  `obs` text DEFAULT NULL,
  `ral` varchar(100) DEFAULT NULL,
  `equipamento_id` int(11) DEFAULT NULL,
  `created_at` datetime NULL DEFAULT current_timestamp(),
  `updated_at` datetime NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `ultimo_assunto_email` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `pv_item`
--

CREATE TABLE `pv_item` (
  `id` int(11) NOT NULL,
  `pv_id` int(11) NOT NULL,
  `lpu_origem` varchar(50) DEFAULT NULL,
  `descricao_lpu` text DEFAULT NULL,
  `descricao` text DEFAULT NULL,
  `numero_item` int(11) DEFAULT NULL,
  `quantidade` decimal(10,2) DEFAULT NULL,
  `valor` decimal(10,2) DEFAULT NULL,
  `valor_total` decimal(10,2) DEFAULT NULL,
  `bdi` decimal(5,2) DEFAULT NULL,
  `valor_flpu` decimal(10,2) DEFAULT NULL,
  `fatura` enum('flpu','lpu') DEFAULT NULL,
  `scm` varchar(100) DEFAULT NULL,
  `laudo` varchar(30) DEFAULT NULL,
  `filtro_data` text DEFAULT NULL COMMENT 'JSON com dados do calculo de filtro',
  `status` varchar(50) NOT NULL DEFAULT 'Aguardando envio',
  `orcamento` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `pv_os`
--

CREATE TABLE `pv_os` (
  `pv_id` int(11) NOT NULL,
  `registro_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `rate_limits`
--

CREATE TABLE `rate_limits` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `endpoint` varchar(100) NOT NULL,
  `window_start` datetime NOT NULL,
  `attempt_count` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `registros`
--

CREATE TABLE `registros` (
  `id` int(11) NOT NULL,
  `os` varchar(50) DEFAULT NULL,
  `data` date DEFAULT NULL,
  `equipe` varchar(100) DEFAULT NULL,
  `obs` mediumtext DEFAULT NULL,
  `material` varchar(50) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `step` varchar(100) DEFAULT NULL,
  `responsavel` varchar(100) DEFAULT NULL,
  `prioridade` varchar(20) DEFAULT NULL,
  `data_concluido` date DEFAULT NULL,
  `data_planejada` date DEFAULT NULL,
  `data_real_inicio` date DEFAULT NULL,
  `data_prevista_conclusao` date DEFAULT NULL,
  `data_pv_enviada` date DEFAULT NULL,
  `data_pv_aprovada` date DEFAULT NULL,
  `equipamento_id` int(11) DEFAULT NULL,
  `notificacao_enviada` tinyint(1) DEFAULT 0,
  `origin` enum('ticket','planning') NOT NULL DEFAULT 'ticket',
  `tipo` enum('preventiva','corretiva') NOT NULL DEFAULT 'preventiva',
  `sla_days` int DEFAULT NULL,
  `sla_include_saturday` tinyint(1) DEFAULT 0,
  `sla_include_sunday` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FK constraint added via migration 036:
-- ALTER TABLE registros ADD CONSTRAINT fk_registros_equipamento FOREIGN KEY (equipamento_id) REFERENCES equipamentos(id);

-- --------------------------------------------------------

--
-- Estrutura para tabela `os_field_options`
--

CREATE TABLE `os_field_options` (
  `id` int(11) NOT NULL,
  `campo` enum('responsavel','step') NOT NULL,
  `valor` varchar(100) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `scm`
--

CREATE TABLE `scm` (
  `id` int(11) NOT NULL,
  `scm` varchar(100) NOT NULL,
  `data` date DEFAULT NULL,
  `atividade` text DEFAULT NULL,
  `site` varchar(100) DEFAULT NULL,
  `cidade` varchar(100) DEFAULT NULL,
  `data_execucao` date DEFAULT NULL,
  `data_validacao` date DEFAULT NULL,
  `medicao` varchar(100) DEFAULT NULL,
  `origem` varchar(100) DEFAULT NULL,
  `segmento` varchar(100) DEFAULT NULL,
  `abertura` varchar(100) DEFAULT NULL,
  `obs` text DEFAULT NULL,
  `equipamento_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `scm_items`
--

CREATE TABLE `scm_items` (
  `id` int(11) NOT NULL,
  `scm_id` int(11) NOT NULL,
  `servico` text DEFAULT NULL,
  `unidade` varchar(50) DEFAULT NULL,
  `valor` decimal(12,2) DEFAULT NULL,
  `qtde_execucao` decimal(12,3) DEFAULT NULL,
  `subtotal_execucao` decimal(12,2) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `servico_chiller_lpu`
--

CREATE TABLE `servico_chiller_lpu` (
  `id` int(11) NOT NULL,
  `numero_item` int(11) NOT NULL,
  `descricao` mediumtext DEFAULT NULL,
  `unidade` varchar(50) DEFAULT NULL,
  `valor` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `servico_clima_lpu`
--

CREATE TABLE `servico_clima_lpu` (
  `id` int(11) NOT NULL,
  `numero_item` int(11) NOT NULL,
  `descricao` mediumtext DEFAULT NULL,
  `unidade` varchar(50) DEFAULT NULL,
  `valor` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nome` varchar(100) NOT NULL,
  `role` enum('admin','supervisor','coordenador','gerente','administrativo','cliente') NOT NULL DEFAULT 'cliente',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `civil_lpu`
--
ALTER TABLE `civil_lpu`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_item` (`numero_item`),
  ADD KEY `idx_civil_lpu_numero_item_antigo` (`numero_item_antigo`);

--
-- Índices de tabela `cron_controle`
--
ALTER TABLE `cron_controle`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `enderecos`
--
ALTER TABLE `enderecos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_enderecos_local_do_endereco` (`local_do_endereco`);

--
-- Índices de tabela `equipamentos`
--
ALTER TABLE `equipamentos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_equipamentos_endereco` (`endereco_id`),
  ADD KEY `idx_equipamentos_local_equipamento` (`local`,`equipamento`),
  ADD KEY `idx_equipamentos_local_scm` (`local_scm`),
  ADD KEY `idx_equipamentos_mercado` (`mercado`);
ALTER TABLE `equipamentos` ADD FULLTEXT KEY `ft_equipamentos_search` (`local`,`equipamento`,`localidade`);

--
-- Índices de tabela `equipamento_precos`
--
ALTER TABLE `equipamento_precos`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `material_chiller_lpu`
--
ALTER TABLE `material_chiller_lpu`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_item` (`numero_item`);

--
-- Índices de tabela `material_clima_lpu`
--
ALTER TABLE `material_clima_lpu`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_item` (`numero_item`);

--
-- Índices de tabela `preventive_cycle_items`
--
ALTER TABLE `preventive_cycle_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_ciclo_equip` (`ciclo`,`equipamento_id`),
  ADD KEY `fk_preventive_cycle_equipamento` (`equipamento_id`),
  ADD KEY `idx_pci_scm_number` (`scm_number`);

--
-- Índices de tabela `pv`
--
ALTER TABLE `pv`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_pv` (`numero_pv`),
  ADD KEY `equipamento_id` (`equipamento_id`),
  ADD KEY `idx_pv_local` (`local`),
  ADD KEY `idx_pv_ciclo` (`ciclo`);

--
-- Índices de tabela `pv_item`
--
ALTER TABLE `pv_item`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_pv_item_pv` (`pv_id`),
  ADD KEY `idx_pv_item_pv_status` (`pv_id`,`status`),
  ADD KEY `idx_pv_item_scm` (`scm`);

--
-- Índices de tabela `pv_os`
--
ALTER TABLE `pv_os`
  ADD PRIMARY KEY (`pv_id`,`registro_id`),
  ADD KEY `idx_pv_os_registro` (`registro_id`);

--
-- Índices de tabela `rate_limits`
--
ALTER TABLE `rate_limits`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_rate_limit` (`ip_address`,`endpoint`,`window_start`);

--
-- Índices de tabela `registros`
--
ALTER TABLE `registros`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_registros_os_equip` (`os`,`equipamento_id`),
  ADD KEY `idx_registros_status` (`status`),
  ADD KEY `idx_registros_data` (`data`),
  ADD KEY `idx_registros_equipamento_search` (`equipamento_id`,`status`,`os`);

--
-- Índices de tabela `scm`
--
ALTER TABLE `scm`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_scm_code` (`scm`),
  ADD KEY `idx_scm_equipamento` (`equipamento_id`),
  ADD KEY `idx_scm_site` (`site`);

--
-- Índices de tabela `scm_items`
--
ALTER TABLE `scm_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_scm_items_scm_status` (`scm_id`, `status`),
  ADD FULLTEXT KEY `ft_scm_items_servico` (`servico`);

--
-- Índices de tabela `servico_chiller_lpu`
--
ALTER TABLE `servico_chiller_lpu`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_item` (`numero_item`);

--
-- Índices de tabela `servico_clima_lpu`
--
ALTER TABLE `servico_clima_lpu`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_item` (`numero_item`);

--
-- Índices de tabela `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `civil_lpu`
--
ALTER TABLE `civil_lpu`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `cron_controle`
--
ALTER TABLE `cron_controle`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `enderecos`
--
ALTER TABLE `enderecos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `equipamentos`
--
ALTER TABLE `equipamentos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `equipamento_precos`
--
ALTER TABLE `equipamento_precos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `material_chiller_lpu`
--
ALTER TABLE `material_chiller_lpu`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `material_clima_lpu`
--
ALTER TABLE `material_clima_lpu`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `preventive_cycle_items`
--
ALTER TABLE `preventive_cycle_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `pv`
--
ALTER TABLE `pv`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `pv_item`
--
ALTER TABLE `pv_item`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `rate_limits`
--
ALTER TABLE `rate_limits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `registros`
--
ALTER TABLE `registros`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `scm`
--
ALTER TABLE `scm`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `scm_items`
--
ALTER TABLE `scm_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `servico_chiller_lpu`
--
ALTER TABLE `servico_chiller_lpu`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `servico_clima_lpu`
--
ALTER TABLE `servico_clima_lpu`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `equipamentos`
--
ALTER TABLE `equipamentos`
  ADD CONSTRAINT `fk_equipamentos_endereco` FOREIGN KEY (`endereco_id`) REFERENCES `enderecos` (`id`);

--
-- Restrições para tabelas `registros`
--
ALTER TABLE `registros`
  ADD CONSTRAINT `fk_registros_equipamento` FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos` (`id`);

--
-- Restrições para tabelas `preventive_cycle_items`
--
ALTER TABLE `preventive_cycle_items`
  ADD CONSTRAINT `fk_preventive_cycle_equipamento` FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `pv`
--
ALTER TABLE `pv`
  ADD CONSTRAINT `pv_ibfk_1` FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos` (`id`);

--
-- Restrições para tabelas `pv_item`
--
ALTER TABLE `pv_item`
  ADD CONSTRAINT `fk_pv_item_pv` FOREIGN KEY (`pv_id`) REFERENCES `pv` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `pv_os`
--
ALTER TABLE `pv_os`
  ADD CONSTRAINT `fk_pv_os_pv` FOREIGN KEY (`pv_id`) REFERENCES `pv` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pv_os_registro` FOREIGN KEY (`registro_id`) REFERENCES `registros` (`id`);

--
-- Restrições para tabelas `scm`
--
ALTER TABLE `scm`
  ADD CONSTRAINT `fk_scm_equipamento` FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `scm_items`
--
ALTER TABLE `scm_items`
  ADD CONSTRAINT `fk_scm_items_scm` FOREIGN KEY (`scm_id`) REFERENCES `scm` (`id`) ON DELETE CASCADE;

-- --------------------------------------------------------

--
-- Estrutura para tabela `planejamento_datas`
-- Permite que uma atividade corretiva (registros) apareça em múltiplas datas
--

CREATE TABLE IF NOT EXISTS `planejamento_datas` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `registro_id`     INT NOT NULL,
  `data_planejada`  DATE NOT NULL,
  `sort_order`      INT NOT NULL DEFAULT 0,
  `sla_day_number`  INT DEFAULT 0,
  `created_at`      DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`registro_id`) REFERENCES `registros` (`id`) ON DELETE CASCADE,
  UNIQUE KEY `uk_registro_data` (`registro_id`, `data_planejada`),
  KEY `idx_pd_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- atividades_preventivas — Atividades preventivas/adm planejadas (migration 039 + 042/043/046/067)
CREATE TABLE IF NOT EXISTS `atividades_preventivas` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `site`                VARCHAR(100) NOT NULL,
  `data_planejada`      DATE NOT NULL,
  `ticket`              VARCHAR(50),
  `equipe`              VARCHAR(100),
  `status`              VARCHAR(50) NOT NULL DEFAULT 'Planejado',
  `qtd_executada`       INT UNSIGNED NULL,
  `obs`                 TEXT,
  `tipo`                ENUM('preventiva','adm') NOT NULL DEFAULT 'preventiva',
  `sort_order`          INT NOT NULL DEFAULT 0,
  `sla_days`            INT DEFAULT NULL,
  `sla_include_saturday` TINYINT(1) DEFAULT 0,
  `sla_include_sunday`  TINYINT(1) DEFAULT 0,
  `sla_day_number`      INT DEFAULT 0,
  `sla_group_id`        INT NULL,
  `created_at`          DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_ap_site` (`site`),
  KEY `idx_ap_status` (`status`),
  KEY `idx_ap_data_planejada` (`data_planejada`),
  KEY `idx_ap_tipo` (`tipo`),
  KEY `idx_ap_sla_group` (`sla_group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- user_activity — Rastreio de atividade de usuários online (migration 041 + 046)
CREATE TABLE IF NOT EXISTS `user_activity` (
  `user_id`       INT NOT NULL PRIMARY KEY,
  `username`      VARCHAR(50) NOT NULL,
  `nome`          VARCHAR(100) NOT NULL,
  `role`          VARCHAR(20) NOT NULL,
  `last_activity` DATETIME NOT NULL,
  `ip_address`    VARCHAR(45) DEFAULT NULL,
  INDEX `idx_user_activity` (`last_activity`),
  CONSTRAINT `fk_user_activity_user` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- sla_extensions — Extensões de SLA justificadas (migration 043)
CREATE TABLE IF NOT EXISTS `sla_extensions` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `registro_id`   INT DEFAULT NULL,
  `preventiva_id` INT DEFAULT NULL,
  `tipo`          ENUM('corretiva','preventiva') NOT NULL,
  `extra_days`    INT NOT NULL,
  `justification` VARCHAR(100) NOT NULL,
  `created_at`    DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`registro_id`) REFERENCES `registros` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- filtro_trocas — Troca de Filtros (migrations 051 + 054)
CREATE TABLE IF NOT EXISTS `filtro_trocas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `local` VARCHAR(100) NOT NULL,
  `equipamento` VARCHAR(120) NOT NULL,
  `uf` VARCHAR(2) NOT NULL DEFAULT 'RJ',
  `regiao` VARCHAR(50) NOT NULL DEFAULT 'RJ',
  `tamanho` VARCHAR(50) NOT NULL DEFAULT '',
  `qtd` INT NOT NULL DEFAULT 1,
  `os` VARCHAR(50) DEFAULT NULL,
  `data_troca` DATE NULL,
  `data_proxima_troca` DATE NULL,
  `intervalo_meses` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- email_processed — Email approval watcher dedup
CREATE TABLE IF NOT EXISTS `email_processed` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `uid` INT UNSIGNED NOT NULL,
  `mailbox` VARCHAR(190) NOT NULL DEFAULT '',
  `pv_number` VARCHAR(10) NOT NULL,
  `approved` TINYINT(1) NOT NULL DEFAULT 0,
  `processed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_email_mailbox_uid` (`mailbox`, `uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- inventario — Custódia e controle de ferramentas, veículos e equipamentos
CREATE TABLE IF NOT EXISTS `inventario` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `categoria` enum('veiculo','ferramenta','material','celular_ti','equipamento','outros') NOT NULL DEFAULT 'ferramenta',
  `tecnico_nome` varchar(100) NOT NULL,
  `cc` varchar(100) DEFAULT NULL,
  `material_nome` varchar(150) NOT NULL,
  `modelo` varchar(100) NOT NULL,
  `serial` varchar(100) NOT NULL,
  `data_retirada` date NOT NULL,
  `data_devolucao` date DEFAULT NULL,
  `status` enum('em_posse','devolvido') NOT NULL DEFAULT 'em_posse',
  `observacoes` text DEFAULT NULL,
  `fotos` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_inventario_status` (`status`),
  KEY `idx_inventario_categoria` (`categoria`),
  KEY `idx_inventario_tecnico` (`tecnico_nome`),
  KEY `idx_inventario_cc` (`cc`),
  KEY `idx_inventario_serial` (`serial`),
  CONSTRAINT `fk_inventario_created_by` FOREIGN KEY (`created_by`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- inventario_cc_options — Opções gerenciadas de Centro de Custo (CC) do inventário (migration 087)
CREATE TABLE IF NOT EXISTS `inventario_cc_options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `valor` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventario_cc_valor` (`valor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- access_logs — Registro de acessos e logins (migration 063)
CREATE TABLE IF NOT EXISTS `access_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `username` VARCHAR(100) NOT NULL,
  `nome` VARCHAR(100) NULL,
  `role` VARCHAR(50) NULL,
  `event_type` ENUM('login_success', 'login_failed', 'logout') NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(255) NULL,
  `failure_reason` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_access_logs_created` (`created_at`),
  INDEX `idx_access_logs_user` (`user_id`),
  INDEX `idx_access_logs_ip` (`ip_address`),
  INDEX `idx_access_logs_event` (`event_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- audit_logs — Trilha de auditoria e controle de alterações (migration 063)
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `username` VARCHAR(100) NOT NULL,
  `nome` VARCHAR(100) NULL,
  `role` VARCHAR(50) NULL,
  `module` VARCHAR(50) NOT NULL,
  `action` ENUM('create', 'update', 'delete', 'status_change', 'import', 'email') NOT NULL,
  `record_id` VARCHAR(50) NULL,
  `summary` VARCHAR(255) NOT NULL,
  `old_values` LONGTEXT NULL,
  `new_values` LONGTEXT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_logs_created` (`created_at`),
  INDEX `idx_audit_logs_user` (`user_id`),
  INDEX `idx_audit_logs_module` (`module`),
  INDEX `idx_audit_logs_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- token_blacklist — Tokens JWT revogados por logout
CREATE TABLE IF NOT EXISTS `token_blacklist` (
  `jti` VARCHAR(64) NOT NULL PRIMARY KEY,
  `expires_at` DATETIME NOT NULL,
  INDEX `idx_token_blacklist_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- diario_atividades — Diário de Atividades executadas (Migration 064, 065, 081, 082)
CREATE TABLE IF NOT EXISTS `diario_atividades` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `site` VARCHAR(100) DEFAULT NULL,
  `equipamento_id` INT DEFAULT NULL,
  `localidade` VARCHAR(100) DEFAULT NULL,
  `os` VARCHAR(50) DEFAULT NULL,
  `data` DATE DEFAULT NULL,
  `hora_inicio` TIME DEFAULT NULL,
  `hora_saida` TIME DEFAULT NULL,
  `categoria` ENUM('corretiva','preventiva','emergencial','administrativa') DEFAULT NULL,
  `status` VARCHAR(50) DEFAULT NULL,
  `equipe` VARCHAR(100) DEFAULT NULL,
  `tecnico` VARCHAR(100) DEFAULT NULL,
  `placa` VARCHAR(30) DEFAULT NULL,
  `obs` MEDIUMTEXT DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT NULL,
  INDEX `idx_diario_data` (`data`),
  INDEX `idx_diario_status` (`status`),
  INDEX `idx_diario_categoria` (`categoria`),
  INDEX `idx_diario_equipe` (`equipe`),
  INDEX `idx_diario_tecnico` (`tecnico`),
  INDEX `idx_diario_placa` (`placa`),
  INDEX `idx_diario_site` (`site`),
  INDEX `idx_diario_os` (`os`),
  INDEX `idx_diario_created_by` (`created_by`),
  FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`created_by`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migration 066, 080 & 089: Cadastro de equipes
CREATE TABLE IF NOT EXISTS `equipes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(100) NOT NULL,
  `tecnico` VARCHAR(100) DEFAULT NULL,
  `placa` VARCHAR(30) DEFAULT NULL,
  `veiculo` VARCHAR(50) DEFAULT NULL,
  `contrato` VARCHAR(50) DEFAULT NULL,
  `contato` VARCHAR(50) DEFAULT NULL,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_equipes_nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migration 064: Termos de Responsabilidade e Cautela com Assinatura Digital
CREATE TABLE IF NOT EXISTS `termos_responsabilidade` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `codigo` VARCHAR(30) NOT NULL UNIQUE,
  `emissor_id` INT NULL,
  `entregue_por` VARCHAR(100) NOT NULL,
  `tecnico_nome` VARCHAR(100) NOT NULL,
  `tecnico_documento` VARCHAR(30) NULL,
  `tecnico_telefone` VARCHAR(25) NULL,
  `status` ENUM('pendente', 'assinado', 'devolvido_parcial', 'devolvido', 'cancelado') NOT NULL DEFAULT 'pendente',
  `token_assinatura` VARCHAR(64) NOT NULL UNIQUE,
  `token_expira_em` DATETIME NOT NULL,
  `assinatura_imagem` LONGTEXT NULL,
  `assinado_em` DATETIME NULL,
  `assinado_ip` VARCHAR(45) NULL,
  `assinado_user_agent` TEXT NULL,
  `observacoes` TEXT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_termos_status` (`status`),
  INDEX `idx_termos_tecnico` (`tecnico_nome`),
  CONSTRAINT `fk_termos_emissor` FOREIGN KEY (`emissor_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `termo_itens` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `termo_id` INT NOT NULL,
  `inventario_id` INT NULL,
  `material_nome` VARCHAR(150) NOT NULL,
  `modelo` VARCHAR(100) NOT NULL,
  `serial` VARCHAR(100) NOT NULL,
  `status_item` ENUM('em_posse', 'devolvido') NOT NULL DEFAULT 'em_posse',
  `data_devolucao` DATE NULL,
  `observacao_devolucao` TEXT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_termo_itens_termo` (`termo_id`),
  INDEX `idx_termo_itens_inventario` (`inventario_id`),
  CONSTRAINT `fk_termo_itens_termo` FOREIGN KEY (`termo_id`) REFERENCES `termos_responsabilidade` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_termo_itens_inventario` FOREIGN KEY (`inventario_id`) REFERENCES `inventario` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `solicitacao_compra`
--

CREATE TABLE IF NOT EXISTS `solicitacao_compra` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `numero_sm` varchar(50) DEFAULT NULL,
  `titulo_email` varchar(255) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'solicitada_cotacao',
  `site` varchar(100) NOT NULL,
  `equipamento_id` int(11) DEFAULT NULL,
  `equipamento_texto` varchar(150) DEFAULT NULL,
  `numero_sc` varchar(50) DEFAULT NULL,
  `numero_os` varchar(50) DEFAULT NULL,
  `numero_pc` varchar(50) DEFAULT NULL,
  `numero_pv` varchar(50) DEFAULT NULL,
  `valor_sc` decimal(12,2) DEFAULT NULL,
  `data` date NOT NULL,
  `data_status` date NOT NULL,
  `sla_dias` int(11) DEFAULT NULL,
  `observacao` text DEFAULT NULL,
  `sla_notificado_em` datetime DEFAULT NULL,
  `sla_notificado_data_status` date DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_solicitacao_compra_sm` (`numero_sm`),
  UNIQUE KEY `uk_solicitacao_compra_sc` (`numero_sc`),
  KEY `idx_solicitacao_compra_status` (`status`),
  KEY `idx_solicitacao_compra_site` (`site`),
  KEY `idx_solicitacao_compra_data_status` (`data_status`),
  KEY `idx_solicitacao_compra_numero_pv` (`numero_pv`),
  KEY `idx_solicitacao_compra_numero_os` (`numero_os`),
  CONSTRAINT `fk_solicitacao_compra_equipamento`
    FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `estoque_materiais`
--

CREATE TABLE IF NOT EXISTS `estoque_materiais` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `status` VARCHAR(30) NOT NULL DEFAULT 'em_estoque',
  `material_descricao` VARCHAR(255) NOT NULL,
  `quantidade` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `unidade` VARCHAR(20) NOT NULL DEFAULT 'UN',
  `preco_compra` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `data_entrada` DATE NOT NULL,
  `fornecedor_nf` VARCHAR(150) DEFAULT NULL,
  `site` VARCHAR(100) NOT NULL,
  `observacoes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_estoque_status` (`status`),
  KEY `idx_estoque_site` (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `estoque_saidas`
--

CREATE TABLE IF NOT EXISTS `estoque_saidas` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `estoque_material_id` INT(11) NOT NULL,
  `quantidade_saida` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `data_saida` DATE NOT NULL,
  `tecnico_nome` VARCHAR(100) DEFAULT NULL,
  `numero_os` VARCHAR(50) DEFAULT NULL,
  `site` VARCHAR(100) NOT NULL,
  `equipamento_id` INT(11) DEFAULT NULL,
  `equipamento_texto` VARCHAR(150) DEFAULT NULL,
  `numero_pv` VARCHAR(50) DEFAULT NULL,
  `pv_item_id` INT(11) DEFAULT NULL,
  `preco_venda` DECIMAL(12,2) DEFAULT NULL,
  `observacoes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_saidas_material` (`estoque_material_id`),
  KEY `idx_saidas_site` (`site`),
  KEY `idx_saidas_numero_pv` (`numero_pv`),
  KEY `idx_saidas_pv_item` (`pv_item_id`),
  KEY `idx_saidas_equipamento` (`equipamento_id`),
  CONSTRAINT `fk_saidas_material` FOREIGN KEY (`estoque_material_id`) REFERENCES `estoque_materiais` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_saidas_equipamento` FOREIGN KEY (`equipamento_id`) REFERENCES `equipamentos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_saidas_pv_item` FOREIGN KEY (`pv_item_id`) REFERENCES `pv_item` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `ponto_uploads`
--

CREATE TABLE IF NOT EXISTS `ponto_uploads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nome_arquivo` varchar(255) NOT NULL,
  `total_colaboradores` int(11) DEFAULT 0,
  `total_registros` int(11) DEFAULT 0,
  `status` varchar(50) DEFAULT 'CONCLUIDO',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `ponto_colaboradores`
--

CREATE TABLE IF NOT EXISTS `ponto_colaboradores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `matricula` varchar(50) NOT NULL,
  `nome` varchar(255) NOT NULL,
  `cc` varchar(100) DEFAULT NULL,
  `funcao` varchar(150) DEFAULT NULL,
  `turno` varchar(100) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ponto_colaborador_matricula` (`matricula`),
  KEY `idx_ponto_colaborador_nome` (`nome`),
  KEY `idx_ponto_colaborador_cc` (`cc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `ponto_registros`
--

CREATE TABLE IF NOT EXISTS `ponto_registros` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `colaborador_id` int(11) NOT NULL,
  `data` date NOT NULL,
  `dia_semana` varchar(20) DEFAULT NULL,
  `e1` varchar(10) DEFAULT NULL,
  `s1` varchar(10) DEFAULT NULL,
  `e2` varchar(10) DEFAULT NULL,
  `s2` varchar(10) DEFAULT NULL,
  `e3` varchar(10) DEFAULT NULL,
  `s3` varchar(10) DEFAULT NULL,
  `e4` varchar(10) DEFAULT NULL,
  `s4` varchar(10) DEFAULT NULL,
  `he` varchar(10) DEFAULT NULL,
  `he_min` int(11) DEFAULT 0,
  `absent` varchar(10) DEFAULT NULL,
  `absent_min` int(11) DEFAULT 0,
  `jornada` varchar(50) DEFAULT NULL,
  `adnot` varchar(10) DEFAULT NULL,
  `observacao` text DEFAULT NULL,
  `status` varchar(50) DEFAULT 'OK',
  `upload_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ponto_colab_data` (`colaborador_id`, `data`),
  KEY `idx_ponto_registros_data` (`data`),
  KEY `idx_ponto_registros_he_min` (`he_min`),
  KEY `fk_ponto_registros_upload` (`upload_id`),
  CONSTRAINT `fk_ponto_registros_colab` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ponto_registros_upload` FOREIGN KEY (`upload_id`) REFERENCES `ponto_uploads` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `ponto_banco_horas`
--

CREATE TABLE IF NOT EXISTS `ponto_banco_horas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `colaborador_id` int(11) NOT NULL,
  `ciclo_inicio` date DEFAULT NULL,
  `ciclo_fim` date DEFAULT NULL,
  `saldo_anterior` varchar(15) DEFAULT NULL,
  `debito` varchar(15) DEFAULT NULL,
  `credito` varchar(15) DEFAULT NULL,
  `saldo_atual` varchar(15) DEFAULT NULL,
  `saldo_atual_min` int(11) DEFAULT 0,
  `dias_com_he` int(11) DEFAULT 0,
  `dias_com_ausencia` int(11) DEFAULT 0,
  `nome_gestor` varchar(150) DEFAULT NULL,
  `adm_responsavel` varchar(150) DEFAULT NULL,
  `observacao` text DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ponto_bh_colab_ciclo` (`colaborador_id`, `ciclo_inicio`),
  CONSTRAINT `fk_ponto_bh_colab` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `ponto_anotacoes_he`
--

CREATE TABLE IF NOT EXISTS `ponto_anotacoes_he` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `colaborador_id` int(11) NOT NULL,
  `data` date NOT NULL,
  `nome_gestor` varchar(150) DEFAULT NULL,
  `adm_responsavel` varchar(150) DEFAULT NULL,
  `sobreaviso` enum('Sim','Não','') DEFAULT '',
  `justificativa` text DEFAULT NULL,
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ponto_anotacao_colab_data` (`colaborador_id`, `data`),
  CONSTRAINT `fk_ponto_anotacao_colab` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `plantao_escalas`
--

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

-- --------------------------------------------------------

--
-- Estrutura para tabela `plantao_escala_colaboradores`
--

CREATE TABLE IF NOT EXISTS `plantao_escala_colaboradores` (
  `escala_id` INT NOT NULL,
  `colaborador_id` INT NOT NULL,
  PRIMARY KEY (`escala_id`, `colaborador_id`),
  KEY `idx_pec_colaborador` (`colaborador_id`),
  CONSTRAINT `fk_pec_escala` FOREIGN KEY (`escala_id`) REFERENCES `plantao_escalas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pec_colaborador` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `plantao_especial`
--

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

-- --------------------------------------------------------

--
-- Estrutura para tabela `ponto_controle_lancamentos`
--

CREATE TABLE IF NOT EXISTS `ponto_controle_lancamentos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `colaborador_id` INT NOT NULL,
  `competencia` CHAR(7) NOT NULL,
  `cc` VARCHAR(100) DEFAULT NULL,
  `total_horas_manual_min` INT DEFAULT NULL,
  `total_sobreaviso_manual` DECIMAL(6,2) DEFAULT NULL,
  `total_sobreaviso_manual_min` INT DEFAULT NULL,
  `carry_over_sobreaviso` TINYINT(1) NOT NULL DEFAULT 0,
  `carry_over_sobreaviso_min` INT NOT NULL DEFAULT 0,
  `carry_over_he` TINYINT(1) NOT NULL DEFAULT 0,
  `carry_over_he_min` INT NOT NULL DEFAULT 0,
  `lancado` TINYINT(1) NOT NULL DEFAULT 0,
  `data_lancamento` DATE DEFAULT NULL,
  `data_prevista_pagamento` DATE DEFAULT NULL,
  `observacao` TEXT DEFAULT NULL,
  `oculto` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_controle_colab_comp` (`colaborador_id`, `competencia`),
  KEY `idx_controle_competencia_lancado` (`competencia`, `lancado`),
  CONSTRAINT `fk_controle_colaborador` FOREIGN KEY (`colaborador_id`) REFERENCES `ponto_colaboradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
