-- Google Ads: resultados por grupo de anuncios y por anuncio.
-- Se importan junto con las campañas (misma importación on-demand). Los totales
-- de la campaña siguen saliendo de google_ads_metricas_diarias: Performance Max
-- y otras campañas sin grupos de anuncios no tienen filas en estas tablas, así
-- que la suma de los grupos puede ser menor que la de la campaña.

CREATE TABLE google_ads_grupos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    google_ad_group_id VARCHAR(30) NOT NULL,
    campania_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    estado VARCHAR(30) NULL,
    tipo VARCHAR(50) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gads_grupos (campania_id, google_ad_group_id),
    CONSTRAINT fk_gads_grupos_campania FOREIGN KEY (campania_id) REFERENCES google_ads_campanias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE google_ads_anuncios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    google_ad_id VARCHAR(30) NOT NULL,
    grupo_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NULL,
    tipo VARCHAR(50) NULL,
    estado VARCHAR(30) NULL,
    -- Títulos y descripciones de anuncios adaptables (búsqueda / display): listas de textos.
    titulos JSON NULL,
    descripciones JSON NULL,
    url_final TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gads_anuncios (grupo_id, google_ad_id),
    CONSTRAINT fk_gads_anuncios_grupo FOREIGN KEY (grupo_id) REFERENCES google_ads_grupos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE google_ads_metricas_grupo_diarias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    grupo_id INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    gasto DECIMAL(15,2) NOT NULL DEFAULT 0,
    impresiones BIGINT UNSIGNED NOT NULL DEFAULT 0,
    clicks BIGINT UNSIGNED NOT NULL DEFAULT 0,
    conversiones DECIMAL(15,2) NOT NULL DEFAULT 0,
    valor_conversiones DECIMAL(15,2) NOT NULL DEFAULT 0,
    importado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gads_metricas_grupo (grupo_id, fecha),
    KEY idx_gads_metricas_grupo_fecha (fecha),
    CONSTRAINT fk_gads_metricas_grupo FOREIGN KEY (grupo_id) REFERENCES google_ads_grupos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE google_ads_metricas_anuncio_diarias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    anuncio_id INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    gasto DECIMAL(15,2) NOT NULL DEFAULT 0,
    impresiones BIGINT UNSIGNED NOT NULL DEFAULT 0,
    clicks BIGINT UNSIGNED NOT NULL DEFAULT 0,
    conversiones DECIMAL(15,2) NOT NULL DEFAULT 0,
    valor_conversiones DECIMAL(15,2) NOT NULL DEFAULT 0,
    importado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gads_metricas_anuncio (anuncio_id, fecha),
    KEY idx_gads_metricas_anuncio_fecha (fecha),
    CONSTRAINT fk_gads_metricas_anuncio FOREIGN KEY (anuncio_id) REFERENCES google_ads_anuncios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
