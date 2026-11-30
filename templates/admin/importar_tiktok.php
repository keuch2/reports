<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Core\Session $session */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var bool $tiene_token */
/** @var list<array<string,mixed>> $cuentas */
/** @var list<array<string,mixed>> $recientes */
/** @var string $rango_inicio_default */
/** @var string $rango_fin_default */

$fmtFecha = static fn (string $f): string => date('d/m/Y', strtotime($f));
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'importar']) ?>

<section class="shell__body">
    <?= $view->renderPartial('partials/importar_pestanas', ['activa' => 'tiktok']) ?>

    <article class="card">
        <h2>Nueva importación</h2>
        <?php if (!$tiene_token || $cuentas === []): ?>
            <p class="muted">Conectá TikTok y sincronizá las cuentas desde <a href="<?= $view->url('/admin/tiktok') ?>">Cuenta TikTok</a> para poder importar.</p>
        <?php else: ?>
            <form class="form-stack" id="importar-tiktok-form">
                <label class="field">
                    <span class="field__label">Cuenta publicitaria</span>
                    <select class="field__input" name="cuenta_id" required>
                        <?php foreach ($cuentas as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= $view->e((string) $c['nombre']) ?> · <?= $view->e((string) $c['advertiser_id']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="field-row">
                    <label class="field">
                        <span class="field__label">Desde</span>
                        <input class="field__input" type="date" name="rango_inicio" value="<?= $view->e($rango_inicio_default) ?>" required>
                    </label>
                    <label class="field">
                        <span class="field__label">Hasta</span>
                        <input class="field__input" type="date" name="rango_fin" value="<?= $view->e($rango_fin_default) ?>" required>
                    </label>
                </div>
                <p class="muted" style="font-size:0.85rem;margin:0">
                    Trae todas las campañas, grupos de anuncios y anuncios de la cuenta (con sus portadas) y las métricas
                    diarias por anuncio del rango, de a 30 días. Re-importar un rango reemplaza los datos de ese rango.
                    Después asigná las campañas a cada cliente desde su ficha.
                </p>
                <p><button type="submit" class="btn btn--primary">Importar TikTok Ads</button></p>
            </form>
        <?php endif; ?>
    </article>

    <article class="card">
        <h2>Importaciones recientes</h2>
        <?php if ($recientes === []): ?>
            <p class="muted">Todavía no hay importaciones de TikTok.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>#</th><th>Cuenta</th><th>Rango</th><th>Iniciada</th><th>Estado</th><th class="num">Entidades</th><th class="num">Filas</th></tr></thead>
                <tbody>
                <?php foreach ($recientes as $r):
                    $avisos = json_decode((string) ($r['avisos'] ?? ''), true);
                    $detalle = trim((string) ($r['error_mensaje'] ?? '') . "\n" . (is_array($avisos) ? implode("\n", $avisos) : ''));
                ?>
                    <tr>
                        <td>#<?= (int) $r['id'] ?></td>
                        <td><?= $view->e((string) $r['cuenta_nombre']) ?></td>
                        <td><?= $fmtFecha((string) $r['rango_inicio']) ?> → <?= $fmtFecha((string) $r['rango_fin']) ?></td>
                        <td><small><?= $view->e((string) $r['iniciado_en']) ?></small></td>
                        <td>
                            <span class="badge badge--<?= $view->e((string) $r['estado']) ?>"><?= $view->e(str_replace('_', ' ', (string) $r['estado'])) ?></span>
                            <?php if ($detalle !== ''): ?>
                                <details><summary><?= $r['estado'] === 'fallida' ? 'Ver error' : 'Ver avisos' ?></summary>
                                    <pre style="white-space:pre-wrap;font-size:0.78rem;margin:0.25rem 0"><?= $view->e($detalle) ?></pre>
                                </details>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= (int) $r['entidades_afectadas'] ?></td>
                        <td class="num"><?= (int) $r['filas_afectadas'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>
</section>

<?= $view->renderPartial('partials/progreso_importacion') ?>

<script>
(function () {
    // Importación por tramos: iniciar (estructura + portadas) → un tramo de
    // métricas por petición → finalizar. Ver RedesSocialesController.
    const form = document.getElementById('importar-tiktok-form');
    if (!form) return;
    const csrf = <?= json_encode($session->csrfToken()) ?>;
    const base = <?= json_encode($view->url('/admin/importar/tiktok')) ?>;
    const P = window.ProgresoImportacion;
    const esc = s => String(s).replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    const fecha = f => f.split('-').reverse().join('/');

    async function post(url, datos) {
        const cuerpo = new URLSearchParams({ _csrf: csrf, ...datos });
        let resp;
        try {
            resp = await fetch(url, { method: 'POST', body: cuerpo, headers: { 'Accept': 'application/json' } });
        } catch (e) {
            throw new Error('Se perdió la conexión con el servidor. Lo ya importado quedó guardado; volvé a importar el resto.');
        }
        const json = await resp.json().catch(() => null);
        if (!resp.ok || json === null || json.error) {
            throw new Error(json && json.error ? json.error : `El servidor respondió ${resp.status}. Lo ya importado quedó guardado.`);
        }
        return json;
    }

    form.addEventListener('submit', async ev => {
        ev.preventDefault();
        const datos = Object.fromEntries(new FormData(form));
        const select = form.elements.cuenta_id;
        const cuenta = select.options[select.selectedIndex].text.split(' · ')[0];
        P.mostrar({ titulo: 'Importando ' + cuenta, detalle: 'Campañas, anuncios y portadas…', alCerrar: () => location.reload() });
        try {
            const inicio = await post(base + '/iniciar', datos);
            const total = inicio.tramos.length + 1; // + estructura
            P.avance(1, total, `${inicio.campanias} campañas, ${inicio.grupos} grupos y ${inicio.anuncios} anuncios.`);
            for (let i = 0; i < inicio.tramos.length; i++) {
                const [d, h] = inicio.tramos[i];
                P.avance(i + 1, total, `Métricas del ${fecha(d)} al ${fecha(h)} (${i + 1} de ${inicio.tramos.length})`);
                await post(`${base}/${inicio.importacion_id}/tramo`, { desde: d, hasta: h });
            }
            const r = await post(`${base}/${inicio.importacion_id}/finalizar`, {});
            const avisos = r.avisos.length ? '<p><strong>Avisos:</strong></p><ul>' + r.avisos.map(a => '<li>' + esc(a) + '</li>').join('') + '</ul>' : '';
            P.terminar('Importación completada', `<p>Importación #${r.importacion_id}: <strong>${inicio.campanias}</strong> campañas, <strong>${inicio.anuncios}</strong> anuncios y <strong>${r.filas}</strong> filas diarias.</p>` + avisos);
        } catch (e) {
            P.error(e.message);
        }
    });
})();
</script>
