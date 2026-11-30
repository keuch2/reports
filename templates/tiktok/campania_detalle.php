<?php
/**
 * Detalle de una campaña de TikTok Ads: indicadores contra el período
 * anterior, evolución diaria y los anuncios agrupados por grupo de anuncios.
 * Los anuncios ocultos al cliente no aparecen ni suman.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array<string,mixed> $cliente
 * @var bool $es_admin
 * @var string $base
 * @var array<string,mixed> $campania
 * @var string $moneda
 * @var array{metrica:string, plural:string, singular:string} $resultado
 * @var array<string,mixed> $totales
 * @var array<string,mixed> $totales_anterior
 * @var list<array<string,mixed>> $grupos
 * @var list<array<string,mixed>> $anuncios
 * @var list<array<string,mixed>> $evolucion
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 */

use MisterCo\Reports\Domain\EtiquetasTiktok;
use MisterCo\Reports\Domain\Tendencia;

$resultados = [$resultado['metrica'] => $resultado];
require __DIR__ . '/_formato.php';

$query = $periodo->query() !== '' ? '?' . $periodo->query() : '';
$estado = EtiquetasTiktok::estado($campania['estado']);
$cantidad = (float) ($totales[$resultado['metrica']] ?? 0);
$cantidadAnterior = (float) ($totales_anterior[$resultado['metrica']] ?? 0);
$costo = $cantidad > 0 ? $gastoTotal / $cantidad : null;
$costoAnterior = $cantidadAnterior > 0 ? (float) $totales_anterior['gasto'] / $cantidadAnterior : null;
$puntos = Tendencia::sparkline(array_map(static fn ($e) => (float) ($e[$resultado['metrica']] ?? 0), $evolucion));

$anunciosPorGrupo = [];
foreach ($anuncios as $a) {
    $anunciosPorGrupo[(int) $a['grupo_id']][] = $a;
}
?>
<?= $view->renderPartial('partials/encabezado_cliente', [
    'usuario' => $usuario, 'cliente' => $cliente, 'es_admin' => $es_admin,
    'seccion' => 'tiktok', 'descripcion' => 'Vista previa de TikTok Ads',
]) ?>

