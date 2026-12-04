-- ============================================================================
-- iFrações — Graph Knowledge Tracing (Graph KT) + recomendações do Llama
-- Data: 2026-11-17
--
-- O Graph KT NÃO grava domínio inferido: bkt_student_mastery continua sendo
-- só o BKT clássico (respostas diretas). As estimativas pelo grafo são
-- calculadas sob demanda (GraphKt_service) a partir de bkt_mastery_history.
--
--  * llm_diagnostics.kind ganha 'graph_kt' (recomendações/feedback do Llama em cache).
-- ============================================================================

ALTER TABLE `llm_diagnostics`
  MODIFY `kind` ENUM('patterns','diagnostic','graph_kt') NOT NULL DEFAULT 'diagnostic';
