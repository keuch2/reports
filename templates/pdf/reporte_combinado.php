<?php
/**
 * PDF del reporte combinado: mismos datos que la pantalla "Armar reporte"
 * (ReporteCombinadoService::datos).
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var array<string,mixed> $cliente
 * @var string $desde
 * @var string $hasta
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var array<string, array<string,mixed>> $secciones
 * @var array{plataformas: list<array<string,mixed>>, total: ?array<string,mixed>, moneda: string} $resumen
 * @var int $cantidad_elegida
 * @var string|null $comentarios
 * @var string $generado_en
 */

use MisterCo\Reports\Domain\EtiquetasGoogle;
use MisterCo\Reports\Services\ReporteCombinadoService;

$fmtNum = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$fmtMoneda = static fn ($v, string $mon): string => $v === null ? '—'
    : trim($mon . ' ' . number_format((float) $v, $mon === 'PYG' ? 0 : 2, ',', '.'));
$fmtResultados = static fn (array $rs): string => $rs === [] ? '—'
    : implode(' · ', array_map(static fn ($r) => number_format((float) $r['cantidad'], 0, ',', '.') . ' ' . $r['etiqueta'], $rs));
$total = $resumen['total'];
$mon = $resumen['moneda'];
$nombresFuentes = implode(', ', array_map(static fn ($f) => ReporteCombinadoService::FUENTES[$f], array_keys($secciones)));
?>
<?= $view->renderPartial('pdf/portada', [
    'cliente' => $cliente,
    'subtitulo' => 'Reporte combinado',
    'detalle' => $nombresFuentes . ' · ' . $cantidad_elegida . ' elemento' . ($cantidad_elegida === 1 ? '' : 's') . ' seleccionado' . ($cantidad_elegida === 1 ? '' : 's'),
    'desde' => $desde,
    'hasta' => $hasta,
    'generado_en' => $generado_en,
]) ?>

<?php if ($resumen['plataformas'] !== []): ?>
    <h2>Resumen</h2>
    <?php if ($total !== null): ?>
        <table class="kpi-row">
            <tr>
                <td><div class="kpi-label">Inversión total</div><div class="kpi-value"><?= $view->e($fmtMoneda($total['gasto'], $mon)) ?></div></td>
                <td><div class="kpi-label">Impresiones</div><div class="kpi-value"><?= $fmtNum($total['impresiones']) ?></div></td>
                <td><div class="kpi-label">Clics</div><div class="kpi-value"><?= $fmtNum($total['clicks']) ?></div></td>
            </tr>
            <tr>
                <td><div class="kpi-label">CTR</div><div class="kpi-value"><?= $fmtPct($total['ctr']) ?></div></td>
                <td><div class="kpi-label">CPC promedio</div><div class="kpi-value"><?= $view->e($fmtMoneda($total['cpc'], $mon)) ?></div></td>
                <td><div class="kpi-label">CPM promedio</div><div class="kpi-value"><?= $view->e($fmtMoneda($total['cpm'], $mon)) ?></div></td>
            </tr>
        </table>
    <?php else: ?>
        <p class="muted">Las plataformas elegidas usan monedas distintas: los totales se muestran por plataforma.</p>
    <?php endif; ?>

    <h2>Por plataforma</h2>
    <table>
        <thead><tr><th>Plataforma</th><th class="num">Camp.</th><th class="num">Inversión</th><th class="num">Impr.</th><th class="num">Clics</th><th class="num">CTR</th><th class="num">CPC</th><th>Resultados</th></tr></thead>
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
<?php endif; ?>

<?php foreach (ReporteCombinadoService::PUBLICITARIAS as $fuente):
    if (!isset($secciones[$fuente])) continue;
    $s = $secciones[$fuente];
