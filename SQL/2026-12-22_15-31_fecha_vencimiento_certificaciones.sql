-- Cambio aplicado localmente el 22/12/2026 a las 15:31.
-- Revisa las copias de seguridad antes de ejecutar.
ALTER TABLE certificaciones_auditorias
    ADD COLUMN fecha_vencimiento DATE NULL AFTER fecha_documento,
    ADD INDEX idx_certificaciones_vencimiento (fecha_vencimiento);
