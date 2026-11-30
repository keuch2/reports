<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var array<string,mixed> $cliente */
/** @var bool $es_admin */
/** @var string $base */
/** @var int $campanias_asignadas_count */
/** @var string $moneda */
/** @var \MisterCo\Reports\Domain\PeriodoReporte $periodo */
/** @var list<string> $meses_disponibles */
/** @var array<string,mixed> $totales */
/** @var list<array<string,mixed>> $campanias */
/** @var list<array<string,mixed>> $evolucion */
/** @var \MisterCo\Reports\Domain\SeleccionCampanias $seleccion */
/** @var list<array{id:int, nombre:string, detalle:string}> $campanias_opciones */

use MisterCo\Reports\Domain\EtiquetasGoogle;

$mon = $moneda;
$fmtMoneda = static fn ($v) => $mon === 'PYG'
    ? number_format((float) ceil((float) $v), 0, ',', '.')
    : number_format((float) $v, 2, ',', '.');
$fmtNum = static fn ($v) => number_format((float) $v, 0, ',', '.');
$fmtDec = static fn ($v) => number_format((float) $v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2, ',', '.');
$fmtPct = static fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$conMoneda = static fn ($v) => $v === null ? '—' : $mon . ' ' . $fmtMoneda($v);
$hayValor = (float) ($totales['valor_conversiones'] ?? 0) > 0;
?>
<?= $view->renderPartial('partials/encabezado_cliente', [
    'usuario' => $usuario, 'cliente' => $cliente, 'es_admin' => $es_admin,
    'seccion' => 'google_ads', 'descripcion' => 'Vista previa de Google Ads',
]) ?>

