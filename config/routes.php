<?php

declare(strict_types=1);

use MisterCo\Reports\Controllers\Admin\AuditoriaController;
use MisterCo\Reports\Controllers\Admin\ClienteController as AdminClienteController;
use MisterCo\Reports\Controllers\Admin\DosFactorController;
use MisterCo\Reports\Controllers\Admin\GoogleConexionController;
use MisterCo\Reports\Controllers\Admin\ImportacionController;
use MisterCo\Reports\Controllers\Admin\ImportacionHistoricoController;
use MisterCo\Reports\Controllers\Admin\MetaConexionController;
use MisterCo\Reports\Controllers\Admin\PermisosController;
use MisterCo\Reports\Controllers\Admin\PlantillaPdfController;
use MisterCo\Reports\Controllers\Admin\PreviewClienteController;
use MisterCo\Reports\Controllers\Admin\RedesSocialesController;
use MisterCo\Reports\Controllers\Admin\ReporteClienteController;
use MisterCo\Reports\Controllers\Admin\SoporteController;
use MisterCo\Reports\Controllers\Admin\TiktokConexionController;
use MisterCo\Reports\Controllers\Admin\UsuarioAdminController;
use MisterCo\Reports\Controllers\AuthController;
use MisterCo\Reports\Controllers\PerfilController;
use MisterCo\Reports\Controllers\Cliente\CampaniaController as ClienteCampaniaController;
use MisterCo\Reports\Controllers\Cliente\DashboardController as ClienteDashboardController;
use MisterCo\Reports\Controllers\Cliente\PreferenciasController as ClientePreferenciasController;
use MisterCo\Reports\Controllers\Cliente\ReporteController as ClienteReporteController;
use MisterCo\Reports\Controllers\ComparativoController;
use MisterCo\Reports\Controllers\HomeController;
use MisterCo\Reports\Controllers\MediaController;
use MisterCo\Reports\Controllers\PasswordResetController;
use MisterCo\Reports\Controllers\ReporteCombinadoController;
use MisterCo\Reports\Controllers\ReporteFuenteController;
use MisterCo\Reports\Core\Router;
use MisterCo\Reports\Middleware\AdminMiddleware;
use MisterCo\Reports\Middleware\AuthMiddleware;
use MisterCo\Reports\Middleware\ClienteMiddleware;
use MisterCo\Reports\Middleware\CsrfMiddleware;

