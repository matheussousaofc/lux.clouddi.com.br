-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 04/12/2026 às 19:47
-- Versão do servidor: 11.8.9-MariaDB-log
-- Versão do PHP: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `u121600320_lux`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `categorias_servicos`
--

CREATE TABLE `categorias_servicos` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `nome` varchar(100) NOT NULL,
  `descricao` text DEFAULT NULL,
  `foto_url` varchar(255) DEFAULT NULL,
  `observacoes` text DEFAULT NULL,
  `status` enum('ativo','inativo') NOT NULL DEFAULT 'ativo',
  `criado_em` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `agendamentos`
--

CREATE TABLE `agendamentos` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `profissional_id` int(11) NOT NULL,
  `servico_id` int(11) NOT NULL,
  `cliente_id` int(11) NOT NULL,
  `data_hora_inicio` datetime NOT NULL,
  `data_hora_fim` datetime NOT NULL,
  `status` enum('agendado','concluido','cancelado','no_show') NOT NULL DEFAULT 'agendado',
  `tipo_agendamento` enum('agendamento','encaixe') NOT NULL DEFAULT 'agendamento',
  `observacoes` text DEFAULT NULL,
  `criado_por_tipo` enum('owner','profissional') NOT NULL DEFAULT 'owner',
  `criado_por_id` int(11) NOT NULL,
  `criado_por_nome` varchar(150) NOT NULL,
  `atualizado_por_tipo` enum('owner','profissional') DEFAULT NULL,
  `atualizado_por_id` int(11) DEFAULT NULL,
  `atualizado_por_nome` varchar(150) DEFAULT NULL,
  `atualizado_em` datetime DEFAULT NULL,
  `concluido_em` datetime DEFAULT NULL,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `recurrence_id` int(11) DEFAULT NULL,
  `encaixe_forcado` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `agendamento_servicos`
--

CREATE TABLE `agendamento_servicos` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `agendamento_id` int(11) NOT NULL,
  `servico_id` int(11) NOT NULL,
  `profissional_id` int(11) NOT NULL,
  `ordem` smallint(5) UNSIGNED NOT NULL DEFAULT 1,
  `duracao_min` int(11) NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `comissao_percentual` decimal(5,2) DEFAULT NULL,
  `data_hora_inicio` datetime NOT NULL,
  `data_hora_fim` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `agenda_bloqueios`
--

CREATE TABLE `agenda_bloqueios` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `profissional_id` int(11) DEFAULT NULL,
  `data_hora_inicio` datetime NOT NULL,
  `data_hora_fim` datetime NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `criado_por_tipo` enum('owner','profissional') NOT NULL,
  `criado_por_id` int(11) NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `appointments`
--

CREATE TABLE `appointments` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL,
  `professional_id` int(11) DEFAULT NULL,
  `data_hora_inicio` datetime NOT NULL,
  `data_hora_fim` datetime NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `status` enum('confirmado','cancelado','realizado') DEFAULT 'confirmado',
  `criado_em` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `appointment_recurrences`
--

CREATE TABLE `appointment_recurrences` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `frequencia` enum('diaria','semanal','quinzenal','mensal') NOT NULL,
  `data_inicio` date NOT NULL,
  `data_fim` date NOT NULL,
  `criado_por_tipo` enum('owner','profissional') NOT NULL,
  `criado_por_id` int(11) NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `blocked_slots`
--

CREATE TABLE `blocked_slots` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `professional_id` int(11) DEFAULT NULL,
  `data_inicio` datetime NOT NULL,
  `data_fim` datetime NOT NULL,
  `motivo` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `business_hours`
--

