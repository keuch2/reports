<?php
/**
 * Resumen de Meta Ads de un cliente: lo comparten el dashboard del cliente y la
 * vista previa del admin (cambian solo las URLs y el título).
 *
 * Orden de lectura: resultados (lo que le importa al cliente) → evolución diaria →
 * indicadores de alcance → campañas una por una → costos del período.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 * @var string $moneda
 * @var int $campanias_asignadas_count
 * @var array<string,mixed> $resumen Salida de DashboardService::resumenMeta().
 * @var list<string> $widgets_visibles
 * @var array<string,string> $widgets_disponibles
 * @var array{filtro:string, exportar:string, campania:string, comparar:string, preferencias:?string} $urls
 * @var string $titulo_pagina
 * @var \MisterCo\Reports\Domain\SeleccionCampanias|null $seleccion Campañas elegidas en el filtro.
 * @var list<array{id:int, nombre:string, detalle:string}>|null $campanias_opciones
 */

use MisterCo\Reports\Domain\SeleccionCampanias;
use MisterCo\Reports\Domain\Tendencia;

$seleccion = $seleccion ?? SeleccionCampanias::todas();
$campanias_opciones = $campanias_opciones ?? [];

$totales = $resumen['totales'];
$anterior = $resumen['totales_anterior'];
$campanias = $resumen['campanias'];
$evolucion = $resumen['evolucion'];
$vs = $periodo->etiquetaAnterior();

$decimales = $moneda === 'PYG' ? 0 : 2;
$fmtMoneda = static fn ($v): string => $moneda . ' ' . number_format((float) $v, $decimales, ',', '.');
$fmtNum = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';

$tipos = [
    'conversaciones' => ['Conversaciones de WhatsApp', 'conversación'],
    'leads' => ['Clientes potenciales', 'cliente potencial'],
    'interacciones' => ['Interacciones', 'interacción'],
    'visitas' => ['Visitas a destino', 'visita'],
    'visitas_perfil' => ['Visitas al perfil', 'visita al perfil'],
    'reproducciones' => ['Reproducciones de video', 'reproducción'],
    'conversiones' => ['Conversiones', 'conversión'],
    'instalaciones' => ['Instalaciones', 'instalación'],
];

// Indicadores de alcance: [clave en totales, formato, ¿subir es bueno? (null = neutro)]
$indicadores = [
    'gasto' => ['gasto', $fmtMoneda, null],
    'impresiones' => ['impresiones', $fmtNum, true],
    'alcance' => ['alcance', $fmtNum, true],
    'clicks' => ['clicks_totales', $fmtNum, true],
    'ctr' => ['ctr', $fmtPct, true],
    'cpc' => ['cpc', $fmtMoneda, false],
    'cpm' => ['cpm', $fmtMoneda, false],
];

$delta = static function (?array $d) use ($view, $vs): string {
    if ($d === null) {
        return '';
    }

    return '<span class="delta ' . $d['clase'] . '" title="' . $view->e($vs) . '">'
        . ($d['flecha'] !== '=' ? '<span aria-hidden="true">' . $d['flecha'] . '</span> ' : '')
        . $view->e($d['texto']) . '<span class="sr-only"> ' . $view->e($vs) . '</span></span>';
};

// Resultado principal de cada campaña (el tipo con más volumen) y su costo.
$gastoTotal = (float) ($totales['gasto'] ?? 0);
$mejorPorTipo = [];
foreach ($campanias as $i => $c) {
    $principal = null;
    foreach (array_keys($tipos) as $t) {
        if ((int) ($c[$t] ?? 0) > 0 && ($principal === null || (int) $c[$t] > (int) $c[$principal])) {
            $principal = $t;
        }
    }
    $campanias[$i]['_tipo'] = $principal;
    $campanias[$i]['_costo'] = $principal !== null ? (float) $c['gasto'] / (int) $c[$principal] : null;
    if ($principal !== null) {
        $mejorPorTipo[$principal][] = $i;
    }
}
$mejores = [];
foreach ($mejorPorTipo as $indices) {
    if (count($indices) < 2) {
        continue;
    }
    usort($indices, static fn ($a, $b) => $campanias[$a]['_costo'] <=> $campanias[$b]['_costo']);
    $mejores[$indices[0]] = true;
}

