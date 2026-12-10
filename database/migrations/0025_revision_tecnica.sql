-- Funcionamiento técnico del informe web: revisión de un sitio a demanda
-- (velocidad en celulares con PageSpeed Insights + recorrido del sitio que
-- detecta páginas 404 y enlaces rotos). La conduce el navegador por tramos.

CREATE TABLE revisiones_tecnicas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Dominio sin "www." (clave para mostrar la última revisión del sitio).
    dominio VARCHAR(255) NOT NULL,
    url_inicio VARCHAR(500) NOT NULL,
    cliente_id INT UNSIGNED NULL,
    iniciada_por_usuario_id INT UNSIGNED NULL,
    estado ENUM('en_curso', 'completada', 'fallida') NOT NULL DEFAULT 'en_curso',
    -- Resultados de PageSpeed por página clave (lista JSON; pendientes hasta medirse).
    velocidad JSON NULL,
    error_mensaje VARCHAR(500) NULL,
    iniciada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finalizada_en DATETIME NULL,
    KEY idx_revisiones_dominio (dominio, estado, iniciada_en),
    CONSTRAINT fk_revisiones_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL,
    CONSTRAINT fk_revisiones_usuario FOREIGN KEY (iniciada_por_usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cola y resultado del recorrido: páginas del sitio (se descargan y se leen
-- sus enlaces) y enlaces a otros sitios (solo se comprueba que respondan).
CREATE TABLE revision_tecnica_urls (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    revision_id INT UNSIGNED NOT NULL,
    url VARCHAR(2048) NOT NULL,
    url_hash CHAR(40) NOT NULL,
    tipo ENUM('pagina', 'externo') NOT NULL,
    -- Primera página donde apareció el enlace y cuántas veces apareció.
    encontrada_en VARCHAR(2048) NULL,
    texto_enlace VARCHAR(255) NULL,
    apariciones INT UNSIGNED NOT NULL DEFAULT 1,
    profundidad TINYINT UNSIGNED NOT NULL DEFAULT 0,
    revisada TINYINT(1) NOT NULL DEFAULT 0,
    estado_http SMALLINT UNSIGNED NULL,
    error VARCHAR(255) NULL,
    tiempo_ms INT UNSIGNED NULL,
    UNIQUE KEY uq_revision_url (revision_id, url_hash),
    KEY idx_revision_pendientes (revision_id, revisada, tipo, profundidad),
    CONSTRAINT fk_revision_urls FOREIGN KEY (revision_id) REFERENCES revisiones_tecnicas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