<section class="shell__body">
    <p><a href="<?= $view->e($view->url($base) . $query) ?>">← Volver a TikTok Ads</a></p>

    <div class="page-header">
        <div class="page-header__texto">
            <span class="page-header__eyebrow">TikTok Ads · <?= $view->e(EtiquetasTiktok::objetivo($campania['objetivo'])) ?></span>
            <h1><?= $view->e((string) $campania['campania']) ?></h1>
            <p class="page-header__sub">
                <?= $view->e($periodo->etiqueta()) ?> · <?= $view->e((string) $campania['cuenta_nombre']) ?>
                · <span class="estado <?= $estado['clase'] ?>"><?= $view->e($estado['texto']) ?></span>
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

    <?php if ($gastoTotal <= 0 && (int) $totales['impresiones'] === 0): ?>
        <p class="muted">Esta campaña no tuvo actividad entre el <?= $view->e($periodo->desde) ?> y el <?= $view->e($periodo->hasta) ?>.</p>
    <?php else: ?>
        <section class="resultados" aria-label="Resultado">
            <article class="resultado resultado--<?= $view->e($claseResultado[$resultado['metrica']] ?? 'otro') ?>">
                <div class="resultado__cabecera">
                    <span class="resultado__icono"><?= $view->icono($iconoResultado[$resultado['metrica']] ?? 'check', 20) ?></span>
                    <h2 class="resultado__titulo"><?= $view->e($resultado['plural']) ?></h2>
                    <?= $delta(Tendencia::variacion($cantidad, $cantidadAnterior ?: null, true)) ?>
                </div>
                <div class="resultado__cuerpo">
                    <div>
                        <p class="resultado__valor"><?= $fmtNum($cantidad) ?></p>
                        <?php if ($costo !== null): ?>
                            <p class="resultado__costo">
                                <?= $view->e($fmtMoneda($costo)) ?> por <?= $view->e($resultado['singular']) ?>
                                <?= $delta(Tendencia::variacion($costo, $costoAnterior, false)) ?>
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
        </section>

        <?php if (count($evolucion) > 1): ?>
            <section class="card grafico" aria-labelledby="titulo-evolucion-campania">
                <div class="card__cabecera">
                    <div>
                        <h2 id="titulo-evolucion-campania">Evolución diaria</h2>
                        <p class="muted">Inversión y <?= $view->e(mb_strtolower($serieGrafico['etiqueta'])) ?> por día</p>
                    </div>
                </div>
                <div class="grafico__lienzo"><canvas id="grafico-tiktok-campania" role="img"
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

        <h2>Grupos de anuncios y anuncios</h2>
        <?php foreach ($grupos as $g):
            $estadoGrupo = EtiquetasTiktok::estado($g['estado']);
        ?>
            <section class="adset-block">
                <header class="adset-block__header">
                    <h3><?= $view->e((string) $g['grupo']) ?></h3>
                    <span class="estado <?= $estadoGrupo['clase'] ?>"><?= $view->e($estadoGrupo['texto']) ?></span>
                    <span class="muted"><?= $view->e($fmtMoneda($g['gasto'])) ?> · <?= $fmtNum($g['impresiones']) ?> impresiones · CTR <?= $fmtPct($g['ctr']) ?></span>
                </header>
                <div class="ads-list">
                    <?php foreach ($anunciosPorGrupo[(int) $g['grupo_id']] ?? [] as $a):
                        $thumb = $view->urlImagen($a['imagen_local'] ?? null, $a['imagen_url'] ?? null);
                        $filas = [
                            [['Inversión', $fmtMoneda($a['gasto'])], ['Impresiones', $fmtNum($a['impresiones'])]],
                            [['Alcance', $fmtNum($a['alcance'])], ['Clics', $fmtNum($a['clicks'])]],
                            [['CTR', $fmtPct($a['ctr'])], ['CPC', $fmtMoneda($a['cpc'])]],
                            [['Reproducciones', $fmtNum($a['reproducciones'])], ['Vistas completas', $fmtNum($a['vistas_completas'])]],
                            [['Interacciones', $fmtNum($a['interacciones'])], ['Conversiones', $fmtNum($a['conversiones'])]],
                        ];
                    ?>
                        <article class="ad-card">
                            <div class="ad-card__media">
                                <?php if ($thumb !== ''): ?>
                                    <img src="<?= $view->e($thumb) ?>" alt="<?= $view->e((string) $a['nombre']) ?>" loading="lazy" referrerpolicy="no-referrer">
                                    <span class="ad-card__type"><?= $a['video_id'] ? 'Video' : 'Imagen' ?></span>
                                <?php else: ?>
                                    <div class="ad-card__placeholder" role="img" aria-label="<?= $a['video_id'] ? 'Anuncio de video sin vista previa' : 'Anuncio sin vista previa' ?>">
                                        <span style="text-align:center"><?= $view->icono('tiktok', 40) ?><br><?= $a['video_id'] ? 'Video · TikTok no da acceso a la vista previa' : 'Sin vista previa' ?></span>
                                    </div>
                                    <?php if ($a['video_id']): ?><span class="ad-card__type">Video</span><?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="ad-card__content">
                                <header class="ad-card__header">
                                    <h3 class="ad-card__title"><?= $view->e((string) $a['nombre']) ?></h3>
                                </header>
                                <?php if (!empty($a['texto'])): ?>
                                    <p class="ad-card__copy"><?= $view->e(mb_strimwidth((string) $a['texto'], 0, 320, '…')) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($a['url_destino'])): ?>
                                    <p class="ad-card__links"><a href="<?= $view->e((string) $a['url_destino']) ?>" target="_blank" rel="noopener noreferrer">Link de destino ↗</a></p>
                                <?php endif; ?>
                                <table class="ad-card__metrics-table">
                                    <tbody>
                                    <?php foreach ($filas as $fila): ?>
                                        <tr>
                                            <?php foreach ($fila as [$etiqueta, $valor]): ?>
                                                <th><?= $view->e($etiqueta) ?></th>
                                                <td><?= $view->e($valor) ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php if (count($evolucion) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    (function () {
        const evolucion = <?= json_encode($evolucion, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
        const clave = <?= json_encode($serieGrafico['clave']) ?>;
        new Chart(document.getElementById('grafico-tiktok-campania'), {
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
