<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var array<string,mixed> $cliente */
/** @var list<array<string,mixed>> $campanias_asignadas */
/** @var array<int,list<array<string,mixed>>> $anuncios_por_campania */
/** @var array<int,list<int>> $anuncios_ocultos */
/** @var list<array<string,mixed>> $tiktok_campanias */
/** @var array<int,list<array<string,mixed>>> $tiktok_anuncios */
/** @var array<int,list<int>> $tiktok_ocultos */
/** @var array<string,list<array<string,mixed>>> $catalogo */
/** @var list<string> $metricas_deshabilitadas */
/** @var string|null $success */
/** @var string|null $error */
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'clientes']) ?>

<section class="shell__body">
    <p><a href="<?= $view->url('/admin/clientes/' . ((int) $cliente['id'])) ?>">← Volver al cliente</a></p>
    <h1>Permisos avanzados · <?= $view->e((string) $cliente['nombre_comercial']) ?></h1>
    <p class="muted">La asignación de campañas se hace en la <a href="<?= $view->url('/admin/clientes/' . ((int) $cliente['id'])) ?>">página del cliente</a>. Acá refinás: ocultar anuncios puntuales y deshabilitar métricas.</p>

    <?php if ($error): ?><div class="alert alert--error"><?= $view->e((string) $error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert--success"><?= $view->e((string) $success) ?></div><?php endif; ?>

    <?php if ($campanias_asignadas === [] && $tiktok_campanias === []): ?>
        <div class="alert alert--warning">
            Este cliente no tiene campañas asignadas todavía.
            <a href="<?= $view->url('/admin/clientes/' . ((int) $cliente['id'])) ?>">Asigná campañas primero</a>.
        </div>
    <?php elseif ($campanias_asignadas !== []): ?>
        <h2>Anuncios ocultos por campaña</h2>
        <p class="muted">Marcá los anuncios que NO querés que el cliente vea dentro de cada campaña asignada (ej. creativos en testing).</p>

        <?php foreach ($campanias_asignadas as $cam): ?>
            <?php
            $cid = (int) $cam['id'];
            $anuncios = $anuncios_por_campania[$cid] ?? [];
            if ($anuncios === []) continue;
            $ocultosSet = array_flip($anuncios_ocultos[$cid] ?? []);
            ?>
            <article class="card" style="margin-top:1rem">
                <details <?= !empty($anuncios_ocultos[$cid]) ? 'open' : '' ?>>
                    <summary style="font-size:0.95rem;font-weight:600">
                        <?= $view->e((string) $cam['cuenta_nombre']) ?>
                        <span class="muted">›</span>
                        <?= $view->e((string) $cam['campania']) ?>
                        <span class="muted">(<?= count($anuncios) ?> anuncios)</span>
                        <?php if (!empty($anuncios_ocultos[$cid])): ?>
                            <span class="badge badge--fallida"><?= count($anuncios_ocultos[$cid]) ?> ocultos</span>
                        <?php endif; ?>
                    </summary>
                    <form method="POST" action="<?= $view->url('/admin/clientes/' . ((int) $cliente['id']) . '/permisos/anuncios') ?>" style="margin-top:1rem">
                        <?= $view->csrfField() ?>
                        <input type="hidden" name="campania_id" value="<?= $cid ?>">
                        <table class="table">
                            <thead><tr><th style="width:60px">Ocultar</th><th>Anuncio</th><th>Adset</th><th>Tipo</th><th>Estado</th></tr></thead>
                            <tbody>
                            <?php foreach ($anuncios as $a): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="ocultos[]" value="<?= (int) $a['id'] ?>"
                                               <?= isset($ocultosSet[(int) $a['id']]) ? 'checked' : '' ?>>
                                    </td>
                                    <td><?= $view->e((string) $a['nombre']) ?></td>
                                    <td><?= $view->e((string) $a['adset_nombre']) ?></td>
                                    <td><?= $view->e((string) ($a['tipo'] ?? '—')) ?></td>
                                    <td><?= $view->e((string) ($a['estado'] ?? '—')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div class="form-actions" style="margin-top:0.75rem">
                            <button type="submit" class="btn btn--primary">Guardar anuncios ocultos</button>
                        </div>
                    </form>
                </details>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($tiktok_campanias !== []): ?>
        <h2>Anuncios ocultos de TikTok Ads</h2>
        <p class="muted">Marcá los anuncios de TikTok que NO querés que el cliente vea (no cuentan en su dashboard ni en su PDF).</p>

        <?php foreach ($tiktok_campanias as $cam): ?>
            <?php
            $cid = (int) $cam['id'];
            $anuncios = $tiktok_anuncios[$cid] ?? [];
            if ($anuncios === []) continue;
            $ocultosSet = array_flip($tiktok_ocultos[$cid] ?? []);
            ?>
            <article class="card" style="margin-top:1rem">
                <details <?= !empty($tiktok_ocultos[$cid]) ? 'open' : '' ?>>
                    <summary style="font-size:0.95rem;font-weight:600">
                        <?= $view->e((string) $cam['cuenta_nombre']) ?>
                        <span class="muted">›</span>
                        <?= $view->e((string) $cam['campania']) ?>
                        <span class="muted">(<?= count($anuncios) ?> anuncios)</span>
                        <?php if (!empty($tiktok_ocultos[$cid])): ?>
                            <span class="badge badge--fallida"><?= count($tiktok_ocultos[$cid]) ?> ocultos</span>
                        <?php endif; ?>
                    </summary>
                    <form method="POST" action="<?= $view->url('/admin/clientes/' . ((int) $cliente['id']) . '/permisos/anuncios-tiktok') ?>" style="margin-top:1rem">
                        <?= $view->csrfField() ?>
                        <input type="hidden" name="campania_id" value="<?= $cid ?>">
                        <table class="table">
                            <thead><tr><th style="width:60px">Ocultar</th><th>Anuncio</th><th>Grupo de anuncios</th><th>Estado</th></tr></thead>
                            <tbody>
                            <?php foreach ($anuncios as $a): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="ocultos[]" value="<?= (int) $a['id'] ?>"
                                               <?= isset($ocultosSet[(int) $a['id']]) ? 'checked' : '' ?>>
                                    </td>
                                    <td><?= $view->e((string) $a['nombre']) ?></td>
                                    <td><?= $view->e((string) $a['grupo_nombre']) ?></td>
                                    <td><?= $view->e(\MisterCo\Reports\Domain\EtiquetasTiktok::estado($a['estado'])['texto']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div class="form-actions" style="margin-top:0.75rem">
                            <button type="submit" class="btn btn--primary">Guardar anuncios ocultos</button>
                        </div>
                    </form>
                </details>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

    <article class="card">
        <h2>Métricas habilitadas para este cliente</h2>
        <p class="muted">Marcá las que querés <strong>deshabilitar</strong>. Aplican a dashboard y PDFs.</p>
        <form method="POST" action="<?= $view->url('/admin/clientes/' . ((int) $cliente['id']) . '/permisos/metricas') ?>">
            <?= $view->csrfField() ?>

            <?php foreach ($catalogo as $categoria => $metricas): ?>
                <fieldset class="fieldset" style="margin-top:1rem">
                    <legend><?= $view->e(ucfirst($categoria)) ?></legend>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(260px, 1fr));gap:0.5rem">
                    <?php foreach ($metricas as $m): ?>
                        <label style="display:flex;gap:0.5rem;align-items:flex-start;cursor:pointer">
                            <input type="checkbox" name="deshabilitadas[]" value="<?= (int) $m['id'] ?>"
                                   <?= in_array((string) $m['codigo'], $metricas_deshabilitadas, true) ? 'checked' : '' ?>>
                            <span>
                                <strong><?= $view->e((string) $m['etiqueta']) ?></strong>
                                <?php if ($m['descripcion']): ?>
                                    <br><small class="muted"><?= $view->e((string) $m['descripcion']) ?></small>
                                <?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>

            <div class="form-actions" style="margin-top:1rem">
                <button type="submit" class="btn btn--primary">Guardar métricas deshabilitadas</button>
            </div>
        </form>
    </article>
</section>