CREATE TABLE `business_hours` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `professional_id` int(11) DEFAULT NULL,
  `dia_semana` tinyint(4) NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fim` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `cash_registers`
--

CREATE TABLE `cash_registers` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `aberto_por` int(11) NOT NULL,
  `data_abertura` datetime NOT NULL,
  `saldo_inicial` decimal(10,2) NOT NULL,
  `data_fechamento` datetime DEFAULT NULL,
  `saldo_final_informado` decimal(10,2) DEFAULT NULL,
  `saldo_final_calculado` decimal(10,2) DEFAULT NULL,
  `diferenca` decimal(10,2) DEFAULT NULL,
  `status` enum('aberto','fechado') DEFAULT 'aberto',
  `observacao` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `cash_transactions`
--

CREATE TABLE `cash_transactions` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_register_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `tipo` enum('entrada','saida') NOT NULL,
  `origem` enum('manual','sugerido_atendimento') DEFAULT 'manual',
  `valor` decimal(10,2) NOT NULL,
  `descricao` varchar(255) NOT NULL,
  `categoria` varchar(80) DEFAULT NULL,
  `criado_em` datetime DEFAULT current_timestamp(),
  `criado_por` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `clientes`
--

CREATE TABLE `clientes` (
  `id` int(11) NOT NULL,
  `codigo` char(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `whatsapp` varchar(20) NOT NULL,
  `nome_completo` varchar(150) NOT NULL,
  `data_nascimento` date DEFAULT NULL,
  `cadastro_completo` tinyint(1) NOT NULL DEFAULT 0,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `clients`
--

CREATE TABLE `clients` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `nome` varchar(120) NOT NULL,
  `telefone` varchar(20) NOT NULL,
  `data_nascimento` date DEFAULT NULL,
  `observacoes` text DEFAULT NULL,
  `criado_em` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `comandas`
--

CREATE TABLE `comandas` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `cliente_id` int(11) NOT NULL,
  `status` enum('aberta','finalizada','cancelada') NOT NULL DEFAULT 'aberta',
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `aberta_em` datetime NOT NULL DEFAULT current_timestamp(),
  `finalizada_em` datetime DEFAULT NULL,
  `criada_por_tipo` enum('owner','profissional') NOT NULL,
  `criada_por_id` int(11) NOT NULL,
  `criada_por_nome` varchar(150) NOT NULL,
  `observacao` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `comanda_itens`
--

CREATE TABLE `comanda_itens` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `comanda_id` int(11) NOT NULL,
  `agendamento_id` int(11) DEFAULT NULL,
  `servico_id` int(11) DEFAULT NULL,
  `descricao` varchar(255) NOT NULL,
  `quantidade` decimal(8,2) NOT NULL DEFAULT 1.00,
  `valor_unitario` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `comanda_pagamentos`
--

CREATE TABLE `comanda_pagamentos` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `comanda_id` int(11) NOT NULL,
  `forma_pagamento` enum('dinheiro','cartao_debito','cartao_credito','pix','outro') NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `recebido_em` datetime NOT NULL DEFAULT current_timestamp(),
  `recebido_por` int(11) NOT NULL,
  `cash_transaction_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `companies`
--

