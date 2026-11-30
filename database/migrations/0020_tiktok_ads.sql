-- TikTok Ads: misma lógica que Meta Ads y Google Ads.
-- El admin conecta TikTok for Business (OAuth), sincroniza las cuentas
-- publicitarias (advertisers), importa on-demand la jerarquía
-- campañas → grupos de anuncios → anuncios con métricas diarias por anuncio,
-- y asigna campañas a cada cliente. Dentro de una campaña asignada puede
-- ocultar anuncios puntuales.

CREATE TABLE tiktok_cuentas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    advertiser_id VARCHAR(30) NOT NULL,
    nombre VARCHAR(200) NOT NULL,
    moneda VARCHAR(10) NULL,
    zona_horaria VARCHAR(50) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultima_sincronizacion_en DATETIME NULL,
    UNIQUE KEY uq_tiktok_cuentas_advertiser (advertiser_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tiktok_campanias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tiktok_campaign_id VARCHAR(30) NOT NULL,
    cuenta_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    objetivo VARCHAR(50) NULL,
    estado VARCHAR(50) NULL,
    presupuesto DECIMAL(15,2) NULL,
    modo_presupuesto VARCHAR(40) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tiktok_campanias (cuenta_id, tiktok_campaign_id),
    CONSTRAINT fk_tiktok_campanias_cuenta FOREIGN KEY (cuenta_id) REFERENCES tiktok_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tiktok_grupos_anuncios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tiktok_adgroup_id VARCHAR(30) NOT NULL,
    campania_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    estado VARCHAR(50) NULL,
    objetivo_optimizacion VARCHAR(50) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tiktok_grupos (campania_id, tiktok_adgroup_id),
    CONSTRAINT fk_tiktok_grupos_campania FOREIGN KEY (campania_id) REFERENCES tiktok_campanias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tiktok_anuncios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tiktok_ad_id VARCHAR(30) NOT NULL,
    grupo_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    estado VARCHAR(50) NULL,
    texto TEXT NULL,
    video_id VARCHAR(60) NULL,
    -- Portada del video o primera imagen. La URL de TikTok vence: se guarda una
    -- copia en storage/media/ (ImagenesLocales) y la URL queda de respaldo.
    imagen_url TEXT NULL,
    imagen_local VARCHAR(60) NULL,
    url_destino TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tiktok_anuncios (grupo_id, tiktok_ad_id),
    CONSTRAINT fk_tiktok_anuncios_grupo FOREIGN KEY (grupo_id) REFERENCES tiktok_grupos_anuncios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Métricas diarias por anuncio. El alcance no es aditivo entre días ni entre
-- anuncios: la suma de un período es una aproximación (igual que en Meta).
CREATE TABLE tiktok_metricas_diarias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    anuncio_id INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    gasto DECIMAL(15,2) NOT NULL DEFAULT 0,
    impresiones BIGINT UNSIGNED NOT NULL DEFAULT 0,
    clicks BIGINT UNSIGNED NOT NULL DEFAULT 0,
    alcance BIGINT UNSIGNED NOT NULL DEFAULT 0,
    conversiones DECIMAL(15,2) NOT NULL DEFAULT 0,
    reproducciones BIGINT UNSIGNED NOT NULL DEFAULT 0,
    vistas_2s BIGINT UNSIGNED NOT NULL DEFAULT 0,
    vistas_6s BIGINT UNSIGNED NOT NULL DEFAULT 0,
    vistas_completas BIGINT UNSIGNED NOT NULL DEFAULT 0,
    me_gusta BIGINT UNSIGNED NOT NULL DEFAULT 0,
    comentarios BIGINT UNSIGNED NOT NULL DEFAULT 0,
    compartidos BIGINT UNSIGNED NOT NULL DEFAULT 0,
    seguidores BIGINT UNSIGNED NOT NULL DEFAULT 0,
    visitas_perfil BIGINT UNSIGNED NOT NULL DEFAULT 0,
    importado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tiktok_metricas (anuncio_id, fecha),
    KEY idx_tiktok_metricas_fecha (fecha),
    CONSTRAINT fk_tiktok_metricas_anuncio FOREIGN KEY (anuncio_id) REFERENCES tiktok_anuncios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Asignación: la unidad es la campaña (como en Meta y Google Ads).
CREATE TABLE permisos_cliente_tiktok_campania (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL,
    campania_id INT UNSIGNED NOT NULL,
    otorgado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pctt_campania (cliente_id, campania_id),
    CONSTRAINT fk_pctt_campania_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_pctt_campania_campania FOREIGN KEY (campania_id) REFERENCES tiktok_campanias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anuncios ocultos al cliente dentro de sus campañas asignadas.
CREATE TABLE permisos_cliente_tiktok_anuncio (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL,
    anuncio_id INT UNSIGNED NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pctt_anuncio (cliente_id, anuncio_id),
    CONSTRAINT fk_pctt_anuncio_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_pctt_anuncio_anuncio FOREIGN KEY (anuncio_id) REFERENCES tiktok_anuncios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La importación la conduce el navegador por tramos (iniciar → tramo → … →
-- finalizar), como Facebook/Instagram: el reporte diario de TikTok acepta
-- rangos de hasta 30 días por consulta.
CREATE TABLE importaciones_tiktok (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cuenta_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    rango_inicio DATE NOT NULL,
    rango_fin DATE NOT NULL,
    estado ENUM('en_curso','completada','fallida') NOT NULL DEFAULT 'en_curso',
    iniciado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finalizado_en DATETIME NULL,
    entidades_afectadas INT UNSIGNED NOT NULL DEFAULT 0,
    filas_afectadas INT UNSIGNED NOT NULL DEFAULT 0,
    error_mensaje TEXT NULL,
    avisos JSON NULL,
    KEY idx_imp_tiktok_fecha (iniciado_en),
    CONSTRAINT fk_imp_tiktok_cuenta FOREIGN KEY (cuenta_id) REFERENCES tiktok_cuentas(id) ON DELETE CASCADE,
    CONSTRAINT fk_imp_tiktok_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
