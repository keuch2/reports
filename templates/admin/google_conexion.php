<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var list<array<string,mixed>> $conexiones Cuentas de Google conectadas, con propiedades_ga4 y cuentas_ads. */
/** @var bool $ads_disponible */
/** @var bool $oauth_disponible */
/** @var string $oauth_redirect_uri */
/** @var list<array<string,mixed>> $cuentas_ads */
/** @var list<array<string,mixed>> $propiedades_ga4 */
/** @var list<array<string,mixed>> $sitios_search_console */
/** @var string|null $error */
/** @var string|null $success */
$tiene_token = $conexiones !== [];
$fecha = static fn (?string $f): string => $f ? date('d/m/Y H:i', strtotime($f)) : '—';
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'google']) ?>

<section class="shell__body">
    <h1>Google Ads y Google Analytics</h1>

    <?php if ($error): ?><div class="alert alert--error"><?= $view->e((string) $error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert--success"><?= $view->e((string) $success) ?></div><?php endif; ?>

    <article class="card card--tabla">
        <div class="card__cabecera">
            <div>
                <h2>Cuentas de Google conectadas <span class="contador"><?= count($conexiones) ?></span></h2>
                <p class="muted">Conectá todas las cuentas de Google que tengan acceso a propiedades de Analytics o cuentas de Google Ads. Cada propiedad se importa con la cuenta que la encontró.</p>
            </div>
            <?php if ($oauth_disponible): ?>
                <a href="<?= $view->url('/admin/google/oauth/iniciar') ?>" class="btn btn--primary">
                    <?= $tiene_token ? '+ Conectar otra cuenta de Google' : 'Conectar con Google' ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($conexiones === []): ?>
            <p class="muted">Todavía no hay ninguna cuenta de Google conectada.</p>
        <?php else: ?>
            <div class="tabla-scroll">
                <table class="table table--datos">
                    <thead><tr><th scope="col">Cuenta de Google</th><th scope="col" class="num">Propiedades GA4</th><th scope="col" class="num">Cuentas de Ads</th><th scope="col">Search Console</th><th scope="col">Última sincronización</th><th scope="col">Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($conexiones as $c): ?>
                        <tr>
                            <td><?= $view->icono('check', 14) ?> <strong><?= $view->e((string) $c['nombre']) ?></strong><br><small class="muted">Conectada el <?= $view->e($fecha((string) $c['creado_en'])) ?></small></td>
                            <td class="num"><?= (int) $c['propiedades_ga4'] ?></td>
                            <td class="num"><?= (int) $c['cuentas_ads'] ?></td>
                            <td><?php if ($c['search_console']): ?><?= (int) $c['sitios_sc'] ?> sitio<?= (int) $c['sitios_sc'] === 1 ? '' : 's' ?>
                                <?php else: ?><a href="<?= $view->url('/admin/google/oauth/iniciar') ?>" class="badge badge--fallida" title="Reconectá esta cuenta (eligiéndola en Google) para dar el permiso de Search Console">Reconectar</a><?php endif; ?></td>
                            <td><small><?= $view->e($fecha($c['ultima_sincronizacion_en'] ?? null)) ?></small></td>
                            <td style="white-space:nowrap;display:flex;gap:0.25rem">
                                <form method="POST" action="<?= $view->url('/admin/google/sincronizar') ?>">
                                    <?= $view->csrfField() ?>
                                    <input type="hidden" name="conexion_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn--secondary btn--sm">Sincronizar</button>
                                </form>
                                <form method="POST" action="<?= $view->url('/admin/google/desconectar') ?>"
                                      onsubmit="return confirm('¿Desconectar <?= $view->e((string) $c['nombre']) ?>? Sus datos importados se conservan, pero sus propiedades no se podrán importar hasta que otra cuenta con acceso las sincronice.');">
                                    <?= $view->csrfField() ?>
                                    <input type="hidden" name="conexion_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn--link btn--sm">Desconectar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($conexiones) > 1): ?>
                <form method="POST" action="<?= $view->url('/admin/google/sincronizar') ?>" style="margin-top:0.75rem">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn btn--secondary btn--sm">Sincronizar todas</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!$ads_disponible): ?>
            <div class="alert alert--warning" style="margin-top:1rem">
                Google Ads requiere un <strong>developer token</strong>: pedilo en la cuenta administradora (MCC) →
                Herramientas → Centro de API, y copialo a <code>GOOGLE_ADS_DEVELOPER_TOKEN</code> en el <code>.env</code>.
                Mientras tanto solo se sincroniza Google Analytics.
            </div>
        <?php endif; ?>

        <?php if ($oauth_disponible): ?>
            <p class="muted" style="font-size:0.85rem;margin-top:1rem">
                Al conectar, Google te deja elegir la cuenta y pide acceso de <strong>solo lectura</strong> a Google Ads y Google Analytics.
                Volver a conectar una cuenta que ya está en la lista solo renueva su acceso.
            </p>
        <?php else: ?>
            <div class="alert alert--warning" style="margin-top:1rem">
                Para habilitar el botón "Conectar con Google" hay que configurar un cliente OAuth:
                <ol style="margin:0.5rem 0 0 1.25rem">
                    <li>En <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a> habilitá <strong>Google Ads API</strong>, <strong>Google Analytics Admin API</strong> y <strong>Google Analytics Data API</strong>.</li>
                    <li>Configurá la pantalla de consentimiento OAuth (publicada: en modo "Prueba" el acceso vence a los 7 días).</li>
                    <li>Creá credenciales → ID de cliente OAuth → <strong>Aplicación web</strong> con este redirect URI:<br>
                        <code><?= $view->e($oauth_redirect_uri) ?></code></li>
                    <li>Copiá el Client ID y el Client Secret a <code>GOOGLE_CLIENT_ID</code> y <code>GOOGLE_CLIENT_SECRET</code> del <code>.env</code>.</li>
                </ol>
            </div>
        <?php endif; ?>
    </article>

    <?php if ($tiene_token && ($cuentas_ads !== [] || $propiedades_ga4 !== [])): ?>
        <p>
            <a href="<?= $view->url('/admin/importar/google') ?>" class="btn btn--primary">Importar datos de Google →</a>
        </p>
    <?php endif; ?>

    <article class="card">
        <h2>Cuentas de Google Ads (<?= count($cuentas_ads) ?>)</h2>
        <?php if ($cuentas_ads === []): ?>
            <p class="muted">Sin cuentas sincronizadas.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Nombre</th><th>Customer ID</th><th>Conexión</th><th>Moneda</th><th>Zona horaria</th><th>Última importación</th></tr></thead>
                <tbody>
                <?php foreach ($cuentas_ads as $c): ?>
                    <tr>
                        <td><?= $view->e((string) $c['nombre']) ?></td>
                        <td><code><?= $view->e((string) $c['customer_id']) ?></code></td>
                        <td><?= $c['conexion_nombre'] ? $view->e((string) $c['conexion_nombre']) : '<span class="muted">Sin conexión</span>' ?></td>
                        <td><?= $view->e((string) ($c['moneda'] ?? '—')) ?></td>
                        <td><?= $view->e((string) ($c['zona_horaria'] ?? '—')) ?></td>
                        <td><?= $view->e((string) ($c['ultima_sincronizacion_en'] ?? '—')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>

    <article class="card">
        <h2>Propiedades de Google Analytics (<?= count($propiedades_ga4) ?>)</h2>
        <?php if ($propiedades_ga4 === []): ?>
            <p class="muted">Sin propiedades sincronizadas.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Propiedad</th><th>Cuenta de Analytics</th><th>Property ID</th><th>Conexión</th><th>Moneda</th><th>Última importación</th></tr></thead>
                <tbody>
                <?php foreach ($propiedades_ga4 as $p): ?>
                    <tr>
                        <td><?= $view->e((string) $p['nombre']) ?></td>
                        <td><?= $view->e((string) ($p['cuenta_nombre'] ?? '—')) ?></td>
                        <td><code><?= $view->e((string) $p['property_id']) ?></code></td>
                        <td><?= $p['conexion_nombre'] ? $view->e((string) $p['conexion_nombre']) : '<span class="muted">Sin conexión</span>' ?></td>
                        <td><?= $view->e((string) ($p['moneda'] ?? '—')) ?></td>
                        <td><?= $view->e((string) ($p['ultima_sincronizacion_en'] ?? '—')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>
    <article class="card" id="search-console">
        <h2>Sitios de Search Console (<?= count($sitios_search_console) ?>)</h2>
        <p class="muted">Se usan en el bloque "Posicionamiento en Google" del informe web. Los <strong>términos de marca</strong> separan las búsquedas de la marca (ej. <code>automaq, cat, caterpillar</code>) de las genéricas de productos; sin términos se usa el nombre del dominio.</p>
        <?php if ($sitios_search_console === []): ?>
            <p class="muted">Sin sitios sincronizados. Las cuentas de Google tienen que reconectarse una vez para dar el permiso de Search Console y luego sincronizarse.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Sitio</th><th>Conexión</th><th>Términos de marca</th></tr></thead>
                <tbody>
                <?php foreach ($sitios_search_console as $s): ?>
                    <tr>
                        <td><code><?= $view->e((string) $s['site_url']) ?></code><br><small class="muted"><?= $view->e((string) ($s['permiso'] ?? '')) ?></small></td>
                        <td><?= $s['conexion_nombre'] ? $view->e((string) $s['conexion_nombre']) : '<span class="muted">Sin conexión</span>' ?></td>
                        <td>
                            <form method="POST" action="<?= $view->url('/admin/google/search-console/' . (int) $s['id'] . '/marca') ?>" style="display:flex;gap:0.5rem">
                                <?= $view->csrfField() ?>
                                <input class="field__input field__input--compacto" type="text" name="terminos_marca" value="<?= $view->e((string) ($s['terminos_marca'] ?? '')) ?>" placeholder="marca, otra marca" style="min-width:14rem">
                                <button type="submit" class="btn btn--secondary btn--sm">Guardar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>
</section>