CREATE TABLE `companies` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `nome_fantasia` varchar(160) NOT NULL,
  `slug` varchar(80) DEFAULT NULL,
  `razao_social` varchar(160) DEFAULT NULL,
  `telefone` varchar(20) DEFAULT NULL,
  `email_contato` varchar(160) DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `cpf` varchar(14) DEFAULT NULL,
  `status_mensalidade` enum('ativa','atrasada','suspensa','cancelada') DEFAULT 'ativa',
  `configuracao_inicial_concluida` tinyint(1) NOT NULL DEFAULT 0,
  `plano` varchar(80) DEFAULT NULL,
  `valor_mensalidade` decimal(10,2) DEFAULT NULL,
  `dia_vencimento` tinyint(4) DEFAULT NULL,
  `criado_em` datetime DEFAULT current_timestamp(),
  `ativo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `company_settings`
--

CREATE TABLE `company_settings` (
  `company_id` int(11) NOT NULL,
  `intervalo_agendamento_min` int(11) NOT NULL DEFAULT 30,
  `antecedencia_minima_min` int(11) NOT NULL DEFAULT 0,
  `email_notificacoes` varchar(160) DEFAULT NULL,
  `whatsapp_notificacoes` varchar(20) DEFAULT NULL,
  `cor_primaria` varchar(9) NOT NULL DEFAULT '#7c3aed'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `company_subscriptions`
--

CREATE TABLE `company_subscriptions` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `status` enum('pendente','ativa','atrasada','suspensa','cancelada') NOT NULL DEFAULT 'pendente',
  `ciclo` enum('mensal','anual') NOT NULL DEFAULT 'mensal',
  `valor_ciclo` decimal(10,2) DEFAULT NULL,
  `provedor` varchar(40) DEFAULT NULL,
  `id_cliente_provedor` varchar(160) DEFAULT NULL,
  `id_assinatura_provedor` varchar(160) DEFAULT NULL,
  `inicio_vigencia` date DEFAULT NULL,
  `proxima_cobranca` date DEFAULT NULL,
  `cancelada_em` datetime DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `master_users`
--

CREATE TABLE `master_users` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `nome` varchar(120) NOT NULL,
  `email` varchar(160) NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `criado_em` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `owner_users`
--

CREATE TABLE `owner_users` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) DEFAULT NULL,
  `nome` varchar(120) NOT NULL,
  `email` varchar(160) NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `ativo` tinyint(1) DEFAULT 1,
  `criado_em` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `professionals`
--

CREATE TABLE `professionals` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `nome` varchar(120) NOT NULL,
  `cargo` varchar(80) DEFAULT NULL,
  `cor_agenda` varchar(9) DEFAULT '#8b5cf6',
  `aparece_agendamento_online` tinyint(1) DEFAULT 1,
  `ativo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `professional_services`
--

