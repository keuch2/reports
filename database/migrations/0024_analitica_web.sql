-- Informe web completo (Google Analytics 4 + Search Console): se consulta en
-- vivo a las APIs de Google con un caché de 24 h, en lugar de importar todo a
-- tablas (son decenas de cruces por página, fuente, dispositivo, ciudad…).

-- Permisos (scopes) que otorgó cada conexión: Search Console requiere uno
-- nuevo y las cuentas conectadas antes no lo tienen hasta reconectar.
ALTER TABLE conexiones
    ADD COLUMN alcances TEXT NULL AFTER credencial_cifrada;

-- Sitios de Search Console accesibles con cada cuenta de Google conectada.
CREATE TABLE search_console_sitios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- "https://www.ejemplo.com/" (prefijo de URL) o "sc-domain:ejemplo.com" (dominio).
    site_url VARCHAR(255) NOT NULL,
    permiso VARCHAR(40) NULL,
    conexion_id INT UNSIGNED NULL,
    -- Palabras que identifican búsquedas de marca ("automaq, cat, caterpillar"):
    -- separan las búsquedas de la marca de las genéricas de productos.
    terminos_marca TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultima_sincronizacion_en DATETIME NULL,
    UNIQUE KEY uq_sc_sitios (site_url),
    CONSTRAINT fk_sc_sitios_conexion FOREIGN KEY (conexion_id) REFERENCES conexiones(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permisos_cliente_search_console (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL,
    sitio_id INT UNSIGNED NOT NULL,
    otorgado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pcsc (cliente_id, sitio_id),
    CONSTRAINT fk_pcsc_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_pcsc_sitio FOREIGN KEY (sitio_id) REFERENCES search_console_sitios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Caché de respuestas de las APIs (clave = hash de fuente + consulta).
CREATE TABLE cache_api (
    clave CHAR(40) PRIMARY KEY,
    fuente VARCHAR(40) NOT NULL,
    datos MEDIUMTEXT NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_en DATETIME NOT NULL,
    KEY idx_cache_api_expira (expira_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
