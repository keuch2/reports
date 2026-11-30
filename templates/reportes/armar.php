<?php
/**
 * "Armar reporte": elegir campañas de Meta, Google Ads y TikTok y propiedades
 * de Analytics para un período, ver el reporte combinado y exportarlo en PDF.
 * Datos de ReporteCombinadoService (mismas consultas que cada dashboard).
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array<string,mixed> $cliente
 * @var bool $es_admin
 * @var string $base
 * @var array<string,bool> $fuentes
 * @var array<string, list<array{id:int, nombre:string, detalle:string}>> $opciones
 * @var array<string, list<int>> $seleccion
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 * @var array<string,mixed>|null $reporte
 * @var string|null $error
 */

use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Services\ReporteCombinadoService;

$nombreMes = static fn (string $m): string => ucfirst(PeriodoReporte::MESES[(int) substr($m, 5, 2) - 1] ?? $m) . ' ' . substr($m, 0, 4);
$fmtNum = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$fmtMoneda = static fn ($v, string $mon): string => $v === null ? '—'
    : trim($mon . ' ' . number_format((float) $v, $mon === 'PYG' ? 0 : 2, ',', '.'));
$fmtResultados = static fn (array $rs): string => $rs === [] ? '—'
    : implode(' · ', array_map(static fn ($r) => number_format((float) $r['cantidad'], 0, ',', '.') . ' ' . $r['etiqueta'], $rs));
$hayOpciones = array_filter($opciones) !== [];
$paramsSeleccion = ReporteCombinadoService::parametros($seleccion);
?>
<?= $view->renderPartial('partials/encabezado_cliente', [
    'usuario' => $usuario, 'cliente' => $cliente, 'es_admin' => $es_admin,
    'seccion' => 'armar_reporte', 'descripcion' => 'Armar reporte',
]) ?>