$hayResultadosDiarios = array_sum(array_map(
    static fn ($e) => array_sum(array_map(static fn ($t) => (int) ($e[$t] ?? 0), array_keys($tipos))),
    $evolucion
)) > 0;
?>
<div class="page-header">
    <div class="page-header__texto">
        <span class="page-header__eyebrow">Meta Ads</span>
        <h1><?= $view->e($titulo_pagina) ?></h1>
        <p class="page-header__sub"><?= $view->e($periodo->etiqueta()) ?> ·
            <?php if ($seleccion->esTodas()): ?>
                <?= $campanias_asignadas_count ?> campaña<?= $campanias_asignadas_count === 1 ? '' : 's' ?> asignada<?= $campanias_asignadas_count === 1 ? '' : 's' ?>
            <?php else: ?>
                <?= count($seleccion->ids) ?> de <?= $campanias_asignadas_count ?> campañas seleccionadas
            <?php endif; ?>
        </p>
    </div>
    <div class="page-header__acciones">
        <a href="<?= $view->e($urls['comparar']) ?>" class="btn btn--secondary"><?= $view->icono('comparar', 16) ?> Comparar campañas</a>
    </div>
</div>

<?php if ($meses_disponibles === []): ?>
    <div class="empty-state">
        <img class="empty-state__ilustracion" src="<?= $view->url('/img/icono-mister.png') ?>" alt="" width="72" height="72">
        <h2>Todavía no hay datos de tus campañas</h2>
        <p>Cuando el equipo de Mister Co. importe las métricas de Meta, vas a ver acá los resultados del mes.</p>
    </div>
    <?php return; ?>
<?php endif; ?>

<?= $view->renderPartial('partials/filtro_periodo', [
    'action' => $urls['filtro'],
    'periodo' => $periodo,
    'meses_disponibles' => $meses_disponibles,
    'exportar' => ['metodo' => 'get', 'url' => $urls['exportar']],
    'seleccion' => $seleccion,
    'campanias_opciones' => $campanias_opciones,
]) ?>

<?php if ($resumen['resultados_por_tipo'] !== []): ?>
    <section class="resultados" aria-label="Resultados">
        <?php foreach ($resumen['resultados_por_tipo'] as $r):
            [$plural, $singular] = $tipos[$r['tipo']] ?? [ucfirst($r['tipo']), $r['tipo']];
            $previo = $resumen['resultados_anterior'][$r['tipo']] ?? null;
            $serie = array_map(static fn ($e) => (int) ($e[$r['tipo']] ?? 0), $evolucion);
            $puntos = Tendencia::sparkline($serie);
        ?>
            <article class="resultado resultado--<?= $view->e($r['tipo']) ?>">
                <div class="resultado__cabecera">
                    <span class="resultado__icono"><?= $view->icono($r['tipo'], 20) ?></span>
                    <h2 class="resultado__titulo"><?= $view->e($plural) ?></h2>
                    <?= $delta(Tendencia::variacion($r['cantidad'], $previo['cantidad'] ?? null, true)) ?>
                </div>
                <div class="resultado__cuerpo">
                    <div>
                        <p class="resultado__valor"><?= $fmtNum($r['cantidad']) ?></p>
                        <?php if ($r['costo'] !== null): ?>
                            <p class="resultado__costo">
                                <?= $view->e($fmtMoneda($r['costo'])) ?> por <?= $view->e($singular) ?>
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
    <section class="card grafico" aria-labelledby="titulo-evolucion">
        <div class="card__cabecera">
            <div>
                <h2 id="titulo-evolucion">Evolución diaria</h2>
                <p class="muted">Gasto y <?= $hayResultadosDiarios ? 'resultados' : 'clicks' ?> por día</p>
            </div>
        </div>
        <div class="grafico__lienzo"><canvas id="grafico-evolucion" role="img"
            aria-label="Gasto y <?= $hayResultadosDiarios ? 'resultados' : 'clicks' ?> por día del período"></canvas></div>
    </section>
<?php endif; ?>

<?php if ($widgets_visibles !== []): ?>
    <section class="indicadores" aria-label="Indicadores">
        <?php foreach ($widgets_visibles as $codigo):
            [$clave, $formato, $subirEsBueno] = $indicadores[$codigo] ?? [$codigo, $fmtNum, true];
            $valor = $totales[$clave] ?? null;
        ?>
            <div class="indicador">
                <span class="indicador__label"><?= $view->e($widgets_disponibles[$codigo] ?? $codigo) ?></span>
                <span class="indicador__valor"><?= $view->e($valor === null ? '—' : $formato($valor)) ?></span>
                <?= $delta(Tendencia::variacion($valor, $anterior[$clave] ?? null, $subirEsBueno)) ?>
            </div>
        <?php endforeach; ?>
    </section>
<?php elseif ($urls['preferencias'] !== null): ?>
    <p class="muted">Elegiste no mostrar indicadores. Podés cambiarlo en <a href="<?= $view->e($urls['preferencias']) ?>">tus preferencias</a>.</p>
