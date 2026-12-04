-- 088_sync_pv_ciclo_from_scm.sql
-- Sincroniza pv.ciclo para PVs existentes com base na data do SCM vinculado (data_validacao -> data_execucao -> data)

UPDATE pv p
JOIN (
    SELECT
        pi.pv_id,
        SUBSTRING_INDEX(
            GROUP_CONCAT(
                COALESCE(
                    DATE_FORMAT(s.data_validacao, '%Y-%m'),
                    DATE_FORMAT(s.data_execucao, '%Y-%m'),
                    DATE_FORMAT(s.data, '%Y-%m')
                )
                ORDER BY COALESCE(s.data_validacao, s.data_execucao, s.data) DESC, s.id DESC
                SEPARATOR ','
            ),
            ',',
            1
        ) AS target_ciclo
    FROM pv_item pi
    JOIN scm s ON s.scm = pi.scm
    WHERE pi.scm IS NOT NULL AND pi.scm != ''
      AND COALESCE(s.data_validacao, s.data_execucao, s.data) IS NOT NULL
    GROUP BY pi.pv_id
) src ON src.pv_id = p.id
SET p.ciclo = src.target_ciclo
WHERE src.target_ciclo IS NOT NULL
  AND src.target_ciclo != ''
  AND (p.ciclo IS NULL OR p.ciclo != src.target_ciclo);
