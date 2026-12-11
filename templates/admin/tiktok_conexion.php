<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var list<array<string,mixed>> $conexiones Conexiones con TikTok, con la cantidad de cuentas. */
/** @var bool $oauth_disponible */
/** @var string $oauth_redirect_uri */
/** @var list<array<string,mixed>> $cuentas */
/** @var string|null $error */
/** @var string|null $success */
$tiene_token = $conexiones !== [];
$fecha = static fn (?string $f): string => $f ? date('d/m/Y H:i', strtotime($f)) : '—';
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'tiktok']) ?>

<section class="shell__body">
    <h1>TikTok Ads</h1>

    <?php if ($error): ?><div class="alert alert--error"><?= $view->e((string) $error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert--success"><?= $view->e((string) $success) ?></div><?php endif; ?>

    <article class="card card--tabla">
        <div class="card__cabecera">
            <div>
                <h2>Usuarios de TikTok for Business conectados <span class="contador"><?= count($conexiones) ?></span></h2>
                <p class="muted">Conectá todos los usuarios de TikTok for Business que tengan acceso a las cuentas publicitarias de los clientes. Cada cuenta se importa con la conexión que la encontró.</p>
            </div>
            <?php if ($oauth_disponible): ?>
                <a href="<?= $view->url('/admin/tiktok/oauth/iniciar') ?>" class="btn btn--primary">
                    <?= $tiene_token ? '+ Conectar otro usuario de TikTok' : 'Conectar con TikTok' ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($conexiones === []): ?>
            <p class="muted">Todavía no hay ninguna cuenta de TikTok for Business conectada.</p>
        <?php else: ?>
            <div class="tabla-scroll">
                <table class="table table--datos">
                    <thead><tr><th scope="col">Conexión</th><th scope="col" class="num">Cuentas de Ads</th><th scope="col">Última sincronización</th><th scope="col">Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($conexiones as $c): ?>
                        <tr>
                            <td><?= $view->icono('check', 14) ?> <strong><?= $view->e((string) $c['nombre']) ?></strong><br><small class="muted">Conectada el <?= $view->e($fecha((string) $c['creado_en'])) ?></small></td>
                            <td class="num"><?= (int) $c['cuentas'] ?></td>
                            <td><small><?= $view->e($fecha($c['ultima_sincronizacion_en'] ?? null)) ?></small></td>
                            <td style="white-space:nowrap;display:flex;gap:0.25rem">
                                <form method="POST" action="<?= $view->url('/admin/tiktok/sincronizar') ?>">
                                    <?= $view->csrfField() ?>
                                    <input type="hidden" name="conexion_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn--secondary btn--sm">Sincronizar</button>
                                </form>
                                <form method="POST" action="<?= $view->url('/admin/tiktok/desconectar') ?>"
                                      onsubmit="return confirm('¿Desconectar <?= $view->e((string) $c['nombre']) ?>? Sus datos importados se conservan, pero sus cuentas no se podrán importar hasta que otra conexión con acceso las sincronice.');">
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
                <form method="POST" action="<?= $view->url('/admin/tiktok/sincronizar') ?>" style="margin-top:0.75rem">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn btn--secondary btn--sm">Sincronizar todas</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($oauth_disponible): ?>
            <p class="muted" style="font-size:0.85rem;margin-top:1rem">
                Se abrirá TikTok for Business para autorizar acceso de <strong>solo lectura</strong> a las cuentas publicitarias:
                elegí todas las cuentas de anuncios de los clientes. Volver a conectar el mismo usuario renueva su acceso;
                para conectar <strong>otro</strong>, primero cerrá la sesión de TikTok for Business en el navegador.
            </p>
        <?php else: ?>
            <div class="alert alert--warning" style="margin-top:1rem">
                Para habilitar el botón "Conectar con TikTok" hay que crear una app en TikTok for Business:
                <ol style="margin:0.5rem 0 0 1.25rem">
                    <li>En <a href="https://business-api.tiktok.com/portal/apps" target="_blank" rel="noopener">TikTok API for Business</a> registrate como desarrollador y creá una app (Marketing API).</li>
                    <li>Pedí los permisos de lectura: <strong>Ad Account Management</strong>, <strong>Ads Management</strong> (lectura), <strong>Reporting</strong> y <strong>Creative Management</strong> (para las portadas de los anuncios).</li>
                    <li>Registrá este Advertiser redirect URL:<br><code><?= $view->e($oauth_redirect_uri) ?></code></li>
                    <li>Cuando TikTok apruebe la app, copiá el App ID y el Secret a <code>TIKTOK_APP_ID</code> y <code>TIKTOK_APP_SECRET</code> del <code>.env</code>.</li>
                </ol>
            </div>
        <?php endif; ?>
    </article>

    <?php if ($tiene_token && $cuentas !== []): ?>
        <p>
            <a href="<?= $view->url('/admin/importar/tiktok') ?>" class="btn btn--primary">Importar datos de TikTok →</a>
        </p>
    <?php endif; ?>

    <article class="card">
        <h2>Cuentas de TikTok Ads (<?= count($cuentas) ?>)</h2>
        <?php if ($cuentas === []): ?>
            <p class="muted">Sin cuentas sincronizadas.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Nombre</th><th>Advertiser ID</th><th>Conexión</th><th>Moneda</th><th>Zona horaria</th><th>Última importación</th></tr></thead>
                <tbody>
                <?php foreach ($cuentas as $c): ?>
                    <tr>
                        <td><?= $view->e((string) $c['nombre']) ?></td>
                        <td><code><?= $view->e((string) $c['advertiser_id']) ?></code></td>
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
</section>
