<?php
/**
 * Detalle de una campaña de Google Ads (cliente y vista previa del admin):
 * totales y evolución de la campaña, resultados por grupo de anuncios y por
 * anuncio. Datos de GoogleReporteService::datosCampaniaAds().
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array<string,mixed> $cliente
 * @var bool $es_admin
 * @var string $base
 * @var array<string,mixed> $campania
 * @var string $moneda
 * @var array<string,mixed> $totales
 * @var list<array<string,mixed>> $evolucion
 * @var list<array<string,mixed>> $grupos
 * @var list<array<string,mixed>> $anuncios
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 */

use MisterCo\Reports\Domain\EtiquetasGoogle;

$mon = $moneda;
$fmtMoneda = static fn ($v) => $mon === 'PYG'
    ? number_format((float) ceil((float) $v), 0, ',', '.')
    : number_format((float) $v, 2, ',', '.');
$fmtNum = static fn ($v) => number_format((float) $v, 0, ',', '.');
$fmtDec = static fn ($v) => number_format((float) $v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2, ',', '.');
$fmtPct = static fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$conMoneda = static fn ($v) => $v === null ? '—' : $mon . ' ' . $fmtMoneda($v);
$query = $periodo->query() !== '' ? '?' . $periodo->query() : '';

$anunciosPorGrupo = [];
foreach ($anuncios as $a) {
    $anunciosPorGrupo[(int) $a['grupo_id']][] = $a;
}
// Título visible de un anuncio: sus primeros títulos, su nombre o su tipo.
$tituloAnuncio = static function (array $a): string {
    if ($a['titulos'] !== []) {
        return implode(' | ', array_slice($a['titulos'], 0, 3));
    }

    return (string) ($a['nombre'] ?? '') !== '' ? (string) $a['nombre'] : 'Anuncio ' . EtiquetasGoogle::tipoAnuncio($a['tipo']);
};
?>
<?= $view->renderPartial('partials/encabezado_cliente', [
    'usuario' => $usuario, 'cliente' => $cliente, 'es_admin' => $es_admin,
    'seccion' => 'google_ads', 'descripcion' => 'Vista previa de Google Ads',
]) ?>

