# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

> **Importante:** este repo vive dentro de `/opt/homebrew`, así que Claude Code también carga `/opt/homebrew/CLAUDE.md` → `AGENTS.md` de **Homebrew** (Ruby, Sorbet, `brew lgtm`, "nunca commitear a main", sin `Co-Authored-By`, ortografía UK…). **Nada de eso aplica a este proyecto.** Este archivo manda.

## Qué es

**Mister Co. Reports**: plataforma PHP para que una agencia importe métricas de Meta Ads, Google Ads, TikTok Ads, Google Analytics 4 y redes orgánicas (Facebook/Instagram) y las muestre a sus clientes en dashboards y PDFs. Todo el código, la BD, las rutas y la UI están en **español** (`campanias`, `cliente`, `importaciones`…); mantener ese idioma en nombres nuevos y textos.

Stack: PHP 8.3 sin framework, MySQL 8, Composer (Guzzle, mPDF, phpdotenv, PHPMailer). No hay tests, linter ni build de frontend (CSS/JS planos en `public/`).

## Comandos

```bash
composer install                 # dependencias
php bin/generate-key.php         # genera APP_KEY en .env (cifra tokens Meta/Google y secretos 2FA)
php bin/migrate.php              # aplica TODAS las migraciones pendientes (ignora argumentos)
php bin/seed.php                 # catálogo de métricas + admin admin@misterco.test / admin1234
php bin/seed-demo-meta.php       # datos demo de Meta
php bin/seed-demo-tiktok.php     # datos demo de TikTok Ads (asigna al cliente piloto)
php bin/seed-demo-google.php     # datos demo de Google Ads con grupos de anuncios y anuncios
php -l src/Ruta/Archivo.php      # única verificación disponible: lint de sintaxis
```

Local: se sirve con el Apache de Homebrew en `http://localhost/reports` (`APP_PATH_PREFIX=/reports`). Logs PHP en `storage/logs/php-YYYY-MM-DD.log`.

## Arquitectura

**Request flow:** `public/index.php` → `Core\Application::bootstrap()` (carga `.env`, registra todo en `Core\Container`) → `config/routes.php` → `Core\Router::dispatch()` → cadena de middlewares → `Controller::metodo(Request): Response`.

- **Container manual:** cada repositorio/servicio nuevo se registra a mano con `$container->bind(...)` en `src/Core/Application.php`. Controllers y middlewares se autoregistran y reciben el `Container` en el constructor (service locator: `$this->container->get(X::class)`).
- **Rutas:** `config/routes.php`, con arrays de middlewares (`AuthMiddleware`, `AdminMiddleware`, `ClienteMiddleware`, `CsrfMiddleware`). Todo POST lleva `CsrfMiddleware`. El usuario autenticado llega en `$request->attributes['usuario']` (`Domain\Usuario`).
- **Path prefix:** la app vive bajo `/reports`. Usar siempre `$view->url()` en templates y `Response::redirect()` (que antepone el prefijo); nunca hardcodear rutas absolutas.
- **Vistas:** PHP plano en `templates/`, `View::render('carpeta/plantilla', $data)` con layout `layouts/main`. Escapar con `$this->e()`, formularios con `$this->csrfField()`. Los PDFs se renderizan desde `templates/pdf/` con mPDF (`ReportePdfService`) y se guardan en `storage/reportes/`.
- **Capas:** `Controllers` (Admin / Cliente / compartidos) → `Services` (lógica; `Services/Meta`, `Services/Google` y `Services/Tiktok` envuelven las APIs externas con Guzzle) → `Repositories` (SQL directo vía `Core\Database::select/selectOne/execute`, sin ORM).
- **Dos roles:** admin (agencia: conecta Meta/Google/TikTok, importa, asigna campañas a clientes, configura permisos y plantillas PDF, puede previsualizar como cliente) y cliente (solo ve lo asignado).

### Datos y permisos

