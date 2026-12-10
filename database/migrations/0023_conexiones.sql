-- Conexiones múltiples con las plataformas: en lugar de un único token global
-- por plataforma (configuracion: google.refresh_token), cada cuenta conectada
-- es una fila. Empieza con Google (Analytics y Google Ads comparten el mismo
-- OAuth); Meta y TikTok se suman después con plataforma = 'meta' / 'tiktok'.
--
-- La credencial va cifrada con Core\Encryptor (APP_KEY), igual que en
-- configuracion. La conexión Google existente se pasa a esta tabla la primera
-- vez que se usa (ConexionRepository::importarLegadoGoogle), sin reconectar.

CREATE TABLE conexiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plataforma VARCHAR(20) NOT NULL,
    -- Identificador de la cuenta en la plataforma (email de Google, id de usuario…).
    cuenta_externa VARCHAR(200) NOT NULL,
    nombre VARCHAR(200) NOT NULL,
    credencial_cifrada TEXT NOT NULL,
    creado_por_usuario_id INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ultima_sincronizacion_en DATETIME NULL,
    UNIQUE KEY uq_conexiones_cuenta (plataforma, cuenta_externa),
    CONSTRAINT fk_conexiones_usuario FOREIGN KEY (creado_por_usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Con qué conexión se accede a cada propiedad GA4 y cuenta de Google Ads.
-- NULL = su conexión se eliminó: hay que conectar una cuenta con acceso y sincronizar.
ALTER TABLE ga4_propiedades
    ADD COLUMN conexion_id INT UNSIGNED NULL AFTER zona_horaria,
    ADD CONSTRAINT fk_ga4_propiedades_conexion FOREIGN KEY (conexion_id) REFERENCES conexiones(id) ON DELETE SET NULL;

ALTER TABLE google_ads_cuentas
    ADD COLUMN conexion_id INT UNSIGNED NULL AFTER login_customer_id,
    ADD CONSTRAINT fk_gads_cuentas_conexion FOREIGN KEY (conexion_id) REFERENCES conexiones(id) ON DELETE SET NULL;
