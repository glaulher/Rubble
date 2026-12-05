-- Migration 091: Carga inicial idempotente das escalas Clima, Plantão Especial e Chiller (Out/2026 a Jan/2027)

INSERT INTO `plantao_escalas` (`tipo`, `periodo_label`, `data_inicio`, `data_fim`, `colaboradores_texto`, `contato_equipe`)
SELECT v.tipo, v.periodo_label, v.data_inicio, v.data_fim, v.colaboradores_texto, v.contato_equipe
FROM (
  SELECT 'clima' AS tipo, 'Semana Seg/Seg' AS periodo_label, '2026-10-26' AS data_inicio, '2026-11-01' AS data_fim, 'José Agnaldo / Vinícius' AS colaboradores_texto, '11 99429-9597' AS contato_equipe
  UNION ALL SELECT 'clima', 'Semana Seg/Seg', '2026-11-02', '2026-11-08', 'Alexandre Donato / Flavio Alves', '21 96897-4665'
  UNION ALL SELECT 'clima', 'Semana Seg/Seg', '2026-11-09', '2026-11-15', 'Pablo / Guilherme', '11 96605-3454'
  UNION ALL SELECT 'clima', 'Semana Seg/Seg', '2026-11-16', '2026-11-22', 'Raphael / Jonas', '11 93932-5917'
  UNION ALL SELECT 'clima', 'Semana Seg/Seg', '2026-11-23', '2026-11-29', 'José Agnaldo / Vinícius', '11 99429-9597'
  UNION ALL SELECT 'clima', 'Segunda - Segunda', '2026-11-23', '2026-11-30', 'José Agnaldo / Vinícius', '11 99429-9597'
  UNION ALL SELECT 'clima', 'Segunda - Segunda', '2026-11-30', '2026-12-07', 'Alexandre Donato / Flavio Alves', '21 96897-4665'
  UNION ALL SELECT 'clima', 'Segunda - Segunda', '2026-12-07', '2026-12-14', 'Pablo / Guilherme', '11 96605-3454'
  UNION ALL SELECT 'clima', 'Segunda - Segunda', '2026-12-14', '2026-12-21', 'Mauro Batista / Landim', '21 99600-1741'
  UNION ALL SELECT 'clima', 'Segunda - Segunda', '2026-12-21', '2026-12-28', 'Raphael / Jonas', '11 93932-5917'
  UNION ALL SELECT 'clima', 'Segunda - Segunda', '2026-12-28', '2027-01-04', 'José Agnaldo / Vinícius', '11 99429-9597'
  UNION ALL SELECT 'chiller', 'Semana Sex/Sex', '2026-10-30', '2026-11-05', 'Mauro Oliveira / Kaue', '11 99443-9096'
  UNION ALL SELECT 'chiller', 'Semana Sex/Sex', '2026-11-06', '2026-11-12', 'Leander / Sidnei', '11 97615-7803'
  UNION ALL SELECT 'chiller', 'Semana Sex/Sex', '2026-11-13', '2026-11-19', 'Claudio / Carlos', '11 99428-8572'
  UNION ALL SELECT 'chiller', 'Semana Sex/Sex', '2026-11-20', '2026-11-26', 'Mauro Oliveira / Kaue', '11 99443-9096'
  UNION ALL SELECT 'chiller', 'Semana Sex/Sex', '2026-11-27', '2026-12-03', 'Leander / Sidnei', '11 97615-7803'
  UNION ALL SELECT 'chiller', 'Sexta - Segunda', '2026-11-27', '2026-11-30', 'Leander / Roberto', '11 97615-7803'
  UNION ALL SELECT 'chiller', 'Segunda - Segunda', '2026-11-30', '2026-12-07', 'Claudio / Carlos', '11 99428-8572'
  UNION ALL SELECT 'chiller', 'Segunda - Segunda', '2026-12-07', '2026-12-14', 'Mauro Oliveira / Wesley', '11 99443-9096'
  UNION ALL SELECT 'chiller', 'Segunda - Segunda', '2026-12-14', '2026-12-21', 'Claudio / Carlos', '11 99428-8572'
  UNION ALL SELECT 'chiller', 'Segunda - Segunda', '2026-12-21', '2026-12-28', 'Mauro Oliveira / Wesley', '11 99443-9096'
  UNION ALL SELECT 'chiller', 'Segunda - Segunda', '2026-12-28', '2027-01-04', 'Leander / Roberto', '11 97615-7803'
) v
WHERE NOT EXISTS (
  SELECT 1
  FROM `plantao_escalas` pe
  WHERE pe.tipo = v.tipo
    AND pe.data_inicio = v.data_inicio
    AND pe.data_fim = v.data_fim
    AND TRIM(pe.colaboradores_texto) = TRIM(v.colaboradores_texto)
);

INSERT INTO `plantao_especial` (`data`, `horario_inicio`, `horario_fim`, `colaborador_nome`)
SELECT v.data, v.horario_inicio, v.horario_fim, v.colaborador_nome
FROM (
  SELECT '2026-12-24' AS data, '17:49:00' AS horario_inicio, '23:59:00' AS horario_fim, 'Raphael' AS colaborador_nome
  UNION ALL SELECT '2026-12-25', '00:01:00', '23:59:00', 'Raphael'
  UNION ALL SELECT '2026-12-31', '17:49:00', '23:59:00', 'Pablo'
  UNION ALL SELECT '2027-01-01', '01:01:00', '23:59:00', 'Pablo'
) v
WHERE NOT EXISTS (
  SELECT 1
  FROM `plantao_especial` esp
  WHERE esp.data = v.data
    AND esp.horario_inicio = v.horario_inicio
    AND esp.horario_fim = v.horario_fim
    AND TRIM(esp.colaborador_nome) = TRIM(v.colaborador_nome)
);
