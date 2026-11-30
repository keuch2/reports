<?php
/**
 * Dashboard de TikTok Ads de un cliente (cliente y vista previa del admin).
 * Datos de TiktokReporteService::datos(): mismos números que el PDF.
 *
 * Orden de lectura, como el resumen de Meta: resultados → evolución diaria →
 * entrega y costos → video → interacción → campañas → anuncios destacados → costos.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array<string,mixed> $cliente
 * @var bool $es_admin
 * @var string $base
 * @var array<string,bool> $fuentes
 * @var int $campanias_asignadas_count
 * @var string $moneda
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 * @var array<string,mixed> $totales
 * @var array<string,mixed> $totales_anterior
 * @var array<string,array<string,mixed>> $resultados
 * @var array<string,array<string,mixed>> $resultados_anterior
 * @var list<array<string,mixed>> $campanias
 * @var list<array<string,mixed>> $evolucion
 * @var list<array<string,mixed>> $anuncios_destacados
 * @var \MisterCo\Reports\Domain\SeleccionCampanias $seleccion
 * @var list<array{id:int, nombre:string, detalle:string}> $campanias_opciones
 */

use MisterCo\Reports\Domain\EtiquetasTiktok;
use MisterCo\Reports\Domain\Tendencia;

require __DIR__ . '/_formato.php';

$query = $periodo->query() !== '' ? '?' . $periodo->query() : '';
?>
<?= $view->renderPartial('partials/encabezado_cliente', [
    'usuario' => $usuario, 'cliente' => $cliente, 'es_admin' => $es_admin,
    'seccion' => 'tiktok', 'descripcion' => 'Vista previa de TikTok Ads',
]) ?>