<?php endif; ?>

<section class="card card--tabla" aria-labelledby="titulo-campanias">
    <div class="card__cabecera">
        <h2 id="titulo-campanias">Campañas <span class="contador"><?= count($campanias) ?></span></h2>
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
                        <th scope="col" class="col-gasto">Gasto</th>
                        <th scope="col" class="num">Resultados</th>
                        <th scope="col" class="num">Costo por resultado</th>
                        <th scope="col" class="num">CTR</th>
                        <th scope="col" class="num">CPC</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($campanias as $i => $c):
                    $share = $gastoTotal > 0 ? (float) $c['gasto'] / $gastoTotal * 100 : 0;
                    $tipo = $c['_tipo'];
                ?>
                    <tr>
                        <td>
                            <a class="table__titulo" href="<?= $view->e($urls['campania'] . ((int) $c['campania_id']) . '?' . $periodo->query()) ?>"><?= $view->e((string) $c['campania']) ?></a>
                            <span class="table__sub"><?= $view->e((string) ($c['cuenta_nombre'] ?? '')) ?></span>
                        </td>
                        <td><?= $view->estadoMeta($c['estado'] ?? null) ?></td>
                        <td class="col-gasto">
                            <div class="participacion">
                                <span class="participacion__monto"><?= $view->e($fmtMoneda($c['gasto'])) ?></span>
                                <span class="participacion__pct"><?= number_format($share, 0, ',', '.') ?>%</span>
                            </div>
                            <div class="barra" aria-hidden="true"><span style="width: <?= number_format(min(100, $share), 1, '.', '') ?>%"></span></div>
                        </td>
                        <td class="num">
                            <?php if ($tipo !== null): ?>
                                <strong><?= $fmtNum($c[$tipo]) ?></strong>
                                <span class="table__sub"><?= $view->e(mb_strtolower($tipos[$tipo][0])) ?></span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="num">
                            <?php if ($c['_costo'] !== null): ?>
                                <strong><?= $view->e($fmtMoneda($c['_costo'])) ?></strong>
                                <?php if (isset($mejores[$i])): ?><span class="etiqueta etiqueta--bien">Mejor costo</span><?php endif; ?>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="num"><?= $fmtPct($c['ctr']) ?></td>
                        <td class="num"><?= $c['cpc'] !== null ? $view->e($fmtMoneda($c['cpc'])) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?= $view->renderPartial('partials/costos_campania', ['totales' => $totales, 'mon' => $moneda]) ?>

<?php if (count($evolucion) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
(function () {
    var evolucion = <?= json_encode($evolucion, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
    var tipos = <?= json_encode(array_keys($tipos)) ?>;
    var conResultados = <?= $hayResultadosDiarios ? 'true' : 'false' ?>;
    var meses = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
    var css = getComputedStyle(document.documentElement);
    var color = function (n) { return css.getPropertyValue(n).trim(); };
    new Chart(document.getElementById('grafico-evolucion'), {
        data: {
            labels: evolucion.map(function (e) { var p = String(e.fecha).split('-'); return parseInt(p[2], 10) + ' ' + meses[parseInt(p[1], 10) - 1]; }),
            datasets: [
                { type: 'bar', label: 'Gasto', data: evolucion.map(function (e) { return e.gasto; }),
                  backgroundColor: color('--grafico-barra'), hoverBackgroundColor: color('--color-primary'),
                  borderRadius: 4, yAxisID: 'gasto', order: 2 },
                { type: 'line', label: conResultados ? 'Resultados' : 'Clicks',
                  data: evolucion.map(function (e) { return conResultados ? tipos.reduce(function (total, t) { return total + Number(e[t] || 0); }, 0) : e.clicks; }),
                  borderColor: color('--grafico-linea'), backgroundColor: color('--grafico-linea'),
                  borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 4, tension: 0.3, yAxisID: 'resultados', order: 1 }
            ]
        },
        options: {
            locale: 'es-PY',
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 8, color: color('--color-text-soft') } } },
            scales: {
                x: { grid: { display: false }, ticks: { color: color('--color-muted'), maxTicksLimit: 8, maxRotation: 0 } },
                gasto: { position: 'left', beginAtZero: true, grid: { color: color('--color-border') }, border: { display: false }, ticks: { color: color('--color-muted') } },
                resultados: { position: 'right', beginAtZero: true, grid: { display: false }, border: { display: false }, ticks: { color: color('--color-muted'), precision: 0 } }
            }
        }
    });
})();
</script>
<?php endif; ?>