<section class="shell__body">
    <?= $view->renderPartial('partials/pestanas_dashboard', ['es_admin' => $es_admin, 'cliente_id' => (int) $cliente['id'], 'fuentes' => $fuentes,
        'activa' => 'google_ads', 'periodo' => $periodo ?? null,
    ]) ?>
    <div class="header-row">
        <div>
            <h1>Google Ads</h1>
            <p class="muted">
                <?php if ($seleccion->esTodas()): ?>
                    <?= $campanias_asignadas_count ?> campaña<?= $campanias_asignadas_count === 1 ? '' : 's' ?> asignada<?= $campanias_asignadas_count === 1 ? '' : 's' ?>
                <?php else: ?>
                    <?= count($seleccion->ids) ?> de <?= count($campanias_opciones) ?> campañas seleccionadas
                <?php endif; ?>
            </p>
        </div>
    </div>

    <?php if ($meses_disponibles === []): ?>
        <p class="muted">Aún no hay datos importados para las campañas de Google Ads.</p>
    <?php else: ?>
        <?= $view->renderPartial('partials/filtro_periodo', [
            'action' => $view->url($base),
            'periodo' => $periodo,
            'meses_disponibles' => $meses_disponibles,
            'exportar' => ['metodo' => 'get', 'url' => $view->url($base . '/reporte')],
            'seleccion' => $seleccion,
            'campanias_opciones' => $campanias_opciones,
        ]) ?>

        <div class="kpi-grid">
            <div class="kpi"><span class="kpi__label">Inversión</span><span class="kpi__value"><?= $view->e($conMoneda($totales['gasto'])) ?></span></div>
            <div class="kpi"><span class="kpi__label">Impresiones</span><span class="kpi__value"><?= $fmtNum($totales['impresiones']) ?></span></div>
            <div class="kpi"><span class="kpi__label">Clics</span><span class="kpi__value"><?= $fmtNum($totales['clicks']) ?></span></div>
            <div class="kpi"><span class="kpi__label">CTR</span><span class="kpi__value"><?= $fmtPct($totales['ctr']) ?></span></div>
            <div class="kpi"><span class="kpi__label">CPC promedio</span><span class="kpi__value"><?= $view->e($conMoneda($totales['cpc'])) ?></span></div>
            <div class="kpi kpi--resultado">
                <span class="kpi__label">Conversiones</span>
                <span class="kpi__value"><?= $fmtDec($totales['conversiones']) ?></span>
                <?php if ($totales['costo_por_conversion'] !== null): ?>
                    <span class="kpi__sub muted"><?= $view->e($conMoneda($totales['costo_por_conversion'])) ?> por conversión</span>
                <?php endif; ?>
            </div>
            <?php if ($hayValor): ?>
                <div class="kpi"><span class="kpi__label">Valor de conversiones</span><span class="kpi__value"><?= $view->e($conMoneda($totales['valor_conversiones'])) ?></span></div>
            <?php endif; ?>
        </div>

        <?php if ($evolucion !== []): ?>
            <article class="card">
                <h2>Evolución diaria</h2>
                <div class="grafico__lienzo"><canvas id="grafico-google-ads"></canvas></div>
            </article>
        <?php endif; ?>

        <article class="card">
            <h2>Campañas (<?= count($campanias) ?>)</h2>
            <p class="muted">Entrá a cada campaña para ver sus grupos de anuncios y anuncios.</p>
            <?php if ($campanias === []): ?>
                <p class="muted">No hay datos para el rango <?= $view->e($periodo->desde) ?> → <?= $view->e($periodo->hasta) ?>.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Campaña</th>
                            <th>Tipo</th>
                            <th>Estado</th>
                            <th class="num">Inversión</th>
                            <th class="num">Impresiones</th>
                            <th class="num">Clics</th>
                            <th class="num">CTR</th>
                            <th class="num">CPC</th>
                            <th class="num">Conversiones</th>
                            <th class="num">Costo/conv.</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($campanias as $c): ?>
                        <tr>
                            <td>
                                <a href="<?= $view->e($view->url($base . '/campanias/' . (int) $c['campania_id']) . ($periodo->query() !== '' ? '?' . $periodo->query() : '')) ?>"><?= $view->e((string) $c['campania']) ?></a>
                                <br><small class="muted"><?= $view->e((string) $c['cuenta_nombre']) ?></small>
                            </td>
                            <td><?= $view->e(EtiquetasGoogle::tipoCampania($c['tipo_canal'])) ?></td>
                            <td><?= $view->e(EtiquetasGoogle::estadoCampania($c['estado'])) ?></td>
                            <td class="num"><?= $view->e($conMoneda($c['gasto'])) ?></td>
                            <td class="num"><?= $fmtNum($c['impresiones']) ?></td>
                            <td class="num"><?= $fmtNum($c['clicks']) ?></td>
                            <td class="num"><?= $fmtPct($c['ctr']) ?></td>
                            <td class="num"><?= $view->e($conMoneda($c['cpc'])) ?></td>
                            <td class="num"><?= $c['conversiones'] > 0 ? $fmtDec($c['conversiones']) : '—' ?></td>
                            <td class="num"><?= $view->e($conMoneda($c['costo_por_conversion'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </article>

        <?= $view->renderPartial('partials/costos_campania', ['totales' => $totales, 'mon' => $mon]) ?>
    <?php endif; ?>
</section>

<?php if ($evolucion !== []): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    const evolucion = <?= json_encode($evolucion, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
    new Chart(document.getElementById('grafico-google-ads'), {
        type: 'line',
        data: {
            labels: evolucion.map(e => e.fecha),
            datasets: [
                { label: 'Inversión (<?= $view->e($mon) ?>)', data: evolucion.map(e => e.gasto), borderColor: '#2128d6', backgroundColor: 'rgba(33,40,214,0.08)', tension: 0.3, yAxisID: 'y1', fill: true },
                { label: 'Clics', data: evolucion.map(e => e.clicks), borderColor: '#c93a86', backgroundColor: 'rgba(201,58,134,0.08)', tension: 0.3, yAxisID: 'y2', fill: true }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            locale: 'es-PY',
            interaction: { mode: 'index', intersect: false },
            scales: {
                y1: { position: 'left', title: { display: true, text: 'Inversión' }, beginAtZero: true },
                y2: { position: 'right', title: { display: true, text: 'Clics' }, grid: { drawOnChartArea: false }, beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });
</script>
<?php endif; ?>