return function (Router $router): void {
    $router->get('/', [HomeController::class, 'raiz']);

    $router->get('/login', [AuthController::class, 'mostrarLogin']);
    $router->post('/login', [AuthController::class, 'procesarLogin'], [CsrfMiddleware::class]);
    $router->post('/logout', [AuthController::class, 'logout'], [CsrfMiddleware::class]);

    // Recuperación de contraseña (público).
    $router->get('/password/solicitar', [PasswordResetController::class, 'mostrarSolicitud']);
    $router->post('/password/solicitar', [PasswordResetController::class, 'procesarSolicitud'], [CsrfMiddleware::class]);
    $router->get('/password/reset', [PasswordResetController::class, 'mostrarReset']);
    $router->post('/password/reset', [PasswordResetController::class, 'procesarReset'], [CsrfMiddleware::class]);

    // 2FA step (entre login y autenticado).
    $router->get('/2fa', [AuthController::class, 'mostrar2fa']);
    $router->post('/2fa', [AuthController::class, 'procesar2fa'], [CsrfMiddleware::class]);

    // Mi perfil (cualquier rol logueado)
    // Copias locales de imágenes de Meta (cualquier rol logueado).
    $router->get('/media/{archivo}', [MediaController::class, 'mostrar'], [AuthMiddleware::class]);

    $router->get('/mi-perfil', [PerfilController::class, 'mostrar'], [AuthMiddleware::class]);
    $router->post('/mi-perfil', [PerfilController::class, 'actualizarPerfil'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $router->post('/mi-perfil/password', [PerfilController::class, 'cambiarPassword'], [AuthMiddleware::class, CsrfMiddleware::class]);

    // --- Admin ---
    $admin = [AdminMiddleware::class];
    $adminCsrf = [AdminMiddleware::class, CsrfMiddleware::class];

    $router->get('/admin', [HomeController::class, 'admin'], $admin);

    $router->get('/admin/meta', [MetaConexionController::class, 'mostrar'], $admin);
    $router->get('/admin/meta/oauth/iniciar', [MetaConexionController::class, 'oauthIniciar'], $admin);
    $router->get('/admin/meta/oauth/callback', [MetaConexionController::class, 'oauthCallback'], $admin);
    $router->post('/admin/meta/conectar', [MetaConexionController::class, 'conectar'], $adminCsrf);
    $router->post('/admin/meta/desconectar', [MetaConexionController::class, 'desconectar'], $adminCsrf);
    $router->post('/admin/meta/sincronizar', [MetaConexionController::class, 'sincronizar'], $adminCsrf);
    $router->post('/admin/meta/redes/sincronizar', [RedesSocialesController::class, 'sincronizar'], $adminCsrf);

    // Google Ads + Google Analytics: conexión OAuth, sincronización e importación.
    $router->get('/admin/google', [GoogleConexionController::class, 'mostrar'], $admin);
    $router->get('/admin/google/oauth/iniciar', [GoogleConexionController::class, 'oauthIniciar'], $admin);
    $router->get('/admin/google/oauth/callback', [GoogleConexionController::class, 'oauthCallback'], $admin);
    $router->post('/admin/google/sincronizar', [GoogleConexionController::class, 'sincronizar'], $adminCsrf);
    $router->post('/admin/google/desconectar', [GoogleConexionController::class, 'desconectar'], $adminCsrf);
    $router->post('/admin/google/importar', [GoogleConexionController::class, 'importar'], $adminCsrf);
    $router->post('/admin/google/search-console/{id}/marca', [GoogleConexionController::class, 'guardarTerminosMarca'], $adminCsrf);
    $router->post('/admin/clientes/{id}/asignar-search-console', [AdminClienteController::class, 'asignarSearchConsole'], $adminCsrf);

    // TikTok Ads: conexión OAuth, sincronización de cuentas e importación por tramos.
    $router->get('/admin/tiktok', [TiktokConexionController::class, 'mostrar'], $admin);
    $router->get('/admin/tiktok/oauth/iniciar', [TiktokConexionController::class, 'oauthIniciar'], $admin);
    $router->get('/admin/tiktok/oauth/callback', [TiktokConexionController::class, 'oauthCallback'], $admin);
    $router->post('/admin/tiktok/sincronizar', [TiktokConexionController::class, 'sincronizar'], $adminCsrf);
    $router->post('/admin/tiktok/desconectar', [TiktokConexionController::class, 'desconectar'], $adminCsrf);

    $router->get('/admin/importar', [ImportacionController::class, 'mostrar'], $admin);
    $router->get('/admin/importar/campanias', [ImportacionController::class, 'campaniasEnVivo'], $admin);
    $router->post('/admin/importar', [ImportacionController::class, 'ejecutar'], $adminCsrf);
    $router->get('/admin/importar/redes', [RedesSocialesController::class, 'mostrar'], $admin);
    $router->post('/admin/importar/redes/iniciar', [RedesSocialesController::class, 'iniciar'], $adminCsrf);
    $router->post('/admin/importar/redes/{id}/tramo', [RedesSocialesController::class, 'tramo'], $adminCsrf);
    $router->post('/admin/importar/redes/{id}/finalizar', [RedesSocialesController::class, 'finalizar'], $adminCsrf);
    $router->get('/admin/importar/google', [GoogleConexionController::class, 'mostrarImportar'], $admin);
    $router->get('/admin/importar/tiktok', [TiktokConexionController::class, 'mostrarImportar'], $admin);
    $router->post('/admin/importar/tiktok/iniciar', [TiktokConexionController::class, 'importarIniciar'], $adminCsrf);
    $router->post('/admin/importar/tiktok/{id}/tramo', [TiktokConexionController::class, 'importarTramo'], $adminCsrf);
    $router->post('/admin/importar/tiktok/{id}/finalizar', [TiktokConexionController::class, 'importarFinalizar'], $adminCsrf);

    $router->get('/admin/clientes', [AdminClienteController::class, 'listar'], $admin);
    $router->get('/admin/clientes/nuevo', [AdminClienteController::class, 'mostrarNuevo'], $admin);
    $router->post('/admin/clientes', [AdminClienteController::class, 'crear'], $adminCsrf);
    $router->get('/admin/clientes/actividad-campanias', [AdminClienteController::class, 'actividadCampanias'], $admin);
    $router->get('/admin/clientes/{id}', [AdminClienteController::class, 'detalle'], $admin);
    $router->post('/admin/clientes/{id}/asignar', [AdminClienteController::class, 'asignarCampanias'], $adminCsrf);
    $router->post('/admin/clientes/{id}/editar', [AdminClienteController::class, 'actualizarDatos'], $adminCsrf);
    $router->post('/admin/clientes/{id}/usuario', [AdminClienteController::class, 'actualizarUsuario'], $adminCsrf);
    $router->post('/admin/clientes/{id}/password', [AdminClienteController::class, 'cambiarPassword'], $adminCsrf);
    $router->post('/admin/clientes/{id}/asignar-google-ads', [AdminClienteController::class, 'asignarGoogleAds'], $adminCsrf);
    $router->post('/admin/clientes/{id}/asignar-analytics', [AdminClienteController::class, 'asignarAnalytics'], $adminCsrf);
    $router->post('/admin/clientes/{id}/asignar-redes', [AdminClienteController::class, 'asignarRedes'], $adminCsrf);
    $router->post('/admin/clientes/{id}/asignar-tiktok', [AdminClienteController::class, 'asignarTiktok'], $adminCsrf);

    // Preview del dashboard del cliente desde sesión admin (mismos filtros y PDF que el cliente)
    $router->get('/admin/clientes/{id}/dashboard', [PreviewClienteController::class, 'dashboard'], $admin);
    $router->get('/admin/clientes/{id}/campanias/{cid}', [PreviewClienteController::class, 'detalleCampania'], $admin);
    $router->get('/admin/clientes/{id}/reporte/previa', [ReporteClienteController::class, 'previa'], $admin);
    $router->post('/admin/clientes/{id}/reporte.pdf', [ReporteClienteController::class, 'descargar'], $adminCsrf);
    $router->post('/admin/clientes/{id}/campanias/{cid}/reporte.pdf', [ReporteClienteController::class, 'descargarCampania'], $adminCsrf);

    // Preview de Google Ads / Analytics del cliente (mismo controlador que el cliente)
    $router->get('/admin/clientes/{id}/google-ads', [ReporteFuenteController::class, 'adsDashboard'], $admin);
    $router->get('/admin/clientes/{id}/google-ads/reporte', [ReporteFuenteController::class, 'adsPrevia'], $admin);
    $router->get('/admin/clientes/{id}/google-ads/campanias/{cid}', [ReporteFuenteController::class, 'adsCampania'], $admin);
    $router->post('/admin/clientes/{id}/google-ads/reporte.pdf', [ReporteFuenteController::class, 'adsPdf'], $adminCsrf);
    $router->get('/admin/clientes/{id}/analytics', [ReporteFuenteController::class, 'analyticsDashboard'], $admin);
    $router->get('/admin/clientes/{id}/analytics/reporte', [ReporteFuenteController::class, 'analyticsPrevia'], $admin);
    $router->post('/admin/clientes/{id}/analytics/reporte.pdf', [ReporteFuenteController::class, 'analyticsPdf'], $adminCsrf);
    $router->post('/admin/clientes/{id}/analytics/actualizar', [ReporteFuenteController::class, 'analyticsActualizar'], $adminCsrf);
    $router->post('/admin/clientes/{id}/analytics/revision', [ReporteFuenteController::class, 'revisionIniciar'], $adminCsrf);
    $router->post('/admin/clientes/{id}/analytics/revision/{rid}/velocidad', [ReporteFuenteController::class, 'revisionVelocidad'], $adminCsrf);
    $router->post('/admin/clientes/{id}/analytics/revision/{rid}/enlaces', [ReporteFuenteController::class, 'revisionEnlaces'], $adminCsrf);
    $router->post('/admin/clientes/{id}/analytics/revision/{rid}/finalizar', [ReporteFuenteController::class, 'revisionFinalizar'], $adminCsrf);
    $router->get('/admin/clientes/{id}/redes', [ReporteFuenteController::class, 'redesDashboard'], $admin);
    $router->get('/admin/clientes/{id}/redes/reporte', [ReporteFuenteController::class, 'redesPrevia'], $admin);
    $router->post('/admin/clientes/{id}/redes/reporte.pdf', [ReporteFuenteController::class, 'redesPdf'], $adminCsrf);
    $router->get('/admin/clientes/{id}/tiktok-ads', [ReporteFuenteController::class, 'tiktokDashboard'], $admin);
    $router->get('/admin/clientes/{id}/tiktok-ads/campanias/{cid}', [ReporteFuenteController::class, 'tiktokCampania'], $admin);
    $router->get('/admin/clientes/{id}/tiktok-ads/reporte', [ReporteFuenteController::class, 'tiktokPrevia'], $admin);
    $router->post('/admin/clientes/{id}/tiktok-ads/reporte.pdf', [ReporteFuenteController::class, 'tiktokPdf'], $adminCsrf);

    // Reporte combinado: campañas de varias fuentes elegidas por el cliente (mismo controlador que el cliente)
    $router->get('/admin/clientes/{id}/armar-reporte', [ReporteCombinadoController::class, 'mostrar'], $admin);
    $router->post('/admin/clientes/{id}/armar-reporte/reporte.pdf', [ReporteCombinadoController::class, 'pdf'], $adminCsrf);
    $router->get('/admin/clientes/{id}/armar-reporte/historial/{rid}.pdf', [ReporteCombinadoController::class, 'historialPdf'], $admin);

    // Comparativo de campañas del cliente (mismo controlador que el cliente)
    $router->get('/admin/clientes/{id}/comparar', [ComparativoController::class, 'mostrar'], $admin);
    $router->post('/admin/clientes/{id}/comparar/reporte.pdf', [ComparativoController::class, 'pdf'], $adminCsrf);

    // Permisos avanzados por cliente (anuncios + métricas; campañas se asignan en /admin/clientes/{id})
    $router->get('/admin/clientes/{id}/permisos', [PermisosController::class, 'mostrar'], $admin);
    $router->post('/admin/clientes/{id}/permisos/anuncios', [PermisosController::class, 'guardarAnuncios'], $adminCsrf);
    $router->post('/admin/clientes/{id}/permisos/anuncios-tiktok', [PermisosController::class, 'guardarAnunciosTiktok'], $adminCsrf);
    $router->post('/admin/clientes/{id}/permisos/metricas', [PermisosController::class, 'guardarMetricas'], $adminCsrf);

    // Plantillas PDF
    $router->get('/admin/plantillas', [PlantillaPdfController::class, 'listar'], $admin);
    $router->get('/admin/plantillas/nueva', [PlantillaPdfController::class, 'mostrarFormulario'], $admin);
    $router->post('/admin/plantillas', [PlantillaPdfController::class, 'guardar'], $adminCsrf);
    $router->get('/admin/plantillas/{id}/editar', [PlantillaPdfController::class, 'mostrarFormulario'], $admin);
    $router->post('/admin/plantillas/{id}', [PlantillaPdfController::class, 'guardar'], $adminCsrf);
    $router->post('/admin/plantillas/{id}/eliminar', [PlantillaPdfController::class, 'eliminar'], $adminCsrf);

    // Soporte: número de WhatsApp del botón flotante de los clientes
    $router->get('/admin/soporte', [SoporteController::class, 'mostrar'], $admin);
    $router->post('/admin/soporte', [SoporteController::class, 'guardar'], $adminCsrf);

    // Auditoría y operación
    $router->get('/admin/auditoria', [AuditoriaController::class, 'listar'], $admin);
    $router->get('/admin/importaciones', [ImportacionHistoricoController::class, 'listar'], $admin);
    $router->post('/admin/importaciones/{id}/borrar', [ImportacionHistoricoController::class, 'borrarDatos'], $adminCsrf);

    // 2FA admin
    $router->get('/admin/2fa', [DosFactorController::class, 'mostrar'], $admin);
    $router->post('/admin/2fa/iniciar', [DosFactorController::class, 'iniciar'], $adminCsrf);
    $router->post('/admin/2fa/confirmar', [DosFactorController::class, 'confirmar'], $adminCsrf);
    $router->post('/admin/2fa/deshabilitar', [DosFactorController::class, 'deshabilitar'], $adminCsrf);

    // CRUD de usuarios admin
    $router->get('/admin/usuarios', [UsuarioAdminController::class, 'listar'], $admin);
    $router->get('/admin/usuarios/nuevo', [UsuarioAdminController::class, 'mostrarNuevo'], $admin);
    $router->post('/admin/usuarios', [UsuarioAdminController::class, 'crear'], $adminCsrf);
    $router->post('/admin/usuarios/{id}/activar', [UsuarioAdminController::class, 'activar'], $adminCsrf);
    $router->post('/admin/usuarios/{id}/desactivar', [UsuarioAdminController::class, 'desactivar'], $adminCsrf);

    // --- Cliente ---
    $cliente = [ClienteMiddleware::class];
    $clienteCsrf = [ClienteMiddleware::class, CsrfMiddleware::class];

    $router->get('/cliente', [ClienteDashboardController::class, 'index'], $cliente);
    $router->get('/cliente/campanias/{id}', [ClienteCampaniaController::class, 'detalle'], $cliente);
    $router->get('/cliente/preferencias', [ClientePreferenciasController::class, 'mostrar'], $cliente);
    $router->post('/cliente/preferencias', [ClientePreferenciasController::class, 'guardar'], $clienteCsrf);
    $router->get('/cliente/reporte/previa', [ClienteReporteController::class, 'previa'], $cliente);
    $router->post('/cliente/reporte.pdf', [ClienteReporteController::class, 'descargar'], $clienteCsrf);
    $router->post('/cliente/campanias/{id}/reporte.pdf', [ClienteReporteController::class, 'descargarCampania'], $clienteCsrf);

    $router->get('/cliente/armar-reporte', [ReporteCombinadoController::class, 'mostrar'], $cliente);
    $router->post('/cliente/armar-reporte/reporte.pdf', [ReporteCombinadoController::class, 'pdf'], $clienteCsrf);
    $router->get('/cliente/armar-reporte/historial/{rid}.pdf', [ReporteCombinadoController::class, 'historialPdf'], $cliente);

    $router->get('/cliente/comparar', [ComparativoController::class, 'mostrar'], $cliente);
    $router->post('/cliente/comparar/reporte.pdf', [ComparativoController::class, 'pdf'], $clienteCsrf);

    $router->get('/cliente/google-ads', [ReporteFuenteController::class, 'adsDashboard'], $cliente);
    $router->get('/cliente/google-ads/reporte', [ReporteFuenteController::class, 'adsPrevia'], $cliente);
    $router->get('/cliente/google-ads/campanias/{cid}', [ReporteFuenteController::class, 'adsCampania'], $cliente);
    $router->post('/cliente/google-ads/reporte.pdf', [ReporteFuenteController::class, 'adsPdf'], $clienteCsrf);
    $router->get('/cliente/analytics', [ReporteFuenteController::class, 'analyticsDashboard'], $cliente);
    $router->get('/cliente/analytics/reporte', [ReporteFuenteController::class, 'analyticsPrevia'], $cliente);
    $router->post('/cliente/analytics/reporte.pdf', [ReporteFuenteController::class, 'analyticsPdf'], $clienteCsrf);
    $router->post('/cliente/analytics/actualizar', [ReporteFuenteController::class, 'analyticsActualizar'], $clienteCsrf);
    $router->post('/cliente/analytics/revision', [ReporteFuenteController::class, 'revisionIniciar'], $clienteCsrf);
    $router->post('/cliente/analytics/revision/{rid}/velocidad', [ReporteFuenteController::class, 'revisionVelocidad'], $clienteCsrf);
    $router->post('/cliente/analytics/revision/{rid}/enlaces', [ReporteFuenteController::class, 'revisionEnlaces'], $clienteCsrf);
    $router->post('/cliente/analytics/revision/{rid}/finalizar', [ReporteFuenteController::class, 'revisionFinalizar'], $clienteCsrf);
    $router->get('/cliente/redes', [ReporteFuenteController::class, 'redesDashboard'], $cliente);
    $router->get('/cliente/redes/reporte', [ReporteFuenteController::class, 'redesPrevia'], $cliente);
    $router->post('/cliente/redes/reporte.pdf', [ReporteFuenteController::class, 'redesPdf'], $clienteCsrf);
    $router->get('/cliente/tiktok-ads', [ReporteFuenteController::class, 'tiktokDashboard'], $cliente);
    $router->get('/cliente/tiktok-ads/campanias/{cid}', [ReporteFuenteController::class, 'tiktokCampania'], $cliente);
    $router->get('/cliente/tiktok-ads/reporte', [ReporteFuenteController::class, 'tiktokPrevia'], $cliente);
    $router->post('/cliente/tiktok-ads/reporte.pdf', [ReporteFuenteController::class, 'tiktokPdf'], $clienteCsrf);
};
