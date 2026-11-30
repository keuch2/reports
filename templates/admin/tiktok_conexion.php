<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var bool $tiene_token */
/** @var bool $oauth_disponible */
/** @var string $oauth_redirect_uri */
/** @var list<array<string,mixed>> $cuentas */
/** @var string|null $error */
/** @var string|null $success */
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'tiktok']) ?>

<section class="shell__body">
    <h1>TikTok Ads</h1>

    <?php if ($error): ?><div class="alert alert--error"><?= $view->e((string) $error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert--success"><?= $view->e((string) $success) ?></div><?php endif; ?>

    <article class="card">
        <h2>Conexión</h2>

        <?php if ($tiene_token): ?>
            <p><?= $view->icono('check', 16) ?> TikTok for Business conectado.</p>
        <?php else: ?>
            <p class="muted">Todavía no hay ninguna cuenta de TikTok for Business conectada.</p>
        <?php endif; ?>

        <?php if ($oauth_disponible): ?>
            <p style="margin-top:1rem;display:flex;gap:0.5rem;flex-wrap:wrap">
                <a href="<?= $view->url('/admin/tiktok/oauth/iniciar') ?>" class="btn btn--primary">
                    <?= $tiene_token ? 'Reconectar con TikTok' : 'Conectar con TikTok' ?>
                </a>
            </p>
            <p class="muted" style="font-size:0.85rem">
                Se abrirá TikTok for Business para autorizar acceso de <strong>solo lectura</strong> a las cuentas publicitarias.
                Elegí todas las cuentas de anuncios de los clientes de la agencia.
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

        <?php if ($tiene_token): ?>
            <div style="display:flex;gap:0.5rem;margin-top:1rem">
                <form method="POST" action="<?= $view->url('/admin/tiktok/sincronizar') ?>">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn btn--secondary">Volver a sincronizar cuentas</button>
                </form>
                <form method="POST" action="<?= $view->url('/admin/tiktok/desconectar') ?>"
                      onsubmit="return confirm('¿Eliminar la conexión con TikTok? No podrás importar hasta reconectar.');">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn btn--danger">Desconectar</button>
                </form>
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
                <thead><tr><th>Nombre</th><th>Advertiser ID</th><th>Moneda</th><th>Zona horaria</th><th>Última importación</th></tr></thead>
                <tbody>
                <?php foreach ($cuentas as $c): ?>
                    <tr>
                        <td><?= $view->e((string) $c['nombre']) ?></td>
                        <td><code><?= $view->e((string) $c['advertiser_id']) ?></code></td>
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
