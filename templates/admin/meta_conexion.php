<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var list<array<string,mixed>> $conexiones Conexiones con Meta, con cuentas, paginas y dias_vencimiento. */
/** @var bool $oauth_disponible */
/** @var string $oauth_redirect_uri */
/** @var list<array<string,mixed>> $cuentas */
/** @var list<array<string,mixed>> $paginas */
/** @var string|null $error */
/** @var string|null $success */
$tiene_token = $conexiones !== [];
$fecha = static fn (?string $f): string => $f ? date('d/m/Y H:i', strtotime($f)) : '—';
$porVencer = array_values(array_filter($conexiones, static fn ($c) => $c['dias_vencimiento'] !== null && $c['dias_vencimiento'] <= 10));
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'meta']) ?>

<section class="shell__body">
    <h1>Conexiones de Meta</h1>

    <?php if ($error): ?>
        <div class="alert alert--error"><?= $view->e((string) $error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert--success"><?= $view->e((string) $success) ?></div>
    <?php endif; ?>

    <?php foreach ($porVencer as $c): ?>
        <div class="alert <?= $c['dias_vencimiento'] < 0 ? 'alert--error' : 'alert--warning' ?>">
            <?= $view->icono('alerta', 16) ?>
            <?php if ($c['dias_vencimiento'] < 0): ?>
                El acceso de <strong><?= $view->e((string) $c['nombre']) ?></strong> <strong>venció</strong>. Reconectalo para poder importar sus cuentas.
            <?php else: ?>
                El acceso de <strong><?= $view->e((string) $c['nombre']) ?></strong> vence en <strong><?= (int) $c['dias_vencimiento'] ?> día<?= $c['dias_vencimiento'] === 1 ? '' : 's' ?></strong>
                (el <?= $view->e(date('d/m/Y', strtotime((string) $c['expira_en']))) ?>). Reconectalo para renovarlo.
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <article class="card card--tabla">
        <div class="card__cabecera">
            <div>
                <h2>Usuarios de Facebook conectados <span class="contador"><?= count($conexiones) ?></span></h2>
                <p class="muted">Conectá todos los usuarios de Facebook (o tokens de System User) que tengan acceso a las cuentas publicitarias y páginas de los clientes. Cada cuenta y página se importa con la conexión que la encontró.</p>
            </div>
            <?php if ($oauth_disponible): ?>
                <a href="<?= $view->url('/admin/meta/oauth/iniciar') ?>" class="btn btn--primary" style="background:#1877F2;border-color:#1877F2">
                    <?= $tiene_token ? '+ Conectar otro usuario de Facebook' : 'Conectar con Facebook' ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($conexiones === []): ?>
            <p class="muted">Todavía no hay ninguna conexión con Meta.</p>
        <?php else: ?>
            <div class="tabla-scroll">
                <table class="table table--datos">
                    <thead><tr><th scope="col">Conexión</th><th scope="col" class="num">Cuentas publicitarias</th><th scope="col" class="num">Páginas</th><th scope="col">Acceso</th><th scope="col">Última sincronización</th><th scope="col">Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($conexiones as $c): ?>
                        <tr>
                            <td><?= $view->icono('check', 14) ?> <strong><?= $view->e((string) $c['nombre']) ?></strong><br><small class="muted">Conectada el <?= $view->e($fecha((string) $c['creado_en'])) ?></small></td>
                            <td class="num"><?= (int) $c['cuentas'] ?></td>
                            <td class="num"><?= (int) $c['paginas'] ?></td>
                            <td>
                                <?php if ($c['dias_vencimiento'] === null): ?>
                                    <small class="muted">No vence</small>
                                <?php elseif ($c['dias_vencimiento'] < 0): ?>
                                    <span class="badge badge--fallida">Vencido</span>
                                <?php else: ?>
                                    <small>Vence el <?= $view->e(date('d/m/Y', strtotime((string) $c['expira_en']))) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><small><?= $view->e($fecha($c['ultima_sincronizacion_en'] ?? null)) ?></small></td>
                            <td style="white-space:nowrap;display:flex;gap:0.25rem">
                                <form method="POST" action="<?= $view->url('/admin/meta/sincronizar') ?>">
                                    <?= $view->csrfField() ?>
                                    <input type="hidden" name="conexion_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn--secondary btn--sm">Sincronizar</button>
                                </form>
                                <form method="POST" action="<?= $view->url('/admin/meta/desconectar') ?>"
                                      onsubmit="return confirm('¿Desconectar <?= $view->e((string) $c['nombre']) ?>? Sus datos importados se conservan, pero sus cuentas y páginas no se podrán importar hasta que otra conexión con acceso las sincronice.');">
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
                <form method="POST" action="<?= $view->url('/admin/meta/sincronizar') ?>" style="margin-top:0.75rem">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn btn--secondary btn--sm">Sincronizar todas</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($oauth_disponible): ?>
            <p class="muted" style="font-size:0.85rem;margin-top:1rem">
                Facebook pide acceso de solo lectura a las campañas y a las analíticas de páginas e Instagram
                (<code>ads_read</code>, <code>business_management</code>, <code>pages_read_engagement</code>,
                <code>instagram_manage_insights</code>). Las estadísticas de páginas de Facebook necesitan además
                <code>read_insights</code> y <code>pages_read_user_content</code>, habilitados en la App de Meta. El acceso dura ~60 días; volver a conectar el mismo usuario lo renueva.
                Para conectar <strong>otro</strong> usuario, primero cerrá la sesión de Facebook en el navegador (o usá una ventana privada).
            </p>
        <?php else: ?>
            <div class="alert alert--warning" style="margin-top:1rem">
                Para habilitar el botón "Conectar con Facebook" hay que configurar la App de Meta:
                <ol style="margin:0.5rem 0 0 1.25rem">
                    <li>Creá una app tipo <strong>Empresa</strong> en <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">developers.facebook.com</a>.</li>
                    <li>Agregá el producto <strong>Inicio de sesión de Facebook para empresas</strong> y registrá este redirect URI:<br>
                        <code><?= $view->e($oauth_redirect_uri) ?></code></li>
                    <li>Copiá el App ID y el App Secret a las variables <code>META_APP_ID</code> y <code>META_APP_SECRET</code> del <code>.env</code> del servidor.</li>
                </ol>
                Mientras tanto podés usar un token de System User (abajo).
            </div>
        <?php endif; ?>

        <details>
            <summary class="muted" style="cursor:pointer">Avanzado: conectar con token de System User</summary>
            <p class="muted" style="margin-top:0.75rem;font-size:0.85rem">
                Alternativa técnica: generá un token de System User en el Business Manager
                (Configuración del negocio → Usuarios → Usuarios del sistema) con permisos
                <code>ads_read</code> y <code>business_management</code> (y para analíticas de páginas e Instagram:
                <code>pages_show_list</code>, <code>pages_read_engagement</code>,
                <code>read_insights</code>, <code>pages_read_user_content</code>,
                <code>instagram_basic</code>, <code>instagram_manage_insights</code>), y pegalo acá.
                Se suma como una conexión más y <strong>no vence</strong>. Pegar otro token del mismo System User lo reemplaza.
            </p>
            <form method="POST" action="<?= $view->url('/admin/meta/conectar') ?>" class="form-stack" style="margin-top:0.5rem">
                <?= $view->csrfField() ?>
                <label class="field">
                    <span class="field__label">Token de System User</span>
                    <textarea class="field__input" name="token" rows="3" placeholder="EAAB..."></textarea>
                </label>
                <button type="submit" class="btn">Validar y guardar</button>
            </form>
        </details>
    </article>

    <article class="card">
        <h2>Cuentas publicitarias sincronizadas (<?= count($cuentas) ?>)</h2>
        <?php if ($cuentas === []): ?>
            <p class="muted">Aún no se importaron cuentas. Conectá la cuenta arriba.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Meta Account ID</th>
                        <th>Conexión</th>
                        <th>Moneda</th>
                        <th>Estado</th>
                        <th>Última importación</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($cuentas as $c): ?>
                    <tr>
                        <td><?= $view->e((string) $c['nombre']) ?></td>
                        <td><code><?= $view->e((string) $c['meta_account_id']) ?></code></td>
                        <td><?= $c['conexion_nombre'] ? $view->e((string) $c['conexion_nombre']) : '<span class="muted">Sin conexión</span>' ?></td>
                        <td><?= $view->e((string) ($c['moneda'] ?? '—')) ?></td>
                        <td><?= $view->e((string) ($c['estado'] ?? '—')) ?></td>
                        <td><?= $view->e((string) ($c['ultima_sincronizacion_en'] ?? '—')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>
    <article class="card">
        <div class="header-row">
            <h2 style="margin:0">Páginas de Facebook e Instagram (<?= count($paginas) ?>)</h2>
            <?php if ($tiene_token): ?>
                <form method="POST" action="<?= $view->url('/admin/meta/redes/sincronizar') ?>">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn btn--secondary">Sincronizar páginas</button>
                </form>
            <?php endif; ?>
        </div>
        <p class="muted">Para analíticas orgánicas (seguidores, alcance, interacciones, publicaciones). Se importan desde
            <a href="<?= $view->url('/admin/importar') ?>">Importar</a> y se asignan a cada cliente desde su ficha.</p>
        <?php if ($paginas === []): ?>
            <p class="muted">Sin páginas sincronizadas. Si recién se agregaron los permisos de páginas e Instagram,
                reconectá con Facebook y volvé a sincronizar.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Página</th><th>Conexión</th><th>Categoría</th><th class="num">Seguidores</th><th>Instagram vinculado</th><th class="num">Seguidores IG</th></tr></thead>
                <tbody>
                <?php foreach ($paginas as $p): ?>
                    <tr>
                        <td><?= $view->e((string) $p['nombre']) ?></td>
                        <td><?= $p['conexion_nombre'] ? $view->e((string) $p['conexion_nombre']) : '<span class="muted">Sin conexión</span>' ?></td>
                        <td><?= $view->e((string) ($p['categoria'] ?? '—')) ?></td>
                        <td class="num"><?= $p['seguidores'] !== null ? number_format((int) $p['seguidores'], 0, ',', '.') : '—' ?></td>
                        <td><?= $p['ig_username'] !== null ? '@' . $view->e((string) $p['ig_username']) : '<span class="muted">—</span>' ?></td>
                        <td class="num"><?= $p['ig_seguidores'] !== null ? number_format((int) $p['ig_seguidores'], 0, ',', '.') : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>
</section>