<section class="shell__body">
    <?= $view->renderPartial('partials/pestanas_dashboard', ['es_admin' => $es_admin, 'cliente_id' => (int) $cliente['id'], 'fuentes' => $fuentes,
        'activa' => 'armar_reporte', 'periodo' => $periodo,
    ]) ?>

    <div class="page-header">
        <div class="page-header__texto">
            <span class="page-header__eyebrow">Reporte combinado</span>
            <h1>Armar reporte</h1>
            <p class="page-header__sub">Elegí campañas de distintas plataformas, propiedades de Analytics y páginas o cuentas de Facebook e Instagram, y un período. Vas a ver el reporte acá y lo podés exportar en PDF.</p>
        </div>
    </div>

    <?php if (!$hayOpciones): ?>
        <div class="empty-state">
            <h2>Todavía no hay campañas asignadas</h2>
            <p>Cuando el equipo de Mister Co. te asigne campañas o propiedades, vas a poder armar reportes acá.</p>
        </div>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert--error"><?= $view->e($error) ?></div><?php endif; ?>

        <form method="GET" action="<?= $view->url($base) ?>" class="card form-stack" data-armar-reporte>
            <input type="hidden" name="ver" value="1">
            <h2>1. Período</h2>
            <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end">
                <?php if ($meses_disponibles !== []): ?>
                    <label class="field" style="min-width:12rem">
                        <span class="field__label">Mes</span>
                        <select class="field__input" data-mes>
                            <option value="">Rango personalizado</option>
                            <?php foreach ($meses_disponibles as $m): ?>
                                <option value="<?= $view->e($m) ?>" <?= $m === $periodo->mes ? 'selected' : '' ?>><?= $view->e($nombreMes($m)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label class="field">
                    <span class="field__label">Desde</span>
                    <input class="field__input" type="date" name="desde" value="<?= $view->e($periodo->desde) ?>" data-fecha required>
                </label>
                <label class="field">
                    <span class="field__label">Hasta</span>
                    <input class="field__input" type="date" name="hasta" value="<?= $view->e($periodo->hasta) ?>" data-fecha required>
                </label>
            </div>

            <h2>2. Campañas y propiedades</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:1rem">
                <?php foreach (ReporteCombinadoService::FUENTES as $fuente => $nombre):
                    $lista = $opciones[$fuente] ?? [];
                    if ($lista === []) continue;
                    $elegidos = array_flip($seleccion[$fuente] ?? []);
                ?>
                    <fieldset class="fieldset" data-fuente-reporte>
                        <legend><?= $view->e($nombre) ?> <span class="muted" style="font-weight:normal">(<span data-contador><?= count($elegidos) ?></span> de <?= count($lista) ?>)</span></legend>
                        <?php if (count($lista) > 6): ?>
                            <input type="search" class="field__input field__input--compacto" placeholder="Buscar…" data-buscar aria-label="Buscar en <?= $view->e($nombre) ?>">
                        <?php endif; ?>
                        <div class="selector-campanias__lista" style="margin-top:0.5rem">
                            <?php foreach ($lista as $o): ?>
                                <label class="selector-campanias__item">
                                    <input type="checkbox" name="<?= $view->e($fuente) ?>[]" value="<?= (int) $o['id'] ?>" <?= isset($elegidos[(int) $o['id']]) ? 'checked' : '' ?>>
                                    <span><?= $view->e($o['nombre']) ?><?php if ($o['detalle'] !== ''): ?><small class="muted"><?= $view->e($o['detalle']) ?></small><?php endif; ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="selector-campanias__acciones" style="justify-content:flex-start">
                            <button type="button" class="btn btn--link btn--sm" data-marcar="1">Todas</button>
                            <button type="button" class="btn btn--link btn--sm" data-marcar="0">Ninguna</button>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <p><button type="submit" class="btn btn--primary"><?= $view->icono('resumen', 16) ?> Ver reporte</button></p>
        </form>
    <?php endif; ?>

    <?php if ($reporte !== null):
        $resumen = $reporte['resumen'];
        $secciones = $reporte['secciones'];
        $total = $resumen['total'];
        $mon = $resumen['moneda'];
    ?>
        <div class="page-header" id="reporte">
            <div class="page-header__texto">
                <span class="page-header__eyebrow">Reporte</span>
                <h2 style="margin:0"><?= $view->e($periodo->etiqueta()) ?></h2>
                <p class="page-header__sub"><?= (int) $reporte['cantidad_elegida'] ?> elemento<?= $reporte['cantidad_elegida'] === 1 ? '' : 's' ?> de <?= count($secciones) ?> fuente<?= count($secciones) === 1 ? '' : 's' ?></p>
            </div>
        </div>

        <?php if ($resumen['plataformas'] !== []): ?>
            <?php if ($total !== null): ?>
                <div class="kpi-grid">
                    <div class="kpi"><span class="kpi__label">Inversión total</span><span class="kpi__value"><?= $view->e($fmtMoneda($total['gasto'], $mon)) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Impresiones</span><span class="kpi__value"><?= $fmtNum($total['impresiones']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Clics</span><span class="kpi__value"><?= $fmtNum($total['clicks']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">CTR</span><span class="kpi__value"><?= $fmtPct($total['ctr']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">CPC promedio</span><span class="kpi__value"><?= $view->e($fmtMoneda($total['cpc'], $mon)) ?></span></div>
                </div>
            <?php else: ?>
                <div class="alert alert--warning">Las plataformas elegidas usan monedas distintas: los totales se muestran por plataforma.</div>
            <?php endif; ?>

            <section class="card card--tabla">
                <div class="card__cabecera"><h2>Por plataforma</h2></div>
                <div class="tabla-scroll">
                    <table class="table table--datos">
                        <thead><tr><th scope="col">Plataforma</th><th scope="col" class="num">Campañas</th><th scope="col" class="num">Inversión</th><th scope="col" class="num">Impresiones</th><th scope="col" class="num">Clics</th><th scope="col" class="num">CTR</th><th scope="col" class="num">CPC</th><th scope="col">Resultados</th></tr></thead>
                        <tbody>
                        <?php foreach ($resumen['plataformas'] as $p): ?>
                            <tr>
                                <td><strong><?= $view->e($p['nombre']) ?></strong></td>
                                <td class="num"><?= (int) $p['campanias'] ?></td>
                                <td class="num"><?= $view->e($fmtMoneda($p['gasto'], $p['moneda'])) ?></td>
                                <td class="num"><?= $fmtNum($p['impresiones']) ?></td>
                                <td class="num"><?= $fmtNum($p['clicks']) ?></td>
                                <td class="num"><?= $fmtPct($p['ctr']) ?></td>
                                <td class="num"><?= $view->e($fmtMoneda($p['cpc'], $p['moneda'])) ?></td>
                                <td><?= $view->e($fmtResultados($p['resultados'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <?php if (count($reporte['evolucion_inversion']) > 1 && $total !== null): ?>
                <section class="card grafico">
                    <div class="card__cabecera"><div><h2>Inversión diaria por plataforma</h2><p class="muted"><?= $view->e($mon) ?></p></div></div>
                    <div class="grafico__lienzo"><canvas id="grafico-combinado" role="img" aria-label="Inversión diaria por plataforma"></canvas></div>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php foreach (ReporteCombinadoService::PUBLICITARIAS as $fuente):
            if (!isset($secciones[$fuente])) continue;
            $s = $secciones[$fuente];
        ?>
            <section class="card card--tabla">
                <div class="card__cabecera"><h2><?= $view->e(ReporteCombinadoService::FUENTES[$fuente]) ?> <span class="contador"><?= count($s['campanias']) ?></span></h2></div>
                <?php if ($s['campanias'] === []): ?>
                    <p class="muted">Las campañas elegidas no tuvieron actividad en el período.</p>
                <?php else: ?>
                    <div class="tabla-scroll">
                        <table class="table table--datos">
                            <thead><tr><th scope="col">Campaña</th><th scope="col" class="num">Inversión</th><th scope="col" class="num">Impresiones</th><th scope="col" class="num">Clics</th><th scope="col" class="num">CTR</th><th scope="col" class="num">CPC</th><th scope="col">Resultados</th></tr></thead>
                            <tbody>
                            <?php foreach ($s['campanias'] as $c): ?>
                                <tr>
                                    <td><?= $view->e((string) $c['campania']) ?><br><small class="muted"><?= $view->e((string) ($c['cuenta_nombre'] ?? '')) ?></small></td>
                                    <td class="num"><?= $view->e($fmtMoneda($c['gasto'], $s['moneda'])) ?></td>
                                    <td class="num"><?= $fmtNum($c['impresiones']) ?></td>
                                    <td class="num"><?= $fmtNum($c['clicks']) ?></td>
                                    <td class="num"><?= $fmtPct($c['ctr']) ?></td>
                                    <td class="num"><?= $view->e($fmtMoneda($c['cpc'], $s['moneda'])) ?></td>
                                    <td><?= $view->e($fmtResultados($c['resultados'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <?php if (isset($secciones['analytics'])):
            $a = $secciones['analytics'];
            $t = $a['totales'];
        ?>
            <section class="card">
                <div class="card__cabecera"><h2>Google Analytics <span class="contador"><?= count($seleccion['analytics'] ?? []) ?></span></h2></div>
                <div class="kpi-grid">
                    <div class="kpi"><span class="kpi__label">Sesiones</span><span class="kpi__value"><?= $fmtNum($t['sesiones']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Usuarios</span><span class="kpi__value"><?= $fmtNum($t['usuarios']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Usuarios nuevos</span><span class="kpi__value"><?= $fmtNum($t['usuarios_nuevos']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Vistas de página</span><span class="kpi__value"><?= $fmtNum($t['vistas']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Eventos clave</span><span class="kpi__value"><?= $fmtNum($t['eventos_clave']) ?></span></div>
                    <div class="kpi"><span class="kpi__label">Tasa de interacción</span><span class="kpi__value"><?= $fmtPct($t['tasa_interaccion']) ?></span></div>
                </div>
                <?php if (count($a['propiedades']) > 1): ?>
                    <table class="table" style="margin-top:1rem">
                        <thead><tr><th>Propiedad</th><th class="num">Sesiones</th><th class="num">Usuarios</th><th class="num">Eventos clave</th></tr></thead>
                        <tbody>
                        <?php foreach ($a['propiedades'] as $p): ?>
                            <tr><td><?= $view->e((string) $p['propiedad']) ?></td><td class="num"><?= $fmtNum($p['sesiones']) ?></td><td class="num"><?= $fmtNum($p['usuarios']) ?></td><td class="num"><?= $fmtNum($p['eventos_clave']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <?php if ($a['canales'] !== []): ?>
                    <h3 style="margin-top:1rem">Sesiones por canal</h3>
                    <table class="table">
                        <thead><tr><th>Canal</th><th class="num">Sesiones</th><th class="num">Usuarios</th><th class="num">Eventos clave</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($a['canales'], 0, 8) as $c): ?>
                            <tr><td><?= $view->e(\MisterCo\Reports\Domain\EtiquetasGoogle::canal((string) $c['canal'])) ?></td><td class="num"><?= $fmtNum($c['sesiones']) ?></td><td class="num"><?= $fmtNum($c['usuarios']) ?></td><td class="num"><?= $fmtNum($c['eventos_clave']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php foreach (['facebook', 'instagram'] as $red):
            if (!isset($secciones[$red])) continue;
            $r = $secciones[$red];
            $t = $r['totales'];
        ?>
            <section class="card">
                <div class="card__cabecera"><h2><?= $view->e(ReporteCombinadoService::FUENTES[$red]) ?> <span class="contador"><?= count($seleccion[$red] ?? []) ?></span></h2></div>
                <div class="kpi-grid">
                    <?php if ($r['seguidores'] !== null): ?>
                        <div class="kpi"><span class="kpi__label">Seguidores</span><span class="kpi__value"><?= $fmtNum($r['seguidores']) ?></span></div>
                    <?php endif; ?>
                    <?php foreach (ReporteCombinadoService::KPIS_REDES[$red] as [$etiqueta, $columna]): ?>
                        <div class="kpi"><span class="kpi__label"><?= $view->e($etiqueta) ?></span><span class="kpi__value"><?= ($t[$columna] ?? null) === null ? '—' : $fmtNum($t[$columna]) ?></span></div>
                    <?php endforeach; ?>
                    <div class="kpi"><span class="kpi__label">Publicaciones</span><span class="kpi__value"><?= $fmtNum($r['cantidad_publicaciones']) ?></span></div>
                </div>
                <?php if (count($r['por_entidad']) > 1): ?>
                    <table class="table" style="margin-top:1rem">
                        <thead><tr><th><?= $red === 'facebook' ? 'Página' : 'Cuenta' ?></th><th class="num">Visualizaciones</th><th class="num">Interacciones</th><th class="num">Nuevos seguidores</th></tr></thead>
                        <tbody>
                        <?php foreach ($r['por_entidad'] as $e): ?>
                            <tr><td><?= $view->e((string) $e['entidad']) ?></td><td class="num"><?= ($e['visualizaciones'] ?? null) === null ? '—' : $fmtNum($e['visualizaciones']) ?></td><td class="num"><?= ($e['interacciones'] ?? null) === null ? '—' : $fmtNum($e['interacciones']) ?></td><td class="num"><?= ($e['nuevos_seguidores'] ?? null) === null ? '—' : $fmtNum($e['nuevos_seguidores']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <?php if ($r['publicaciones'] !== []): ?>
                    <h3 style="margin-top:1rem">Publicaciones con más interacciones</h3>
                    <table class="table">
                        <thead><tr><th>Publicación</th><th>Fecha</th><th class="num">Me gusta</th><th class="num">Comentarios</th><th class="num">Compartidos</th></tr></thead>
                        <tbody>
                        <?php foreach ($r['publicaciones'] as $p): ?>
                            <tr>
                                <td><?= $view->e(mb_strimwidth((string) ($p['texto'] ?? ''), 0, 90, '…') ?: '(sin texto)') ?><?php if (!empty($p['permalink'])): ?> <a href="<?= $view->e((string) $p['permalink']) ?>" target="_blank" rel="noopener noreferrer">Ver ↗</a><?php endif; ?><br><small class="muted"><?= $view->e((string) $p['cuenta']) ?></small></td>
                                <td><small><?= $view->e(substr((string) $p['publicado_en'], 0, 10)) ?></small></td>
                                <td class="num"><?= $fmtNum($p['me_gusta']) ?></td>
                                <td class="num"><?= $fmtNum($p['comentarios']) ?></td>
                                <td class="num"><?= $fmtNum($p['compartidos']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <section class="card">
            <h2>Exportar en PDF</h2>
            <form method="POST" action="<?= $view->url($base . '/reporte.pdf') ?>" class="form-stack">
                <?= $view->csrfField() ?>
                <input type="hidden" name="desde" value="<?= $view->e($periodo->desde) ?>">
                <input type="hidden" name="hasta" value="<?= $view->e($periodo->hasta) ?>">
                <?php foreach ($paramsSeleccion as $k => $v): ?>
                    <input type="hidden" name="<?= $view->e($k) ?>" value="<?= $view->e($v) ?>">
                <?php endforeach; ?>
                <label class="field">
                    <span class="field__label">Comentarios estratégicos (opcional)</span>
                    <textarea class="field__input" name="comentarios" rows="4" placeholder="Agregá contexto, logros del período, recomendaciones..."></textarea>
                </label>
                <label style="display:flex;gap:0.5rem;align-items:center;cursor:pointer">
                    <input type="checkbox" name="marca_de_agua" value="1">
                    <span>Marca de agua "CONFIDENCIAL" en el PDF</span>
                </label>
                <p><button type="submit" class="btn btn--primary"><?= $view->icono('descargar', 16) ?> Descargar PDF</button></p>
            </form>
        </section>
    <?php endif; ?>
</section>

<script>
(function () {
    var form = document.querySelector('[data-armar-reporte]');
    if (!form) return;
    // Elegir un mes completa las fechas; tocar una fecha pasa a "Rango personalizado".
    var mes = form.querySelector('[data-mes]');
    var fechas = form.querySelectorAll('[data-fecha]');
    if (mes) {
        mes.addEventListener('change', function () {
            if (mes.value === '') return;
            var p = mes.value.split('-');
            var ultimo = new Date(Number(p[0]), Number(p[1]), 0).getDate();
            fechas[0].value = mes.value + '-01';
            fechas[1].value = mes.value + '-' + String(ultimo).padStart(2, '0');
        });
        fechas.forEach(function (f) { f.addEventListener('input', function () { mes.value = ''; }); });
    }
    form.querySelectorAll('[data-fuente-reporte]').forEach(function (fs) {
        var checks = fs.querySelectorAll('input[type="checkbox"]');
        var contador = fs.querySelector('[data-contador]');
        var contar = function () { contador.textContent = Array.prototype.filter.call(checks, function (c) { return c.checked; }).length; };
        checks.forEach(function (c) { c.addEventListener('change', contar); });
        fs.querySelectorAll('[data-marcar]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                checks.forEach(function (c) { if (c.closest('label').style.display !== 'none') c.checked = btn.dataset.marcar === '1'; });
                contar();
            });
        });
        var buscar = fs.querySelector('[data-buscar]');
        if (buscar) {
            var norm = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
            buscar.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') ev.preventDefault(); });
            buscar.addEventListener('input', function () {
                var palabras = norm(buscar.value).split(/\s+/).filter(Boolean);
                checks.forEach(function (c) {
                    var label = c.closest('label');
                    var texto = norm(label.textContent);
                    label.style.display = palabras.every(function (p) { return texto.indexOf(p) !== -1; }) ? '' : 'none';
                });
            });
        }
    });
})();
</script>

<?php if ($reporte !== null && count($reporte['evolucion_inversion']) > 1 && $reporte['resumen']['total'] !== null): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
(function () {
    const datos = <?= json_encode($reporte['evolucion_inversion'], JSON_NUMERIC_CHECK) ?>;
    const series = <?= json_encode(array_values(array_filter(
        array_map(static fn ($f) => ['clave' => $f, 'nombre' => ReporteCombinadoService::FUENTES[$f]], ReporteCombinadoService::PUBLICITARIAS),
        static fn ($s) => isset($reporte['secciones'][$s['clave']])
    )), JSON_UNESCAPED_UNICODE) ?>;
    const colores = { meta: '#2128d6', google_ads: '#c93a86', tiktok: '#0b1f5e' };
    new Chart(document.getElementById('grafico-combinado'), {
        type: 'bar',
        data: {
            labels: datos.map(d => d.fecha),
            datasets: series.map(s => ({ label: s.nombre, data: datos.map(d => d[s.clave]), backgroundColor: colores[s.clave], stack: 'inversion' }))
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } }
        }
    });
})();
</script>
<?php endif; ?>
