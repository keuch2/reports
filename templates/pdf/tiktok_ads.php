<?php
/**
 * PDF de TikTok Ads: mismos datos que el dashboard (TiktokReporteService::datos).
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var array<string,mixed> $cliente
 * @var string $desde
 * @var string $hasta
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var int $campanias_asignadas_count
 * @var string $moneda
 * @var array<string,mixed> $totales
 * @var array<string,mixed> $totales_anterior
 * @var array<string,array<string,mixed>> $resultados
 * @var array<string,array<string,mixed>> $resultados_anterior
 * @var list<array<string,mixed>> $campanias
 * @var list<array<string,mixed>> $evolucion
 * @var list<array<string,mixed>> $anuncios_destacados
 * @var string|null $comentarios
 * @var string $generado_en
 */

use MisterCo\Reports\Domain\EtiquetasTiktok;
use MisterCo\Reports\Domain\Tendencia;

require __DIR__ . '/../tiktok/_formato.php';

// En el PDF la variación va como texto (sin spans de color de la web).
$variacion = static function (?array $d) use ($vs): string {
    return $d === null ? '' : ($d['flecha'] !== '=' ? $d['flecha'] . ' ' : '') . $d['texto'] . ' ' . $vs;
};
?>
<?= $view->renderPartial('pdf/portada', [
    'cliente' => $cliente,
    'subtitulo' => 'Reporte TikTok Ads',
    'detalle' => $campanias_asignadas_count . ' campaña' . ($campanias_asignadas_count === 1 ? '' : 's')
        . (!empty($seleccionadas) ? ' seleccionada' : ' asignada') . ($campanias_asignadas_count === 1 ? '' : 's'),
    'desde' => $desde,
    'hasta' => $hasta,
    'generado_en' => $generado_en,
]) ?>

<h2>Resultados</h2>
<?php if ($resultados === []): ?>
    <p class="muted">No se registraron resultados en el período.</p>
<?php else: ?>
    <table class="kpi-row">
        <tr>
        <?php foreach (array_values($resultados) as $i => $r):
            $previo = $resultados_anterior[$r['metrica']] ?? null;
            if ($i > 0 && $i % 3 === 0): ?></tr><tr><?php endif; ?>
            <td>
                <div class="kpi-label"><?= $view->e($r['plural']) ?></div>
                <div class="kpi-value"><?= $fmtNum($r['cantidad']) ?></div>
                <?php if ($r['costo'] !== null): ?>
                    <div class="kpi-sub"><?= $view->e($fmtMoneda($r['costo'])) ?> por <?= $view->e($r['singular']) ?></div>
                <?php endif; ?>
                <div class="kpi-sub"><?= $view->e($variacion(Tendencia::variacion($r['cantidad'], $previo['cantidad'] ?? null, true))) ?></div>
            </td>
        <?php endforeach; ?>
        </tr>
    </table>
<?php endif; ?>

<?php foreach ($bloquesIndicadores as $tituloBloque => $indicadores): ?>
    <h2><?= $view->e($tituloBloque) ?></h2>
    <table class="kpi-row">
        <tr>
        <?php foreach ($indicadores as $i => [$etiqueta, $clave, $formato, $subirEsBueno]):
            $valor = $totales[$clave] ?? null;
            if ($i > 0 && $i % 3 === 0): ?></tr><tr><?php endif; ?>
            <td>
                <div class="kpi-label"><?= $view->e($etiqueta) ?></div>
                <div class="kpi-value"><?= $view->e($valor === null ? '—' : $formato($valor)) ?></div>
                <div class="kpi-sub"><?= $view->e($variacion(Tendencia::variacion($valor, $totales_anterior[$clave] ?? null, $subirEsBueno))) ?></div>
            </td>
        <?php endforeach; ?>
        <?php for ($resto = count($indicadores) % 3; $resto > 0 && $resto < 3; $resto++): ?><td></td><?php endfor; ?>
        </tr>
    </table>
<?php endforeach; ?>