- La importación es **manual y on-demand** (no hay cron de sync). Meta Ads → jerarquía `cuentas → campañas → adsets → anuncios` + `metricas_snapshots` diarios por nivel (único por `nivel, entidad_id, fecha`; campos extra en `metricas_extendidas` JSON). Google, TikTok y redes tienen sus propias tablas/importaciones. Google Ads importa métricas diarias por campaña y, aparte, por grupo de anuncios y anuncio (`google_ads_metricas_grupo_diarias` / `_anuncio_diarias`); los totales de campaña nunca se derivan de los grupos porque Performance Max no tiene grupos. TikTok Ads (`tiktok_*`) replica la jerarquía de Meta (campañas → grupos → anuncios, métricas diarias por anuncio) con asignación por campaña y anuncios ocultos propios (`permisos_cliente_tiktok_*`); sus dashboards/PDF van por `ReporteFuenteController` + `TiktokReporteService`, no por `DashboardService`.
- Importaciones largas (redes, TikTok) las conduce el **navegador por tramos**: `iniciar → tramo → … → finalizar`, cada paso una petición JSON corta, para mostrar progreso y evitar timeouts (ver `RedesSocialesController`, `templates/partials/progreso_importacion.php`).
- La **unidad de asignación a clientes es la campaña**. `PermisosService` gestiona campañas/anuncios ocultos y métricas deshabilitadas por cliente; `DashboardService` filtra todas las consultas por eso. Cualquier consulta nueva de cara al cliente debe respetar esos filtros.
- El "resultado" de una campaña depende de su objetivo efectivo (`Domain\ObjetivoCampania`): leads, conversaciones, alcance, interacciones, etc.
- **Armar reporte** (`ReporteCombinadoController` + `ReporteCombinadoService`): el cliente combina campañas de Meta/Google/TikTok, propiedades GA4 y páginas/cuentas de redes en un período; se ve como un dashboard (grupos de anuncios y anuncios vía los parciales `meta_adsets_anuncios`, `google_grupos_anuncios`, `tiktok_grupos_anuncios`, compartidos con los detalles de campaña) y se exporta en PDF. Cada reporte queda en `reportes_combinados` (historial, deduplicado por huella). Las **Plantillas** (`PlantillaPdfRepository::SECCIONES_DISPONIBLES`) deciden sus secciones y las del PDF de Meta.
- Los dashboards de Meta/Google/TikTok aceptan `campanias=1,2` (`Domain\SeleccionCampanias`) para filtrar campañas en pantalla y en el PDF; nunca amplía lo asignado.
- Soporte: el número del botón flotante de WhatsApp de los clientes se guarda en `configuracion` (`soporte.whatsapp_numero`) desde Admin → Soporte.
- **Conexiones múltiples** (`conexiones`, `ConexionRepository`): cada cuenta conectada de una plataforma es una fila con su credencial cifrada (y `expira_en` para los tokens OAuth de Meta). Google, Meta y TikTok funcionan así: cada cuenta/propiedad/página guarda `conexion_id` (la conexión que la sincronizó) y se importa con esa (`*TokenService::clienteDeConexion()`); las cuentas de Instagram usan la de su página. `NULL` = su conexión se desconectó. Los tokens únicos viejos de `configuracion` se migran solos al primer uso.
- Tokens Meta/Google y secretos 2FA se guardan cifrados con `Core\Encryptor` (`APP_KEY`); rotar la key invalida esos datos.

### Migraciones

SQL plano numerado en `database/migrations/NNNN_descripcion.sql`, aplicado en orden y registrado en la tabla `migraciones`. Nunca editar una migración ya aplicada: crear la siguiente. Producción corre MySQL con `sql_mode=NO_ENGINE_SUBSTITUTION` (sin `ONLY_FULL_GROUP_BY`), pero las consultas deberían funcionar también con el modo estricto local.

## Diseño

- Sistema de diseño de Mister Co.: `public/css/app.css` es la fuente de verdad (tokens en `:root` + componentes). Está publicado como referencia en https://claude.ai/artifact/FQkx2FnnY2wfH1BgaXAPBE; si cambian tokens o componentes, actualizarlo.
- Marco: los partials `topbar`, `cliente_header` y `admin_header` emiten `.topbar`, `.rail` y `.sidebar` como hijos directos de `<main class="app-main">` (grilla); el contenido de cada página va en `<section class="shell__body">`.
- Íconos con `$view->icono('nombre')` (SVG, nunca emojis); estados de Meta con `$view->estadoMeta()`; variaciones y sparklines con `Domain\Tendencia`.
- Fuentes Montserrat y Hanken Grotesk servidas desde `public/fonts/` (la CSP no permite Google Fonts). Gráficos Chart.js dentro de `.grafico__lienzo` con `maintainAspectRatio: false`.
- El resumen de Meta Ads es un partial compartido (`partials/meta_resumen.php`) entre el cliente y la vista previa del admin; los datos salen de `DashboardService::resumenMeta()`, que incluye el período anterior para comparar.

## Convenciones

- `declare(strict_types=1);`, clases `final`, propiedades `readonly` por constructor, namespace `MisterCo\Reports\` (PSR-4 en `src/`).
- Acciones relevantes de admin se registran con `AuditService::registrar(...)`; errores de API con `MetaApiException` / `GoogleApiException` y se muestran vía `$session->flash('error', ...)`.
- Commits: prefijo convencional (`feat:`, `fix:`) + descripción en español del cambio visible para el usuario, p. ej. `feat: el dashboard muestra solo las fuentes con datos asignados`. Se trabaja directo sobre `main`.

## Deploy

`DEPLOY.md` describe un droplet en `reports.mister.com.py`, pero está **desactualizado**: producción real es `https://codexpy.com/reports/` (CentOS, PHP 8.3 en `/opt/php8-3/bin/php-cli`). `/production/` contiene copias locales de config con secretos y está en `.gitignore`; no commitearlo.
