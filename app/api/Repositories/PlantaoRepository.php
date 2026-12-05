<?php

declare(strict_types=1);

namespace App\Api\Repositories;

class PlantaoRepository extends BaseRepository
{
    public function listControleByCompetencia(
        string $competencia,
        string $previousCompetencia,
        string $dataInicio,
        string $dataFim,
        array $filters = []
    ): array {
        $sql = "SELECT
                    c.id AS colaborador_id,
                    c.matricula,
                    c.nome,
                    c.cc AS cc_cadastro,
                    l.cc AS cc_lancamento,
                    COALESCE(NULLIF(TRIM(l.cc), ''), c.cc) AS cc,
                    c.funcao,
                    c.turno,
                    COALESCE(he.he_calculada_min, 0) AS he_calculada_min,
                    l.total_horas_manual_min,
                    l.total_sobreaviso_manual,
                    l.total_sobreaviso_manual_min,
                    COALESCE(l.carry_over_sobreaviso, 0) AS carry_over_sobreaviso,
                    COALESCE(l.carry_over_sobreaviso_min, 0) AS carry_over_sobreaviso_min,
                    COALESCE(l.carry_over_he, 0) AS carry_over_he,
                    COALESCE(l.carry_over_he_min, 0) AS carry_over_he_min,
                    COALESCE(prev.carry_over_sobreaviso, 0) AS prev_carry_over_sobreaviso,
                    COALESCE(prev.carry_over_sobreaviso_min, 0) AS prev_carry_over_sobreaviso_min,
                    COALESCE(prev.carry_over_he, 0) AS prev_carry_over_he,
                    COALESCE(prev.carry_over_he_min, 0) AS prev_carry_over_he_min,
                    COALESCE(l.lancado, 0) AS lancado,
                    l.data_lancamento,
                    l.data_prevista_pagamento,
                    l.observacao,
                    l.updated_by,
                    l.updated_at AS lancamento_updated_at
                FROM ponto_colaboradores c
                LEFT JOIN ponto_controle_lancamentos l
                    ON l.colaborador_id = c.id AND l.competencia = ?
                LEFT JOIN ponto_controle_lancamentos prev
                    ON prev.colaborador_id = c.id AND prev.competencia = ? AND COALESCE(prev.oculto, 0) = 0
                LEFT JOIN (
                    SELECT colaborador_id, COALESCE(SUM(he_min), 0) AS he_calculada_min
                    FROM ponto_registros
                    WHERE data BETWEEN ? AND ?
                    GROUP BY colaborador_id
                ) he ON he.colaborador_id = c.id
                WHERE COALESCE(l.oculto, 0) = 0";

        $types = 'ssss';
        $params = [$competencia, $previousCompetencia, $dataInicio, $dataFim];

        if (!empty($filters['cc'])) {
            $sql .= " AND COALESCE(NULLIF(TRIM(l.cc), ''), c.cc) = ?";
            $types .= 's';
            $params[] = (string) $filters['cc'];
        }

        if (!empty($filters['status_lancamento'])) {
            if ($filters['status_lancamento'] === 'lancado') {
                $sql .= " AND COALESCE(l.lancado, 0) = 1";
            } elseif ($filters['status_lancamento'] === 'pendente') {
                $sql .= " AND COALESCE(l.lancado, 0) = 0";
            }
        }

        if (!empty($filters['busca'])) {
            $sql .= " AND (c.nome LIKE ? OR c.matricula LIKE ?)";
            $like = '%' . trim((string) $filters['busca']) . '%';
            $types .= 'ss';
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= " ORDER BY c.nome ASC";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function listSobreavisoAnotacaoDias(string $dataInicio, string $dataFim): array
    {
        $stmt = $this->safePrepare(
            "SELECT colaborador_id, data
             FROM ponto_anotacoes_he
             WHERE data BETWEEN ? AND ?
               AND sobreaviso = 'Sim'"
        );
        $stmt->bind_param('ss', $dataInicio, $dataFim);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function listEscalasColaboradoresInRange(string $dataInicio, string $dataFim): array
    {
        $stmt = $this->safePrepare(
            "SELECT pec.colaborador_id, pe.data_inicio, pe.data_fim
             FROM plantao_escala_colaboradores pec
             INNER JOIN plantao_escalas pe ON pe.id = pec.escala_id
             WHERE pe.data_inicio <= ? AND pe.data_fim >= ?"
        );
        $stmt->bind_param('ss', $dataFim, $dataInicio);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function listPlantaoEspecialColaboradoresInRange(string $dataInicio, string $dataFim): array
    {
        $stmt = $this->safePrepare(
            "SELECT colaborador_id, data, horario_inicio, horario_fim
             FROM plantao_especial
             WHERE colaborador_id IS NOT NULL
               AND data BETWEEN ? AND ?"
        );
        $stmt->bind_param('ss', $dataInicio, $dataFim);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function listHePorDiaInRange(string $dataInicio, string $dataFim): array
    {
        $stmt = $this->safePrepare(
            "SELECT colaborador_id, data, he_min
             FROM ponto_registros
             WHERE data BETWEEN ? AND ?
               AND he_min > 0"
        );
        $stmt->bind_param('ss', $dataInicio, $dataFim);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function upsertControleLancamento(array $data): bool
    {
        $stmt = $this->safePrepare(
            "INSERT INTO ponto_controle_lancamentos (
                colaborador_id,
                competencia,
                cc,
                total_horas_manual_min,
                total_sobreaviso_manual_min,
                carry_over_sobreaviso,
                carry_over_sobreaviso_min,
                carry_over_he,
                carry_over_he_min,
                lancado,
                data_lancamento,
                data_prevista_pagamento,
                observacao,
                oculto,
                updated_by
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
             ON DUPLICATE KEY UPDATE
                cc = VALUES(cc),
                total_horas_manual_min = VALUES(total_horas_manual_min),
                total_sobreaviso_manual_min = VALUES(total_sobreaviso_manual_min),
                carry_over_sobreaviso = VALUES(carry_over_sobreaviso),
                carry_over_sobreaviso_min = VALUES(carry_over_sobreaviso_min),
                carry_over_he = VALUES(carry_over_he),
                carry_over_he_min = VALUES(carry_over_he_min),
                lancado = VALUES(lancado),
                data_lancamento = VALUES(data_lancamento),
                data_prevista_pagamento = VALUES(data_prevista_pagamento),
                observacao = VALUES(observacao),
                oculto = 0,
                updated_by = VALUES(updated_by)"
        );

        $colaboradorId = (int) $data['colaborador_id'];
        $competencia = (string) $data['competencia'];
        $cc = $data['cc'] ?? null;
        $totalHorasManualMin = $data['total_horas_manual_min'] ?? null;
        $totalSobreavisoManualMin = $data['total_sobreaviso_manual_min'] ?? null;
        $carryOverSobreaviso = (int) ($data['carry_over_sobreaviso'] ?? 0);
        $carryOverSobreavisoMin = (int) ($data['carry_over_sobreaviso_min'] ?? 0);
        $carryOverHe = (int) ($data['carry_over_he'] ?? 0);
        $carryOverHeMin = (int) ($data['carry_over_he_min'] ?? 0);
        $lancado = (int) ($data['lancado'] ?? 0);
        $dataLancamento = $data['data_lancamento'] ?? null;
        $dataPrevistaPagamento = $data['data_prevista_pagamento'] ?? null;
        $observacao = $data['observacao'] ?? null;
        $updatedBy = $data['updated_by'] ?? null;

        $stmt->bind_param(
            'issiiiiiiissss',
            $colaboradorId,
            $competencia,
            $cc,
            $totalHorasManualMin,
            $totalSobreavisoManualMin,
            $carryOverSobreaviso,
            $carryOverSobreavisoMin,
            $carryOverHe,
            $carryOverHeMin,
            $lancado,
            $dataLancamento,
            $dataPrevistaPagamento,
            $observacao,
            $updatedBy
        );
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    public function hideControleCompetencia(int $colaboradorId, string $competencia, ?string $username = null): bool
    {
        $stmt = $this->safePrepare(
            "INSERT INTO ponto_controle_lancamentos (
                colaborador_id,
                competencia,
                lancado,
                carry_over_sobreaviso,
                carry_over_sobreaviso_min,
                carry_over_he,
                carry_over_he_min,
                oculto,
                updated_by
             ) VALUES (?, ?, 0, 0, 0, 0, 0, 1, ?)
             ON DUPLICATE KEY UPDATE
                oculto = 1,
                lancado = 0,
                total_horas_manual_min = NULL,
                total_sobreaviso_manual = NULL,
                total_sobreaviso_manual_min = NULL,
                carry_over_sobreaviso = 0,
                carry_over_sobreaviso_min = 0,
                carry_over_he = 0,
                carry_over_he_min = 0,
                data_lancamento = NULL,
                data_prevista_pagamento = NULL,
                observacao = NULL,
                updated_by = VALUES(updated_by)"
        );
        $stmt->bind_param('iss', $colaboradorId, $competencia, $username);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    public function fillColaboradorCcIfEmpty(int $colaboradorId, string $cc): bool
    {
        $stmt = $this->safePrepare(
            "UPDATE ponto_colaboradores
             SET cc = ?
             WHERE id = ? AND (cc IS NULL OR TRIM(cc) = '')"
        );
        $stmt->bind_param('si', $cc, $colaboradorId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    public function listCentrosDeCustoOptions(): array
    {
        $stmt = $this->safePrepare(
            "SELECT DISTINCT valor
             FROM (
                SELECT TRIM(cc) AS valor FROM ponto_colaboradores WHERE cc IS NOT NULL AND TRIM(cc) != ''
                UNION
                SELECT TRIM(valor) AS valor FROM inventario_cc_options WHERE valor IS NOT NULL AND TRIM(valor) != ''
             ) t
             ORDER BY valor ASC"
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return array_values(array_map(static fn (array $r): string => (string) $r['valor'], $rows));
    }

    public function listColaboradoresOptions(): array
    {
        $stmt = $this->safePrepare(
            "SELECT id, matricula, nome, cc, funcao, turno
             FROM ponto_colaboradores
             ORDER BY nome ASC"
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function listEquipesOptions(): array
    {
        $stmt = $this->safePrepare(
            "SELECT id, nome, tecnico, placa, veiculo, contrato, contato
             FROM equipes
             WHERE ativo = 1
             ORDER BY nome ASC"
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function listEscalas(?string $tipo = null, ?string $dataInicio = null, ?string $dataFim = null): array
    {
        $sql = "SELECT
                    pe.id,
                    pe.tipo,
                    pe.periodo_label,
                    pe.data_inicio,
                    pe.data_fim,
                    pe.equipe_id,
                    e.nome AS equipe_nome,
                    pe.colaboradores_texto,
                    pe.contato_equipe,
                    pe.created_by,
                    pe.created_at,
                    pe.updated_at
                FROM plantao_escalas pe
                LEFT JOIN equipes e ON e.id = pe.equipe_id
                WHERE 1=1";

        $types = '';
        $params = [];

        if ($tipo !== null && $tipo !== '') {
            $sql .= " AND pe.tipo = ?";
            $types .= 's';
            $params[] = $tipo;
        }
        if ($dataInicio !== null && $dataInicio !== '') {
            $sql .= " AND pe.data_fim >= ?";
            $types .= 's';
            $params[] = $dataInicio;
        }
        if ($dataFim !== null && $dataFim !== '') {
            $sql .= " AND pe.data_inicio <= ?";
            $types .= 's';
            $params[] = $dataFim;
        }

        $sql .= " ORDER BY pe.data_inicio ASC, pe.id ASC";

        $stmt = $this->safePrepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if ($rows === []) {
            return [];
        }

        $escalaIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $linksMap = $this->fetchEscalaColaboradoresMap($escalaIds);

        foreach ($rows as &$row) {
            $id = (int) $row['id'];
            $row['id'] = $id;
            $row['equipe_id'] = $row['equipe_id'] !== null ? (int) $row['equipe_id'] : null;
            $row['colaborador_ids'] = $linksMap[$id]['ids'] ?? [];
            $row['colaboradores_vinculados'] = $linksMap[$id]['items'] ?? [];
        }
        unset($row);

        return $rows;
    }

    public function findEscalaById(int $id): ?array
    {
        $stmt = $this->safePrepare(
            "SELECT id, tipo, periodo_label, data_inicio, data_fim, equipe_id, colaboradores_texto, contato_equipe
             FROM plantao_escalas
             WHERE id = ?"
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return null;
        }

        $linksMap = $this->fetchEscalaColaboradoresMap([$id]);
        $row['id'] = (int) $row['id'];
        $row['equipe_id'] = $row['equipe_id'] !== null ? (int) $row['equipe_id'] : null;
        $row['colaborador_ids'] = $linksMap[$id]['ids'] ?? [];
        $row['colaboradores_vinculados'] = $linksMap[$id]['items'] ?? [];

        return $row;
    }

    public function saveEscala(array $data, array $colaboradorIds = []): int
    {
        $stmt = $this->safePrepare(
            "INSERT INTO plantao_escalas (
                tipo, periodo_label, data_inicio, data_fim, equipe_id, colaboradores_texto, contato_equipe, created_by
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $tipo = (string) $data['tipo'];
        $periodoLabel = (string) $data['periodo_label'];
        $dataInicio = (string) $data['data_inicio'];
        $dataFim = (string) $data['data_fim'];
        $equipeId = $data['equipe_id'] ?? null;
        $colaboradoresTexto = (string) $data['colaboradores_texto'];
        $contatoEquipe = $data['contato_equipe'] ?? null;
        $createdBy = $data['created_by'] ?? null;

        $stmt->bind_param(
            'ssssissi',
            $tipo,
            $periodoLabel,
            $dataInicio,
            $dataFim,
            $equipeId,
            $colaboradoresTexto,
            $contatoEquipe,
            $createdBy
        );
        $stmt->execute();
        $newId = (int) $this->conn->insert_id;
        $stmt->close();

        $this->syncEscalaColaboradores($newId, $colaboradorIds);

        return $newId;
    }

    public function updateEscala(int $id, array $data, array $colaboradorIds = []): bool
    {
        $stmt = $this->safePrepare(
            "UPDATE plantao_escalas
             SET tipo = ?, periodo_label = ?, data_inicio = ?, data_fim = ?, equipe_id = ?, colaboradores_texto = ?, contato_equipe = ?
             WHERE id = ?"
        );

        $tipo = (string) $data['tipo'];
        $periodoLabel = (string) $data['periodo_label'];
        $dataInicio = (string) $data['data_inicio'];
        $dataFim = (string) $data['data_fim'];
        $equipeId = $data['equipe_id'] ?? null;
        $colaboradoresTexto = (string) $data['colaboradores_texto'];
        $contatoEquipe = $data['contato_equipe'] ?? null;

        $stmt->bind_param(
            'ssssissi',
            $tipo,
            $periodoLabel,
            $dataInicio,
            $dataFim,
            $equipeId,
            $colaboradoresTexto,
            $contatoEquipe,
            $id
        );
        $ok = $stmt->execute();
        $stmt->close();

        $this->syncEscalaColaboradores($id, $colaboradorIds);

        return $ok;
    }

    public function deleteEscala(int $id): bool
    {
        $stmt = $this->safePrepare('DELETE FROM plantao_escalas WHERE id = ?');
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    public function findEscalaDuplicate(string $tipo, string $dataInicio, string $dataFim, string $colaboradoresTexto): bool
    {
        $stmt = $this->safePrepare(
            "SELECT id
             FROM plantao_escalas
             WHERE tipo = ?
               AND data_inicio = ?
               AND data_fim = ?
               AND TRIM(colaboradores_texto) = TRIM(?)
             LIMIT 1"
        );
        $stmt->bind_param('ssss', $tipo, $dataInicio, $dataFim, $colaboradoresTexto);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row !== null;
    }

    public function findPlantaoEspecialDuplicate(string $dataIso, string $horarioInicio, string $horarioFim, string $colaboradorNome): bool
    {
        $stmt = $this->safePrepare(
            "SELECT id
             FROM plantao_especial
             WHERE data = ?
               AND horario_inicio = ?
               AND horario_fim = ?
               AND TRIM(colaborador_nome) = TRIM(?)
             LIMIT 1"
        );
        $stmt->bind_param('ssss', $dataIso, $horarioInicio, $horarioFim, $colaboradorNome);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row !== null;
    }

    public function listPlantaoEspecial(?string $dataInicio = null, ?string $dataFim = null): array
    {
        $sql = "SELECT
                    pe.id,
                    pe.data,
                    pe.horario_inicio,
                    pe.horario_fim,
                    pe.colaborador_id,
                    c.nome AS colaborador_cadastro_nome,
                    pe.colaborador_nome,
                    pe.observacao,
                    pe.created_by,
                    pe.created_at,
                    pe.updated_at
                FROM plantao_especial pe
                LEFT JOIN ponto_colaboradores c ON c.id = pe.colaborador_id
                WHERE 1=1";

        $types = '';
        $params = [];

        if ($dataInicio !== null && $dataInicio !== '') {
            $sql .= " AND pe.data >= ?";
            $types .= 's';
            $params[] = $dataInicio;
        }
        if ($dataFim !== null && $dataFim !== '') {
            $sql .= " AND pe.data <= ?";
            $types .= 's';
            $params[] = $dataFim;
        }

        $sql .= " ORDER BY pe.data ASC, pe.horario_inicio ASC, pe.id ASC";

        $stmt = $this->safePrepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['colaborador_id'] = $row['colaborador_id'] !== null ? (int) $row['colaborador_id'] : null;
        }
        unset($row);

        return $rows;
    }

    public function findPlantaoEspecialById(int $id): ?array
    {
        $stmt = $this->safePrepare(
            "SELECT id, data, horario_inicio, horario_fim, colaborador_id, colaborador_nome, observacao
             FROM plantao_especial
             WHERE id = ?"
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['colaborador_id'] = $row['colaborador_id'] !== null ? (int) $row['colaborador_id'] : null;

        return $row;
    }

    public function savePlantaoEspecial(array $data): int
    {
        $stmt = $this->safePrepare(
            "INSERT INTO plantao_especial (
                data, horario_inicio, horario_fim, colaborador_id, colaborador_nome, observacao, created_by
             ) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $dataIso = (string) $data['data'];
        $horarioInicio = (string) $data['horario_inicio'];
        $horarioFim = (string) $data['horario_fim'];
        $colaboradorId = $data['colaborador_id'] ?? null;
        $colaboradorNome = (string) $data['colaborador_nome'];
        $observacao = $data['observacao'] ?? null;
        $createdBy = $data['created_by'] ?? null;

        $stmt->bind_param(
            'sssissi',
            $dataIso,
            $horarioInicio,
            $horarioFim,
            $colaboradorId,
            $colaboradorNome,
            $observacao,
            $createdBy
        );
        $stmt->execute();
        $newId = (int) $this->conn->insert_id;
        $stmt->close();

        return $newId;
    }

    public function updatePlantaoEspecial(int $id, array $data): bool
    {
        $stmt = $this->safePrepare(
            "UPDATE plantao_especial
             SET data = ?, horario_inicio = ?, horario_fim = ?, colaborador_id = ?, colaborador_nome = ?, observacao = ?
             WHERE id = ?"
        );

        $dataIso = (string) $data['data'];
        $horarioInicio = (string) $data['horario_inicio'];
        $horarioFim = (string) $data['horario_fim'];
        $colaboradorId = $data['colaborador_id'] ?? null;
        $colaboradorNome = (string) $data['colaborador_nome'];
        $observacao = $data['observacao'] ?? null;

        $stmt->bind_param(
            'sssissi',
            $dataIso,
            $horarioInicio,
            $horarioFim,
            $colaboradorId,
            $colaboradorNome,
            $observacao,
            $id
        );
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    public function deletePlantaoEspecial(int $id): bool
    {
        $stmt = $this->safePrepare('DELETE FROM plantao_especial WHERE id = ?');
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    private function fetchEscalaColaboradoresMap(array $escalaIds): array
    {
        if ($escalaIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($escalaIds), '?'));
        $types = str_repeat('i', count($escalaIds));
        $sql = "SELECT pec.escala_id, pec.colaborador_id, c.nome
                FROM plantao_escala_colaboradores pec
                INNER JOIN ponto_colaboradores c ON c.id = pec.colaborador_id
                WHERE pec.escala_id IN ($placeholders)
                ORDER BY c.nome ASC";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$escalaIds);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $map = [];
        foreach ($rows as $row) {
            $escalaId = (int) $row['escala_id'];
            $colabId = (int) $row['colaborador_id'];
            if (!isset($map[$escalaId])) {
                $map[$escalaId] = ['ids' => [], 'items' => []];
            }
            $map[$escalaId]['ids'][] = $colabId;
            $map[$escalaId]['items'][] = [
                'id' => $colabId,
                'nome' => (string) $row['nome'],
            ];
        }

        return $map;
    }

    private function syncEscalaColaboradores(int $escalaId, array $colaboradorIds): void
    {
        $delStmt = $this->safePrepare('DELETE FROM plantao_escala_colaboradores WHERE escala_id = ?');
        $delStmt->bind_param('i', $escalaId);
        $delStmt->execute();
        $delStmt->close();

        $uniqueIds = array_values(array_unique(array_filter(
            array_map('intval', $colaboradorIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($uniqueIds === []) {
            return;
        }

        $insStmt = $this->safePrepare(
            'INSERT INTO plantao_escala_colaboradores (escala_id, colaborador_id) VALUES (?, ?)'
        );
        foreach ($uniqueIds as $colabId) {
            $insStmt->bind_param('ii', $escalaId, $colabId);
            $insStmt->execute();
        }
        $insStmt->close();
    }
}
