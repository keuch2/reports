-- Historial de reportes combinados ("Armar reporte"): cada reporte que se
-- arma queda guardado como referencia, con su período, su selección de
-- campañas/propiedades/redes, un resumen de la inversión al momento de
-- generarlo y, si se exportó, el PDF.
--
-- `huella` identifica la combinación cliente + período + selección + plantilla:
-- volver a armar el mismo reporte actualiza el registro en lugar de duplicarlo.
-- La plantilla (reportes_pdf_plantillas) define qué secciones lleva el reporte.

CREATE TABLE reportes_combinados (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL,
    huella CHAR(40) NOT NULL,
    nombre VARCHAR(200) NOT NULL,
    rango_inicio DATE NOT NULL,
    rango_fin DATE NOT NULL,
    -- {"meta": [1, 2], "tiktok": [5], ...}
    seleccion JSON NOT NULL,
    plantilla_id INT UNSIGNED NULL,
    -- Inversión por plataforma al generarlo: [{"fuente","nombre","moneda","gasto"}, ...]
    resumen JSON NULL,
    creado_por_usuario_id INT UNSIGNED NOT NULL,
    actualizado_por_usuario_id INT UNSIGNED NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    veces INT UNSIGNED NOT NULL DEFAULT 1,
    pdf_ruta VARCHAR(500) NULL,
    pdf_tamanio INT UNSIGNED NULL,
    pdf_generado_en DATETIME NULL,
    UNIQUE KEY uq_reportes_combinados_huella (cliente_id, huella),
    KEY idx_reportes_combinados_cliente (cliente_id, actualizado_en),
    CONSTRAINT fk_rc_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_rc_plantilla FOREIGN KEY (plantilla_id) REFERENCES reportes_pdf_plantillas(id) ON DELETE SET NULL,
    CONSTRAINT fk_rc_creado_por FOREIGN KEY (creado_por_usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rc_actualizado_por FOREIGN KEY (actualizado_por_usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plantillas: dos secciones nuevas del reporte combinado. Las plantillas
-- existentes las suman, así siguen mostrando todo (el PDF de Meta no las usa).
UPDATE reportes_pdf_plantillas
   SET estructura = JSON_ARRAY_APPEND(
           JSON_ARRAY_APPEND(estructura, '$.secciones', 'grupos_y_anuncios'),
           '$.secciones', 'publicaciones')
 WHERE JSON_TYPE(JSON_EXTRACT(estructura, '$.secciones')) = 'ARRAY'
   AND NOT JSON_CONTAINS(estructura, '"grupos_y_anuncios"', '$.secciones');
