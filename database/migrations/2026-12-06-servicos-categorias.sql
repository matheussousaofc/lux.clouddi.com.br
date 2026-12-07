-- Requer a migração de códigos identificadores aplicada anteriormente.
-- Execute uma única vez após backup e validação em uma cópia descartável.

CREATE TEMPORARY TABLE _categoria_codigo_capacity_guard (
    row_count INT UNSIGNED NOT NULL,
    CONSTRAINT chk_categoria_codigo_capacity CHECK (row_count <= 99999)
) ENGINE=InnoDB;

INSERT INTO _categoria_codigo_capacity_guard (row_count)
SELECT COUNT(*)
FROM (
    SELECT company_id, TRIM(categoria) AS nome
    FROM servicos
    WHERE categoria IS NOT NULL AND TRIM(categoria) <> ''
    GROUP BY company_id, TRIM(categoria)
) categorias_existentes;

DROP TEMPORARY TABLE _categoria_codigo_capacity_guard;

CREATE TABLE categorias_servicos (
    id INT(11) NOT NULL AUTO_INCREMENT,
    codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    company_id INT(11) NOT NULL,
    nome VARCHAR(100) NOT NULL,
    descricao TEXT DEFAULT NULL,
    foto_url VARCHAR(255) DEFAULT NULL,
    observacoes TEXT DEFAULT NULL,
    status ENUM('ativo','inativo') NOT NULL DEFAULT 'ativo',
    criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categorias_servicos_codigo (codigo),
    UNIQUE KEY uq_categorias_servicos_company_nome (company_id, nome),
    UNIQUE KEY uq_categorias_servicos_company_id_id (company_id, id),
    KEY idx_categorias_servicos_company (company_id),
    CONSTRAINT chk_codigo_categorias_servicos CHECK (codigo REGEXP '^[0-9]{5}$'),
    CONSTRAINT fk_categorias_servicos_company
        FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE servicos
    ADD COLUMN categoria_id INT(11) DEFAULT NULL AFTER categoria,
    ADD COLUMN descricao TEXT DEFAULT NULL AFTER nome,
    ADD COLUMN visivel_clientes TINYINT(1) NOT NULL DEFAULT 1 AFTER status,
    ADD COLUMN preco_sob_consulta TINYINT(1) NOT NULL DEFAULT 0 AFTER preco,
    ADD COLUMN preco_a_partir TINYINT(1) NOT NULL DEFAULT 0 AFTER preco_sob_consulta,
    ADD COLUMN foto_url VARCHAR(255) DEFAULT NULL AFTER preco_a_partir,
    ADD COLUMN observacoes TEXT DEFAULT NULL AFTER foto_url;

INSERT INTO categorias_servicos (codigo, company_id, nome)
SELECT LPAD(ROW_NUMBER() OVER (ORDER BY categorias_existentes.company_id, categorias_existentes.nome), 5, '0'),
       categorias_existentes.company_id,
       categorias_existentes.nome
FROM (
    SELECT company_id, TRIM(categoria) AS nome
    FROM servicos
    WHERE categoria IS NOT NULL AND TRIM(categoria) <> ''
    GROUP BY company_id, TRIM(categoria)
) categorias_existentes;

UPDATE servicos s
JOIN categorias_servicos cs
  ON cs.company_id = s.company_id
 AND cs.nome = TRIM(s.categoria)
SET s.categoria_id = cs.id;

INSERT INTO cadastro_codigo_sequencias (tipo, ultimo_numero)
SELECT 'categorias_servicos', COUNT(*) FROM categorias_servicos;

ALTER TABLE servicos
    ADD KEY idx_servicos_categoria (company_id, categoria_id),
    ADD CONSTRAINT fk_servicos_categoria_company
        FOREIGN KEY (company_id, categoria_id)
        REFERENCES categorias_servicos (company_id, id);