CREATE TABLE `professional_services` (
  `professional_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `profissionais`
--

CREATE TABLE `profissionais` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `nome` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `status` enum('ativo','inativo') NOT NULL DEFAULT 'ativo',
  `pode_gerenciar_agenda_geral` tinyint(1) NOT NULL DEFAULT 0,
  `cpf` varchar(14) DEFAULT NULL,
  `email_contato` varchar(150) DEFAULT NULL,
  `endereco` varchar(255) DEFAULT NULL,
  `foto_url` varchar(255) DEFAULT NULL,
  `observacoes` text DEFAULT NULL,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `nome_social` varchar(150) DEFAULT NULL,
  `rg` varchar(30) DEFAULT NULL,
  `data_nascimento` date DEFAULT NULL,
  `cargo` varchar(80) DEFAULT NULL,
  `especialidades` text DEFAULT NULL,
  `descricao` text DEFAULT NULL,
  `pode_ser_assistente` tinyint(1) NOT NULL DEFAULT 0,
  `possui_agenda` tinyint(1) NOT NULL DEFAULT 1,
  `aparece_agendamento_online` tinyint(1) NOT NULL DEFAULT 1,
  `cor_agenda` varchar(9) NOT NULL DEFAULT '#8b5cf6',
  `intervalo_agendamento_min` smallint(5) UNSIGNED NOT NULL DEFAULT 30,
  `ordem_agenda` int(11) NOT NULL DEFAULT 0,
  `comissao_percentual` decimal(5,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `profissional_disponibilidade`
--

CREATE TABLE `profissional_disponibilidade` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `profissional_id` int(11) NOT NULL,
  `dia_semana` tinyint(4) NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fim` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `profissional_servicos`
--

CREATE TABLE `profissional_servicos` (
  `profissional_id` int(11) NOT NULL,
  `servico_id` int(11) NOT NULL,
  `comissao_percentual` decimal(5,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `services`
--

CREATE TABLE `services` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `nome` varchar(120) NOT NULL,
  `descricao` text DEFAULT NULL,
  `duracao_minutos` int(11) NOT NULL,
  `preco` decimal(10,2) NOT NULL,
  `ativo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `servicos`
--

CREATE TABLE `servicos` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `company_id` int(11) NOT NULL,
  `nome` varchar(150) NOT NULL,
  `descricao` text DEFAULT NULL,
  `duracao_min` int(11) NOT NULL DEFAULT 30,
  `preco` decimal(10,2) NOT NULL DEFAULT 0.00,
  `preco_sob_consulta` tinyint(1) NOT NULL DEFAULT 0,
  `preco_a_partir` tinyint(1) NOT NULL DEFAULT 0,
  `foto_url` varchar(255) DEFAULT NULL,
  `observacoes` text DEFAULT NULL,
  `categoria` varchar(100) DEFAULT NULL,
  `categoria_id` int(11) DEFAULT NULL,
  `status` enum('ativo','inativo') NOT NULL DEFAULT 'ativo',
  `visivel_clientes` tinyint(1) NOT NULL DEFAULT 1,
  `criado_em` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `subscription_events`
--

CREATE TABLE `subscription_events` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `subscription_id` int(11) NOT NULL,
  `tipo_evento` varchar(80) NOT NULL,
  `status_anterior` varchar(20) DEFAULT NULL,
  `status_novo` varchar(20) DEFAULT NULL,
  `referencia_provedor` varchar(160) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `subscription_plans`
--

CREATE TABLE `subscription_plans` (
  `id` int(11) NOT NULL,
  `codigo` char(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `nome` varchar(80) NOT NULL,
  `descricao` varchar(255) DEFAULT NULL,
  `valor_mensal` decimal(10,2) NOT NULL,
  `valor_anual` decimal(10,2) DEFAULT NULL,
  `limite_profissionais` smallint(5) UNSIGNED DEFAULT NULL,
  `duracao_dias` smallint(5) UNSIGNED DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cadastro_codigo_sequencias` (
  `tipo` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `ultimo_numero` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `cadastro_codigo_sequencias` (`tipo`, `ultimo_numero`) VALUES
  ('agendamentos', 0),
  ('agendamento_servicos', 0),
  ('agenda_bloqueios', 0),
  ('appointment_recurrences', 0),
  ('business_hours', 0),
  ('categorias_servicos', 0),
  ('cash_registers', 0),
  ('cash_transactions', 0),
  ('clientes', 0),
  ('comandas', 0),
  ('comanda_itens', 0),
  ('comanda_pagamentos', 0),
  ('companies', 0),
  ('company_subscriptions', 0),
  ('master_users', 0),
  ('owner_users', 0),
  ('profissionais', 0),
  ('profissional_disponibilidade', 0),
  ('servicos', 0),
  ('subscription_events', 0),
  ('subscription_plans', 4);

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `agendamentos`
--
ALTER TABLE `agendamentos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_agendamentos_company` (`company_id`),
  ADD KEY `fk_agendamentos_servico` (`servico_id`),
  ADD KEY `fk_agendamentos_cliente` (`cliente_id`),
  ADD KEY `idx_profissional_horario` (`profissional_id`,`data_hora_inicio`,`data_hora_fim`),
  ADD KEY `idx_agendamentos_company_status_concluido` (`company_id`,`status`,`concluido_em`,`data_hora_inicio`),
  ADD KEY `fk_agendamentos_recurrence` (`recurrence_id`);

--
-- Índices de tabela `agendamento_servicos`
--
ALTER TABLE `agendamento_servicos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_agendamento_servicos_agendamento` (`agendamento_id`,`ordem`),
  ADD KEY `idx_agendamento_servicos_profissional_horario` (`profissional_id`,`data_hora_inicio`,`data_hora_fim`),
  ADD KEY `fk_agendamento_servicos_servico` (`servico_id`);

--
-- Índices de tabela `agenda_bloqueios`
--
ALTER TABLE `agenda_bloqueios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_agenda_bloqueios_company_periodo` (`company_id`,`data_hora_inicio`,`data_hora_fim`),
  ADD KEY `idx_agenda_bloqueios_profissional` (`profissional_id`,`data_hora_inicio`,`data_hora_fim`);

--
-- Índices de tabela `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `service_id` (`service_id`),
  ADD KEY `professional_id` (`professional_id`);

--
-- Índices de tabela `appointment_recurrences`
--
ALTER TABLE `appointment_recurrences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_appointment_recurrences_company` (`company_id`);

--
-- Índices de tabela `blocked_slots`
--
ALTER TABLE `blocked_slots`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `professional_id` (`professional_id`);

--
-- Índices de tabela `business_hours`
--
ALTER TABLE `business_hours`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `professional_id` (`professional_id`);

--
-- Índices de tabela `cash_registers`
--
ALTER TABLE `cash_registers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `aberto_por` (`aberto_por`);

--
-- Índices de tabela `cash_transactions`
--
ALTER TABLE `cash_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cash_register_id` (`cash_register_id`),
  ADD KEY `appointment_id` (`appointment_id`),
  ADD KEY `criado_por` (`criado_por`);

--
-- Índices de tabela `clientes`
--
ALTER TABLE `clientes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cliente_whatsapp_empresa` (`company_id`,`whatsapp`);

--
-- Índices de tabela `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Índices de tabela `comandas`
--
ALTER TABLE `comandas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_comandas_company_status` (`company_id`,`status`,`aberta_em`),
  ADD KEY `idx_comandas_cliente` (`cliente_id`);

--
-- Índices de tabela `comanda_itens`
--
ALTER TABLE `comanda_itens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_comanda_itens_comanda` (`comanda_id`),
  ADD KEY `idx_comanda_itens_agendamento` (`agendamento_id`),
  ADD KEY `fk_comanda_itens_servico` (`servico_id`);

--
-- Índices de tabela `comanda_pagamentos`
--
ALTER TABLE `comanda_pagamentos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_comanda_pagamentos_cash_transaction_id` (`cash_transaction_id`),
  ADD KEY `idx_comanda_pagamentos_comanda` (`comanda_id`);

--
-- Índices de tabela `companies`
--
ALTER TABLE `companies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Índices de tabela `company_settings`
--
ALTER TABLE `company_settings`
  ADD PRIMARY KEY (`company_id`);

--
-- Índices de tabela `categorias_servicos`
--
ALTER TABLE `categorias_servicos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_categorias_servicos_company_nome` (`company_id`,`nome`),
  ADD UNIQUE KEY `uq_categorias_servicos_company_id_id` (`company_id`,`id`),
  ADD KEY `idx_categorias_servicos_company` (`company_id`);

--
-- Índices de tabela `company_subscriptions`
--
ALTER TABLE `company_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_company_subscriptions_company` (`company_id`),
  ADD KEY `idx_company_subscriptions_plan` (`plan_id`);

--
-- Índices de tabela `master_users`
--
ALTER TABLE `master_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Índices de tabela `owner_users`
--
ALTER TABLE `owner_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `owner_users_company_fk` (`company_id`);

--
-- Índices de tabela `professionals`
--
ALTER TABLE `professionals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Índices de tabela `professional_services`
--
ALTER TABLE `professional_services`
  ADD PRIMARY KEY (`professional_id`,`service_id`),
  ADD KEY `service_id` (`service_id`);

--
-- Índices de tabela `profissionais`
--
ALTER TABLE `profissionais`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_profissional_email_empresa` (`company_id`,`email`);

--
-- Índices de tabela `profissional_disponibilidade`
--
ALTER TABLE `profissional_disponibilidade`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_disponibilidade_profissional` (`profissional_id`);

--
-- Índices de tabela `profissional_servicos`
--
ALTER TABLE `profissional_servicos`
  ADD PRIMARY KEY (`profissional_id`,`servico_id`),
  ADD KEY `idx_profissional_servicos_servico` (`servico_id`);

--
-- Índices de tabela `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Índices de tabela `servicos`
--
ALTER TABLE `servicos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `idx_servicos_categoria` (`company_id`,`categoria_id`);

--
-- Índices de tabela `subscription_events`
--
ALTER TABLE `subscription_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_subscription_events_subscription` (`subscription_id`,`criado_em`);

--
-- Índices de tabela `subscription_plans`
--
ALTER TABLE `subscription_plans`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_subscription_plans_nome` (`nome`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `agendamentos`
--
ALTER TABLE `agendamentos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- AUTO_INCREMENT de tabela `categorias_servicos`
--
ALTER TABLE `categorias_servicos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `agendamento_servicos`
--
ALTER TABLE `agendamento_servicos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `agenda_bloqueios`
--
ALTER TABLE `agenda_bloqueios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `appointment_recurrences`
--
ALTER TABLE `appointment_recurrences`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `blocked_slots`
--
ALTER TABLE `blocked_slots`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `business_hours`
--
ALTER TABLE `business_hours`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `cash_registers`
--
ALTER TABLE `cash_registers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `cash_transactions`
--
ALTER TABLE `cash_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `clientes`
--
ALTER TABLE `clientes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `clients`
--
ALTER TABLE `clients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `comandas`
--
ALTER TABLE `comandas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `comanda_itens`
--
ALTER TABLE `comanda_itens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `comanda_pagamentos`
--
ALTER TABLE `comanda_pagamentos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `companies`
--
ALTER TABLE `companies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `company_subscriptions`
--
ALTER TABLE `company_subscriptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `master_users`
--
ALTER TABLE `master_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `owner_users`
--
ALTER TABLE `owner_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `professionals`
--
ALTER TABLE `professionals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `profissionais`
--
ALTER TABLE `profissionais`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `profissional_disponibilidade`
--
ALTER TABLE `profissional_disponibilidade`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `services`
--
ALTER TABLE `services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `servicos`
--
ALTER TABLE `servicos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `subscription_events`
--
ALTER TABLE `subscription_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `subscription_plans`
--
ALTER TABLE `subscription_plans`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `agendamentos`
--
ALTER TABLE `agendamentos`
  ADD CONSTRAINT `fk_agendamentos_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_agendamentos_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_agendamentos_profissional` FOREIGN KEY (`profissional_id`) REFERENCES `profissionais` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_agendamentos_recurrence` FOREIGN KEY (`recurrence_id`) REFERENCES `appointment_recurrences` (`id`),
  ADD CONSTRAINT `fk_agendamentos_servico` FOREIGN KEY (`servico_id`) REFERENCES `servicos` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `agendamento_servicos`
--
ALTER TABLE `agendamento_servicos`
  ADD CONSTRAINT `fk_agendamento_servicos_agendamento` FOREIGN KEY (`agendamento_id`) REFERENCES `agendamentos` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_agendamento_servicos_profissional` FOREIGN KEY (`profissional_id`) REFERENCES `profissionais` (`id`),
  ADD CONSTRAINT `fk_agendamento_servicos_servico` FOREIGN KEY (`servico_id`) REFERENCES `servicos` (`id`);

--
-- Restrições para tabelas `agenda_bloqueios`
--
ALTER TABLE `agenda_bloqueios`
  ADD CONSTRAINT `fk_agenda_bloqueios_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `fk_agenda_bloqueios_profissional` FOREIGN KEY (`profissional_id`) REFERENCES `profissionais` (`id`);

--
-- Restrições para tabelas `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `appointments_ibfk_2` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `appointments_ibfk_3` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`),
  ADD CONSTRAINT `appointments_ibfk_4` FOREIGN KEY (`professional_id`) REFERENCES `professionals` (`id`);

--
-- Restrições para tabelas `appointment_recurrences`
--
ALTER TABLE `appointment_recurrences`
  ADD CONSTRAINT `fk_appointment_recurrences_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Restrições para tabelas `blocked_slots`
--
ALTER TABLE `blocked_slots`
  ADD CONSTRAINT `blocked_slots_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `blocked_slots_ibfk_2` FOREIGN KEY (`professional_id`) REFERENCES `professionals` (`id`);

--
-- Restrições para tabelas `business_hours`
--
ALTER TABLE `business_hours`
  ADD CONSTRAINT `business_hours_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `business_hours_ibfk_2` FOREIGN KEY (`professional_id`) REFERENCES `professionals` (`id`);

--
-- Restrições para tabelas `cash_registers`
--
ALTER TABLE `cash_registers`
  ADD CONSTRAINT `cash_registers_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `cash_registers_ibfk_2` FOREIGN KEY (`aberto_por`) REFERENCES `owner_users` (`id`);

--
-- Restrições para tabelas `cash_transactions`
--
ALTER TABLE `cash_transactions`
  ADD CONSTRAINT `cash_transactions_ibfk_1` FOREIGN KEY (`cash_register_id`) REFERENCES `cash_registers` (`id`),
  ADD CONSTRAINT `cash_transactions_ibfk_2` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`),
  ADD CONSTRAINT `cash_transactions_ibfk_3` FOREIGN KEY (`criado_por`) REFERENCES `owner_users` (`id`);

--
-- Restrições para tabelas `clientes`
--
ALTER TABLE `clientes`
  ADD CONSTRAINT `fk_clientes_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `clients`
--
ALTER TABLE `clients`
  ADD CONSTRAINT `clients_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Restrições para tabelas `comandas`
--
ALTER TABLE `comandas`
  ADD CONSTRAINT `fk_comandas_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`),
  ADD CONSTRAINT `fk_comandas_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Restrições para tabelas `comanda_itens`
--
ALTER TABLE `comanda_itens`
  ADD CONSTRAINT `fk_comanda_itens_agendamento` FOREIGN KEY (`agendamento_id`) REFERENCES `agendamentos` (`id`),
  ADD CONSTRAINT `fk_comanda_itens_comanda` FOREIGN KEY (`comanda_id`) REFERENCES `comandas` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_comanda_itens_servico` FOREIGN KEY (`servico_id`) REFERENCES `servicos` (`id`);

--
-- Restrições para tabelas `comanda_pagamentos`
--
ALTER TABLE `comanda_pagamentos`
  ADD CONSTRAINT `fk_comanda_pagamentos_cash_transaction` FOREIGN KEY (`cash_transaction_id`) REFERENCES `cash_transactions` (`id`),
  ADD CONSTRAINT `fk_comanda_pagamentos_comanda` FOREIGN KEY (`comanda_id`) REFERENCES `comandas` (`id`);

--
-- Restrições para tabelas `company_settings`
--
ALTER TABLE `company_settings`
  ADD CONSTRAINT `company_settings_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Restrições para tabelas `company_subscriptions`
--
ALTER TABLE `company_subscriptions`
  ADD CONSTRAINT `fk_company_subscriptions_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `fk_company_subscriptions_plan` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`);

--
-- Restrições para tabelas `owner_users`
--
ALTER TABLE `owner_users`
  ADD CONSTRAINT `owner_users_company_fk` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `professionals`
--
ALTER TABLE `professionals`
  ADD CONSTRAINT `professionals_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Restrições para tabelas `professional_services`
--
ALTER TABLE `professional_services`
  ADD CONSTRAINT `professional_services_ibfk_1` FOREIGN KEY (`professional_id`) REFERENCES `professionals` (`id`),
  ADD CONSTRAINT `professional_services_ibfk_2` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`);

--
-- Restrições para tabelas `profissionais`
--
ALTER TABLE `profissionais`
  ADD CONSTRAINT `fk_profissionais_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `categorias_servicos`
--
ALTER TABLE `categorias_servicos`
  ADD CONSTRAINT `fk_categorias_servicos_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `profissional_disponibilidade`
--
ALTER TABLE `profissional_disponibilidade`
  ADD CONSTRAINT `fk_disponibilidade_profissional` FOREIGN KEY (`profissional_id`) REFERENCES `profissionais` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `profissional_servicos`
--
ALTER TABLE `profissional_servicos`
  ADD CONSTRAINT `fk_profissional_servicos_profissional` FOREIGN KEY (`profissional_id`) REFERENCES `profissionais` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_profissional_servicos_servico` FOREIGN KEY (`servico_id`) REFERENCES `servicos` (`id`);

--
-- Restrições para tabelas `services`
--
ALTER TABLE `services`
  ADD CONSTRAINT `services_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Restrições para tabelas `servicos`
--
ALTER TABLE `servicos`
  ADD CONSTRAINT `servicos_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_servicos_categoria_company` FOREIGN KEY (`company_id`,`categoria_id`) REFERENCES `categorias_servicos` (`company_id`,`id`);

--
-- Restrições para tabelas `subscription_events`
--
ALTER TABLE `subscription_events`
  ADD CONSTRAINT `fk_subscription_events_subscription` FOREIGN KEY (`subscription_id`) REFERENCES `company_subscriptions` (`id`);

ALTER TABLE `agendamentos` ADD UNIQUE KEY `uq_agendamentos_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_agendamentos` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `categorias_servicos` ADD UNIQUE KEY `uq_categorias_servicos_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_categorias_servicos` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `agendamento_servicos` ADD UNIQUE KEY `uq_agendamento_servicos_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_agendamento_servicos` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `agenda_bloqueios` ADD UNIQUE KEY `uq_agenda_bloqueios_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_agenda_bloqueios` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `appointment_recurrences` ADD UNIQUE KEY `uq_appointment_recurrences_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_appointment_recurrences` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `business_hours` ADD UNIQUE KEY `uq_business_hours_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_business_hours` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `cash_registers` ADD UNIQUE KEY `uq_cash_registers_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_cash_registers` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `cash_transactions` ADD UNIQUE KEY `uq_cash_transactions_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_cash_transactions` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `clientes` ADD UNIQUE KEY `uq_clientes_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_clientes` CHECK (`codigo` REGEXP '^[0-9]{6}$');
ALTER TABLE `comandas` ADD UNIQUE KEY `uq_comandas_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_comandas` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `comanda_itens` ADD UNIQUE KEY `uq_comanda_itens_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_comanda_itens` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `comanda_pagamentos` ADD UNIQUE KEY `uq_comanda_pagamentos_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_comanda_pagamentos` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `companies` ADD UNIQUE KEY `uq_companies_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_companies` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `company_subscriptions` ADD UNIQUE KEY `uq_company_subscriptions_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_company_subscriptions` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `master_users` ADD UNIQUE KEY `uq_master_users_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_master_users` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `owner_users` ADD UNIQUE KEY `uq_owner_users_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_owner_users` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `profissionais` ADD UNIQUE KEY `uq_profissionais_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_profissionais` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `profissional_disponibilidade` ADD UNIQUE KEY `uq_profissional_disponibilidade_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_profissional_disponibilidade` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `servicos` ADD UNIQUE KEY `uq_servicos_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_servicos` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `subscription_events` ADD UNIQUE KEY `uq_subscription_events_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_subscription_events` CHECK (`codigo` REGEXP '^[0-9]{5}$');
ALTER TABLE `subscription_plans` ADD UNIQUE KEY `uq_subscription_plans_codigo` (`codigo`), ADD CONSTRAINT `chk_codigo_subscription_plans` CHECK (`codigo` REGEXP '^[0-9]{5}$');

INSERT INTO `subscription_plans` (`codigo`, `nome`, `valor_mensal`, `limite_profissionais`) VALUES
  ('00001', 'Solo', 24.90, 1),
  ('00002', 'Equipe', 59.90, 5),
  ('00003', 'Completo', 119.90, NULL),
  ('00004', 'Teste Gratis', 0.00, 1);
UPDATE `subscription_plans` SET `descricao` = 'Acesso de teste por 15 dias', `duracao_dias` = 15
WHERE `nome` = 'Teste Gratis';

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