<section class="shell__body">
    <?= $view->renderPartial('partials/pestanas_dashboard', ['es_admin' => $es_admin, 'cliente_id' => (int) $cliente['id'], 'fuentes' => $fuentes,
        'activa' => 'tiktok', 'periodo' => $periodo,
    ]) ?>

    <div class="page-header">
        <div class="page-header__texto">
            <span class="page-header__eyebrow">TikTok Ads</span>
            <h1><?= $es_admin ? $view->e((string) $cliente['nombre_comercial']) : 'Tus campañas en TikTok' ?></h1>
            <p class="page-header__sub"><?= $view->e($periodo->etiqueta()) ?> ·
                <?php if ($seleccion->esTodas()): ?>
                    <?= $campanias_asignadas_count ?> campaña<?= $campanias_asignadas_count === 1 ? '' : 's' ?> asignada<?= $campanias_asignadas_count === 1 ? '' : 's' ?>
                <?php else: ?>
                    <?= count($seleccion->ids) ?> de <?= count($campanias_opciones) ?> campañas seleccionadas
                <?php endif; ?>
            </p>
        </div>
    </div>

    <?php if ($meses_disponibles === []): ?>
        <div class="empty-state">
            <img class="empty-state__ilustracion" src="<?= $view->url('/img/icono-mister.png') ?>" alt="" width="72" height="72">
            <h2>Todavía no hay datos de tus campañas de TikTok</h2>
            <p>Cuando el equipo de Mister Co. importe las métricas de TikTok Ads, vas a ver acá los resultados del mes.</p>
        </div>
    <?php else: ?>
        <?= $view->renderPartial('partials/filtro_periodo', [
            'action' => $view->url($base),
            'periodo' => $periodo,
            'meses_disponibles' => $meses_disponibles,
            'exportar' => ['metodo' => 'get', 'url' => $view->url($base . '/reporte')],
            'seleccion' => $seleccion,
            'campanias_opciones' => $campanias_opciones,
        ]) ?>

        <?php if ($resultados !== []): ?>
            <section class="resultados" aria-label="Resultados">
                <?php foreach ($resultados as $tipo => $r):
                    $previo = $resultados_anterior[$tipo] ?? null;
                    $puntos = Tendencia::sparkline(array_map(static fn ($e) => (float) ($e[$tipo] ?? 0), $evolucion));
                ?>
                    <article class="resultado resultado--<?= $view->e($claseResultado[$tipo] ?? 'otro') ?>">
                        <div class="resultado__cabecera">
                            <span class="resultado__icono"><?= $view->icono($iconoResultado[$tipo] ?? 'check', 20) ?></span>
                            <h2 class="resultado__titulo"><?= $view->e($r['plural']) ?></h2>
                            <?= $delta(Tendencia::variacion($r['cantidad'], $previo['cantidad'] ?? null, true)) ?>
                        </div>
                        <div class="resultado__cuerpo">
                            <div>
                                <p class="resultado__valor"><?= $fmtNum($r['cantidad']) ?></p>
                                <?php if ($r['costo'] !== null): ?>
                                    <p class="resultado__costo">
                                        <?= $view->e($fmtMoneda($r['costo'])) ?> por <?= $view->e($r['singular']) ?>
                                        <?= $delta(Tendencia::variacion($r['costo'], $previo['costo'] ?? null, false)) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <?php if ($puntos !== ''): ?>
                                <svg class="sparkline" viewBox="0 0 120 36" preserveAspectRatio="none" aria-hidden="true">
                                    <polyline points="<?= $view->e($puntos) ?>"/>
                                </svg>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if (count($evolucion) > 1): ?>
            <section class="card grafico" aria-labelledby="titulo-evolucion-tiktok">
                <div class="card__cabecera">
                    <div>
                        <h2 id="titulo-evolucion-tiktok">Evolución diaria</h2>
                        <p class="muted">Inversión y <?= $view->e(mb_strtolower($serieGrafico['etiqueta'])) ?> por día</p>
                    </div>
                </div>
                <div class="grafico__lienzo"><canvas id="grafico-tiktok" role="img"
                    aria-label="Inversión y <?= $view->e(mb_strtolower($serieGrafico['etiqueta'])) ?> por día del período"></canvas></div>
            </section>
        <?php endif; ?>

        <?php foreach ($bloquesIndicadores as $tituloBloque => $indicadores): ?>
            <h2><?= $view->e($tituloBloque) ?></h2>
            <section class="indicadores" aria-label="<?= $view->e($tituloBloque) ?>">
                <?php foreach ($indicadores as [$etiqueta, $clave, $formato, $subirEsBueno]):
                    $valor = $totales[$clave] ?? null;
                ?>
                    <div class="indicador">
                        <span class="indicador__label"><?= $view->e($etiqueta) ?></span>
                        <span class="indicador__valor"><?= $view->e($valor === null ? '—' : $formato($valor)) ?></span>
                        <?= $delta(Tendencia::variacion($valor, $totales_anterior[$clave] ?? null, $subirEsBueno)) ?>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>

        <section class="card card--tabla" aria-labelledby="titulo-campanias-tiktok">
            <div class="card__cabecera">
                <h2 id="titulo-campanias-tiktok">Campañas <span class="contador"><?= count($campanias) ?></span></h2>
            </div>
            <?php if ($campanias === []): ?>
                <p class="muted">No hay datos de campañas entre el <?= $view->e($periodo->desde) ?> y el <?= $view->e($periodo->hasta) ?>.</p>
            <?php else: ?>
                <div class="tabla-scroll">
                    <table class="table table--datos">
                        <thead>
                            <tr>
                                <th scope="col">Campaña</th>
                                <th scope="col">Estado</th>
                                <th scope="col" class="col-gasto">Inversión</th>
                                <th scope="col" class="num">Resultados</th>
                                <th scope="col" class="num">Costo por resultado</th>
                                <th scope="col" class="num">Impresiones</th>
                                <th scope="col" class="num">CTR</th>
                                <th scope="col" class="num">Reproducciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($campanias as $c):
                            $estado = EtiquetasTiktok::estado($c['estado']);
                            $pct = $gastoTotal > 0 ? (float) $c['gasto'] / $gastoTotal * 100 : 0;
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= $view->e($view->url($base . '/campanias/' . (int) $c['campania_id']) . $query) ?>"><?= $view->e((string) $c['campania']) ?></a>
                                    <br><small class="muted"><?= $view->e(EtiquetasTiktok::objetivo($c['objetivo'])) ?></small>
                                </td>
                                <td><span class="estado <?= $estado['clase'] ?>"><?= $view->e($estado['texto']) ?></span></td>
                                <td class="col-gasto">
                                    <div class="participacion">
                                        <span class="participacion__monto"><?= $view->e($fmtMoneda($c['gasto'])) ?></span>
                                        <span class="participacion__pct"><?= number_format($pct, 0, ',', '.') ?>%</span>
                                    </div>
                                    <div class="barra" aria-hidden="true"><span style="width: <?= number_format(min(100, $pct), 1, '.', '') ?>%"></span></div>
                                </td>
                                <td class="num"><?= $c['resultado']['cantidad'] > 0 ? $fmtNum($c['resultado']['cantidad']) . ' <small class="muted">' . $view->e(mb_strtolower($c['resultado']['plural'])) . '</small>' : '—' ?></td>
                                <td class="num"><?= $view->e($c['resultado']['costo'] !== null ? $fmtMoneda($c['resultado']['costo']) : '—') ?></td>
                                <td class="num"><?= $fmtNum($c['impresiones']) ?></td>
                                <td class="num"><?= $fmtPct($c['ctr']) ?></td>
                                <td class="num"><?= $fmtNum($c['reproducciones']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($anuncios_destacados !== []): ?>
            <section class="card" aria-labelledby="titulo-anuncios-tiktok">
                <div class="card__cabecera">
                    <div>
                        <h2 id="titulo-anuncios-tiktok">Anuncios con más inversión</h2>
                        <p class="muted">Entrá a cada campaña para ver todos sus anuncios.</p>
                    </div>
                </div>
                <div class="publicaciones">
                    <?php foreach ($anuncios_destacados as $a):
                        $imagen = $view->urlImagen($a['imagen_local'] ?? null, $a['imagen_url'] ?? null);
                    ?>
                        <article class="publicacion">
                            <?php if ($imagen !== ''): ?>
                                <img class="publicacion__imagen" src="<?= $view->e($imagen) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
                            <?php else: ?>
                                <div class="publicacion__imagen publicacion__imagen--vacia" role="img" aria-label="<?= $a['video_id'] ? 'Anuncio de video sin vista previa' : 'Anuncio sin vista previa' ?>">
                                    <span><?= $view->icono('tiktok', 32) ?><br><?= $a['video_id'] ? 'Video' : 'Sin vista previa' ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="publicacion__cuerpo">
                                <strong><?= $view->e((string) $a['nombre']) ?></strong>
                                <small class="muted"><?= $view->e((string) $a['campania']) ?></small>
                                <?php if (!empty($a['texto'])): ?>
                                    <p class="publicacion__texto"><?= $view->e(mb_strimwidth((string) $a['texto'], 0, 140, '…')) ?></p>
                                <?php endif; ?>
                                <p class="publicacion__texto">
                                    <?= $view->e($fmtMoneda($a['gasto'])) ?> · <?= $fmtNum($a['impresiones']) ?> impresiones<br>
                                    <?= $fmtNum($a['reproducciones']) ?> reproducciones · <?= $fmtNum($a['interacciones']) ?> interacciones
                                </p>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?= $view->renderPartial('partials/costos_campania', ['totales' => $totales, 'mon' => $moneda]) ?>
    <?php endif; ?>
</section>

<?php if (count($evolucion) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    (function () {
        const evolucion = <?= json_encode($evolucion, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
        const clave = <?= json_encode($serieGrafico['clave']) ?>;
        new Chart(document.getElementById('grafico-tiktok'), {
            type: 'line',
            data: {
                labels: evolucion.map(e => e.fecha),
                datasets: [
                    { label: <?= json_encode('Inversión (' . $moneda . ')') ?>, data: evolucion.map(e => e.gasto), borderColor: '#2128d6', backgroundColor: 'rgba(33,40,214,0.08)', tension: 0.3, yAxisID: 'y1', fill: true },
                    { label: <?= json_encode($serieGrafico['etiqueta']) ?>, data: evolucion.map(e => e[clave]), borderColor: '#c93a86', backgroundColor: 'rgba(201,58,134,0.08)', tension: 0.3, yAxisID: 'y2', fill: true }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                locale: 'es-PY',
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y1: { position: 'left', title: { display: true, text: 'Inversión' }, beginAtZero: true },
                    y2: { position: 'right', title: { display: true, text: <?= json_encode($serieGrafico['etiqueta']) ?> }, grid: { drawOnChartArea: false }, beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    })();
</script>
<?php endif; ?>
