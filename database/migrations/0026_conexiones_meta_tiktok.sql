-- Meta y TikTok pasan a conexiones múltiples (tabla `conexiones`, migración 0023):
-- cada usuario de Facebook / token de System User / cuenta de TikTok for Business
-- conectado es una fila, y cada cuenta publicitaria, página de Facebook y cuenta
-- de TikTok Ads recuerda con qué conexión se accede (la que la sincronizó).
-- Las cuentas de Instagram usan la conexión de su página de Facebook.
--
-- El token único de antes (configuracion: meta.system_user_token /
-- tiktok.access_token) se pasa solo a esta tabla la primera vez que se usa,
-- sin reconectar (MetaTokenService / TiktokTokenService::migrarLegado).

-- Vencimiento del acceso (los tokens OAuth de Meta duran ~60 días). NULL = no vence.
ALTER TABLE conexiones
    ADD COLUMN expira_en DATETIME NULL AFTER alcances;

-- NULL = su conexión se eliminó: hay que conectar una cuenta con acceso y sincronizar.
ALTER TABLE cuentas_publicitarias
    ADD COLUMN conexion_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_cuentas_publicitarias_conexion FOREIGN KEY (conexion_id) REFERENCES conexiones(id) ON DELETE SET NULL;

ALTER TABLE meta_paginas
    ADD COLUMN conexion_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_meta_paginas_conexion FOREIGN KEY (conexion_id) REFERENCES conexiones(id) ON DELETE SET NULL;

ALTER TABLE tiktok_cuentas
    ADD COLUMN conexion_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_tiktok_cuentas_conexion FOREIGN KEY (conexion_id) REFERENCES conexiones(id) ON DELETE SET NULL;