<section class="shell__body">
    <p><a href="<?= $view->e($view->url($base) . $query) ?>">← Volver a Google Ads</a></p>

    <div class="page-header">
        <div class="page-header__texto">
            <span class="page-header__eyebrow">Google Ads · <?= $view->e(EtiquetasGoogle::tipoCampania($campania['tipo_canal'])) ?></span>
            <h1><?= $view->e((string) $campania['campania']) ?></h1>
            <p class="page-header__sub">
                <?= $view->e($periodo->etiqueta()) ?> · <?= $view->e((string) $campania['cuenta_nombre']) ?>
                · <?= $view->e(EtiquetasGoogle::estadoCampania($campania['estado'])) ?>
            </p>
        </div>
    </div>

    <?php if ($meses_disponibles !== []): ?>
        <?= $view->renderPartial('partials/filtro_periodo', [
            'action' => $view->url($base . '/campanias/' . (int) $campania['id']),
            'periodo' => $periodo,
            'meses_disponibles' => $meses_disponibles,
        ]) ?>
    <?php endif; ?>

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
    </div>

    <?php if (count($evolucion) > 1): ?>
        <article class="card">
            <h2>Evolución diaria</h2>
            <div class="grafico__lienzo"><canvas id="grafico-google-campania" role="img" aria-label="Inversión y clics por día del período"></canvas></div>
        </article>
    <?php endif; ?>

    <section class="card card--tabla" aria-labelledby="titulo-grupos-google">
        <div class="card__cabecera">
            <h2 id="titulo-grupos-google">Grupos de anuncios <span class="contador"><?= count($grupos) ?></span></h2>
        </div>
        <?php if ($grupos === []): ?>
            <p class="muted">
                No hay grupos de anuncios con actividad en este período.
                <?php if ($campania['tipo_canal'] === 'PERFORMANCE_MAX'): ?>
                    Las campañas Performance Max no usan grupos de anuncios: sus resultados se ven en los totales de la campaña.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <div class="tabla-scroll">
                <table class="table table--datos">
                    <thead>
                        <tr>
                            <th scope="col">Grupo de anuncios</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="num">Inversión</th>
                            <th scope="col" class="num">Impresiones</th>
                            <th scope="col" class="num">Clics</th>
                            <th scope="col" class="num">CTR</th>
                            <th scope="col" class="num">CPC</th>
                            <th scope="col" class="num">Conversiones</th>
                            <th scope="col" class="num">Costo/conv.</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($grupos as $g): ?>
                        <tr>
                            <td><a href="#grupo-<?= (int) $g['grupo_id'] ?>"><?= $view->e((string) $g['grupo']) ?></a><br><small class="muted"><?= $view->e(EtiquetasGoogle::tipoGrupo($g['tipo'])) ?></small></td>
                            <td><?= $view->e(EtiquetasGoogle::estado($g['estado'])) ?></td>
                            <td class="num"><?= $view->e($conMoneda($g['gasto'])) ?></td>
                            <td class="num"><?= $fmtNum($g['impresiones']) ?></td>
                            <td class="num"><?= $fmtNum($g['clicks']) ?></td>
                            <td class="num"><?= $fmtPct($g['ctr']) ?></td>
                            <td class="num"><?= $view->e($conMoneda($g['cpc'])) ?></td>
                            <td class="num"><?= $g['conversiones'] > 0 ? $fmtDec($g['conversiones']) : '—' ?></td>
                            <td class="num"><?= $view->e($conMoneda($g['costo_por_conversion'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($grupos !== []): ?>
        <h2>Anuncios por grupo</h2>
        <?php foreach ($grupos as $g):
            $lista = $anunciosPorGrupo[(int) $g['grupo_id']] ?? [];
        ?>
            <section class="adset-block card card--tabla" id="grupo-<?= (int) $g['grupo_id'] ?>">
                <header class="adset-block__header">
                    <h3><?= $view->e((string) $g['grupo']) ?></h3>
                    <span class="muted"><?= count($lista) ?> anuncio<?= count($lista) === 1 ? '' : 's' ?> · <?= $view->e($conMoneda($g['gasto'])) ?></span>
                </header>
                <?php if ($lista === []): ?>
                    <p class="muted">Sin anuncios con actividad en el período.</p>
                <?php else: ?>
                    <div class="tabla-scroll">
                        <table class="table table--datos">
                            <thead>
                                <tr>
                                    <th scope="col">Anuncio</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col" class="num">Inversión</th>
                                    <th scope="col" class="num">Impresiones</th>
                                    <th scope="col" class="num">Clics</th>
                                    <th scope="col" class="num">CTR</th>
                                    <th scope="col" class="num">CPC</th>
                                    <th scope="col" class="num">Conversiones</th>
                                    <th scope="col" class="num">Costo/conv.</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($lista as $a): ?>
                                <tr>
                                    <td>
                                        <strong><?= $view->e($tituloAnuncio($a)) ?></strong>
                                        <?php if ($a['descripciones'] !== []): ?>
                                            <br><small class="muted"><?= $view->e(mb_strimwidth($a['descripciones'][0], 0, 140, '…')) ?></small>
                                        <?php endif; ?>
                                        <br><small class="muted">
                                            <?= $view->e(EtiquetasGoogle::tipoAnuncio($a['tipo'])) ?>
                                            <?php if (!empty($a['url_final'])): ?>
                                                · <a href="<?= $view->e((string) $a['url_final']) ?>" target="_blank" rel="noopener noreferrer"><?= $view->e((string) (parse_url((string) $a['url_final'], PHP_URL_HOST) ?: $a['url_final'])) ?> ↗</a>
                                            <?php endif; ?>
                                        </small>
                                    </td>
                                    <td><?= $view->e(EtiquetasGoogle::estado($a['estado'])) ?></td>
                                    <td class="num"><?= $view->e($conMoneda($a['gasto'])) ?></td>
                                    <td class="num"><?= $fmtNum($a['impresiones']) ?></td>
                                    <td class="num"><?= $fmtNum($a['clicks']) ?></td>
                                    <td class="num"><?= $fmtPct($a['ctr']) ?></td>
                                    <td class="num"><?= $view->e($conMoneda($a['cpc'])) ?></td>
                                    <td class="num"><?= $a['conversiones'] > 0 ? $fmtDec($a['conversiones']) : '—' ?></td>
                                    <td class="num"><?= $view->e($conMoneda($a['costo_por_conversion'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php if (count($evolucion) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    (function () {
        const evolucion = <?= json_encode($evolucion, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
        new Chart(document.getElementById('grafico-google-campania'), {
            type: 'line',
            data: {
                labels: evolucion.map(e => e.fecha),
                datasets: [
                    { label: <?= json_encode('Inversión (' . $mon . ')') ?>, data: evolucion.map(e => e.gasto), borderColor: '#2128d6', backgroundColor: 'rgba(33,40,214,0.08)', tension: 0.3, yAxisID: 'y1', fill: true },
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
    })();
</script>
<?php endif; ?>