<h2>Desempeño por campaña</h2>
<?php if ($campanias === []): ?>
    <p class="muted">No se registraron datos en el rango seleccionado.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Campaña</th>
                <th>Objetivo</th>
                <th class="num">Inversión</th>
                <th class="num">Resultados</th>
                <th class="num">Costo/res.</th>
                <th class="num">Impr.</th>
                <th class="num">CTR</th>
                <th class="num">Reprod.</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($campanias as $c): ?>
            <tr>
                <td><?= $view->e((string) $c['campania']) ?></td>
                <td><?= $view->e(EtiquetasTiktok::objetivo($c['objetivo'])) ?></td>
                <td class="num"><?= $view->e($fmtMoneda($c['gasto'])) ?></td>
                <td class="num"><?= $c['resultado']['cantidad'] > 0 ? $fmtNum($c['resultado']['cantidad']) . ' ' . $view->e(mb_strtolower($c['resultado']['plural'])) : '—' ?></td>
                <td class="num"><?= $view->e($fmtMoneda($c['resultado']['costo'])) ?></td>
                <td class="num"><?= $fmtNum($c['impresiones']) ?></td>
                <td class="num"><?= $fmtPct($c['ctr']) ?></td>
                <td class="num"><?= $fmtNum($c['reproducciones']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if ($anuncios_destacados !== []): ?>
<h2>Anuncios con más inversión</h2>
<table>
    <tbody>
    <?php foreach ($anuncios_destacados as $a):
        $archivo = $view->archivoImagen($a['imagen_local'] ?? null);
    ?>
        <tr>
            <td style="width:28mm">
                <?php if ($archivo !== null): ?>
                    <img src="<?= $view->e($archivo) ?>" alt="" style="max-width:26mm; max-height:46mm">
                <?php else: ?>
                    <div style="width:26mm;height:46mm;background:#eef0f7;color:#5b6275;text-align:center;font-size:8pt;padding-top:18mm">
                        <?= !empty($a['video_id']) ? '&#9654; Video' : 'Sin vista previa' ?>
                    </div>
                <?php endif; ?>
            </td>
            <td>
                <strong><?= $view->e((string) $a['nombre']) ?></strong><br>
                <span class="muted"><?= $view->e((string) $a['campania']) ?></span>
                <?php if (!empty($a['texto'])): ?>
                    <br><?= $view->e(mb_strimwidth((string) $a['texto'], 0, 200, '…')) ?>
                <?php endif; ?>
            </td>
            <td class="num">
                <?= $view->e($fmtMoneda($a['gasto'])) ?><br>
                <?= $fmtNum($a['impresiones']) ?> impr.<br>
                <?= $fmtNum($a['reproducciones']) ?> reprod.<br>
                <?= $fmtNum($a['interacciones']) ?> interacc.
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Evolución diaria</h2>
<?php if ($evolucion === []): ?>
    <p class="muted">Sin datos diarios.</p>
<?php else: ?>
    <table>
        <thead>
            <tr><th>Fecha</th><th class="num">Inversión</th><th class="num">Impresiones</th><th class="num">Clics</th><th class="num">Reproducciones</th><th class="num">Interacciones</th><th class="num">Conversiones</th></tr>
        </thead>
        <tbody>
        <?php foreach ($evolucion as $e): ?>
            <tr>
                <td><?= $view->e((string) $e['fecha']) ?></td>
                <td class="num"><?= $view->e($fmtMoneda($e['gasto'])) ?></td>
                <td class="num"><?= $fmtNum($e['impresiones']) ?></td>
                <td class="num"><?= $fmtNum($e['clicks']) ?></td>
                <td class="num"><?= $fmtNum($e['reproducciones']) ?></td>
                <td class="num"><?= $fmtNum($e['interacciones']) ?></td>
                <td class="num"><?= $fmtNum($e['conversiones']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php
// Cuadro de costos — misma fórmula que partials/costos_campania.php
// (comisión 20% + IVA 10% sobre el subtotal).
if ($gastoTotal > 0):
    $comision = $gastoTotal * 0.20;
    $subtotal = $gastoTotal + $comision;
    $iva = $subtotal * 0.10;
?>
<h2>Costos del período</h2>
<table class="costos">
    <tbody>
        <tr><th>Costo neto</th><td class="num"><?= $view->e($fmtMoneda($gastoTotal)) ?></td></tr>
        <tr><th>Comisión agencia (20%)</th><td class="num"><?= $view->e($fmtMoneda($comision)) ?></td></tr>
        <tr><th>Subtotal sin IVA</th><td class="num"><?= $view->e($fmtMoneda($subtotal)) ?></td></tr>
        <tr><th>IVA (10%)</th><td class="num"><?= $view->e($fmtMoneda($iva)) ?></td></tr>
        <tr class="total"><th>Total con IVA</th><td class="num"><?= $view->e($fmtMoneda($subtotal + $iva)) ?></td></tr>
    </tbody>
</table>
<?php endif; ?>

<?php if ($comentarios !== null && trim($comentarios) !== ''): ?>
<h2>Comentarios estratégicos</h2>
<div style="white-space:pre-wrap;font-size:10pt;line-height:1.5"><?= $view->e($comentarios) ?></div>
<?php endif; ?>