?>
    <h2><?= $view->e(ReporteCombinadoService::FUENTES[$fuente]) ?></h2>
    <?php if ($s['campanias'] === []): ?>
        <p class="muted">Las campañas elegidas no tuvieron actividad en el período.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Campaña</th><th class="num">Inversión</th><th class="num">Impr.</th><th class="num">Clics</th><th class="num">CTR</th><th class="num">CPC</th><th>Resultados</th></tr></thead>
            <tbody>
            <?php foreach ($s['campanias'] as $c): ?>
                <tr>
                    <td><?= $view->e((string) $c['campania']) ?></td>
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
    <?php endif; ?>
<?php endforeach; ?>

<?php if (isset($secciones['analytics'])):
    $a = $secciones['analytics'];
    $t = $a['totales'];
?>
    <h2>Google Analytics</h2>
    <table class="kpi-row">
        <tr>
            <td><div class="kpi-label">Sesiones</div><div class="kpi-value"><?= $fmtNum($t['sesiones']) ?></div></td>
            <td><div class="kpi-label">Usuarios</div><div class="kpi-value"><?= $fmtNum($t['usuarios']) ?></div></td>
            <td><div class="kpi-label">Usuarios nuevos</div><div class="kpi-value"><?= $fmtNum($t['usuarios_nuevos']) ?></div></td>
        </tr>
        <tr>
            <td><div class="kpi-label">Vistas de página</div><div class="kpi-value"><?= $fmtNum($t['vistas']) ?></div></td>
            <td><div class="kpi-label">Eventos clave</div><div class="kpi-value"><?= $fmtNum($t['eventos_clave']) ?></div></td>
            <td><div class="kpi-label">Tasa de interacción</div><div class="kpi-value"><?= $fmtPct($t['tasa_interaccion']) ?></div></td>
        </tr>
    </table>
    <?php if (count($a['propiedades']) > 1): ?>
        <table>
            <thead><tr><th>Propiedad</th><th class="num">Sesiones</th><th class="num">Usuarios</th><th class="num">Eventos clave</th></tr></thead>
            <tbody>
            <?php foreach ($a['propiedades'] as $p): ?>
                <tr><td><?= $view->e((string) $p['propiedad']) ?></td><td class="num"><?= $fmtNum($p['sesiones']) ?></td><td class="num"><?= $fmtNum($p['usuarios']) ?></td><td class="num"><?= $fmtNum($p['eventos_clave']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php if ($a['canales'] !== []): ?>
        <p style="margin-top:8pt"><strong>Sesiones por canal</strong></p>
        <table>
            <thead><tr><th>Canal</th><th class="num">Sesiones</th><th class="num">Usuarios</th><th class="num">Eventos clave</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($a['canales'], 0, 8) as $c): ?>
                <tr><td><?= $view->e(EtiquetasGoogle::canal((string) $c['canal'])) ?></td><td class="num"><?= $fmtNum($c['sesiones']) ?></td><td class="num"><?= $fmtNum($c['usuarios']) ?></td><td class="num"><?= $fmtNum($c['eventos_clave']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>

<?php foreach (['facebook', 'instagram'] as $red):
    if (!isset($secciones[$red])) continue;
    $r = $secciones[$red];
    $t = $r['totales'];
    $kpis = ReporteCombinadoService::KPIS_REDES[$red];
    if ($r['seguidores'] !== null) {
        array_unshift($kpis, ['Seguidores', '__seguidores']);
    }
    $kpis[] = ['Publicaciones', '__publicaciones'];
    $valor = static fn (string $col) => match ($col) {
        '__seguidores' => $r['seguidores'],
        '__publicaciones' => $r['cantidad_publicaciones'],
        default => $t[$col] ?? null,
    };
?>
    <h2><?= $view->e(ReporteCombinadoService::FUENTES[$red]) ?></h2>
    <table class="kpi-row">
        <tr>
        <?php foreach ($kpis as $i => [$etiqueta, $columna]):
            if ($i > 0 && $i % 3 === 0): ?></tr><tr><?php endif; ?>
            <td><div class="kpi-label"><?= $view->e($etiqueta) ?></div><div class="kpi-value"><?= $valor($columna) === null ? '—' : $fmtNum($valor($columna)) ?></div></td>
        <?php endforeach; ?>
        <?php for ($resto = count($kpis) % 3; $resto > 0 && $resto < 3; $resto++): ?><td></td><?php endfor; ?>
        </tr>
    </table>
    <?php if (count($r['por_entidad']) > 1): ?>
        <table>
            <thead><tr><th><?= $red === 'facebook' ? 'Página' : 'Cuenta' ?></th><th class="num">Visualizaciones</th><th class="num">Interacciones</th><th class="num">Nuevos seguidores</th></tr></thead>
            <tbody>
            <?php foreach ($r['por_entidad'] as $e): ?>
                <tr><td><?= $view->e((string) $e['entidad']) ?></td><td class="num"><?= ($e['visualizaciones'] ?? null) === null ? '—' : $fmtNum($e['visualizaciones']) ?></td><td class="num"><?= ($e['interacciones'] ?? null) === null ? '—' : $fmtNum($e['interacciones']) ?></td><td class="num"><?= ($e['nuevos_seguidores'] ?? null) === null ? '—' : $fmtNum($e['nuevos_seguidores']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php if ($r['publicaciones'] !== []): ?>
        <p style="margin-top:8pt"><strong>Publicaciones con más interacciones</strong></p>
        <table>
            <thead><tr><th>Publicación</th><th>Fecha</th><th class="num">Me gusta</th><th class="num">Coment.</th><th class="num">Compart.</th></tr></thead>
            <tbody>
            <?php foreach ($r['publicaciones'] as $p): ?>
                <tr>
                    <td><?= $view->e(mb_strimwidth((string) ($p['texto'] ?? ''), 0, 90, '…') ?: '(sin texto)') ?><br><span class="muted"><?= $view->e((string) $p['cuenta']) ?></span></td>
                    <td><?= $view->e(substr((string) $p['publicado_en'], 0, 10)) ?></td>
                    <td class="num"><?= $fmtNum($p['me_gusta']) ?></td>
                    <td class="num"><?= $fmtNum($p['comentarios']) ?></td>
                    <td class="num"><?= $fmtNum($p['compartidos']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endforeach; ?>

<?php
// Cuadro de costos sobre la inversión total (misma fórmula que los demás PDF:
// comisión 20% + IVA 10% sobre el subtotal). Solo si todo está en una moneda.
if ($total !== null && (float) $total['gasto'] > 0):
    $gasto = (float) $total['gasto'];
    $comision = $gasto * 0.20;
    $subtotal = $gasto + $comision;
    $iva = $subtotal * 0.10;
?>
<h2>Costos del período</h2>
<table class="costos">
    <tbody>
        <tr><th>Costo neto</th><td class="num"><?= $view->e($fmtMoneda($gasto, $mon)) ?></td></tr>
        <tr><th>Comisión agencia (20%)</th><td class="num"><?= $view->e($fmtMoneda($comision, $mon)) ?></td></tr>
        <tr><th>Subtotal sin IVA</th><td class="num"><?= $view->e($fmtMoneda($subtotal, $mon)) ?></td></tr>
        <tr><th>IVA (10%)</th><td class="num"><?= $view->e($fmtMoneda($iva, $mon)) ?></td></tr>
        <tr class="total"><th>Total con IVA</th><td class="num"><?= $view->e($fmtMoneda($subtotal + $iva, $mon)) ?></td></tr>
    </tbody>
</table>
<?php endif; ?>

<?php if ($comentarios !== null && trim($comentarios) !== ''): ?>
<h2>Comentarios estratégicos</h2>
<div style="white-space:pre-wrap;font-size:10pt;line-height:1.5"><?= $view->e($comentarios) ?></div>
<?php endif; ?>
