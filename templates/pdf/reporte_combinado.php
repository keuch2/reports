<?php
/**
 * PDF del reporte combinado: mismos datos que la pantalla "Armar reporte"
 * (ReporteCombinadoService::datos) y mismo nivel de detalle que el PDF del
 * dashboard: indicadores contra el período anterior, campañas y, por cada
 * una, sus grupos de anuncios y anuncios con resultados según su objetivo.
 * La plantilla elegida (secciones_reporte) decide qué secciones van.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var array<string,mixed> $cliente
 * @var string $desde
 * @var string $hasta
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var array<string, array<string,mixed>> $secciones
 * @var array<string,mixed> $resumen
 * @var list<array<string,mixed>> $evolucion_inversion
 * @var int $cantidad_elegida
 * @var list<string> $secciones_reporte
 * @var string $nombre_reporte
 * @var string|null $comentarios
 * @var string $generado_en
 */

use MisterCo\Reports\Domain\EtiquetasGoogle;
use MisterCo\Reports\Domain\EtiquetasTiktok;
use MisterCo\Reports\Domain\ObjetivoCampania;
use MisterCo\Reports\Domain\Tendencia;
use MisterCo\Reports\Services\ReporteCombinadoService;

$fmtNum = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$fmtMoneda = static fn ($v, string $mon): string => $v === null ? '—'
    : trim($mon . ' ' . number_format((float) $v, $mon === 'PYG' ? 0 : 2, ',', '.'));
$fmtResultados = static fn (array $rs): string => $rs === [] ? '—'
    : implode(' · ', array_map(static fn ($r) => number_format((float) $r['cantidad'], 0, ',', '.') . ' ' . $r['etiqueta'], $rs));
$incluir = static fn (string $s): bool => in_array($s, $secciones_reporte, true);
$total = $resumen['total'];
$anterior = $resumen['total_anterior'];
$mon = $resumen['moneda'];
$vs = $periodo->etiquetaAnterior();
$variacion = static function (?array $d) use ($vs): string {
    return $d === null ? '' : ($d['flecha'] !== '=' ? $d['flecha'] . ' ' : '') . $d['texto'] . ' ' . $vs;
};
$nombresFuentes = implode(', ', array_map(static fn ($f) => ReporteCombinadoService::FUENTES[$f], array_keys($secciones)));
$resultadosMeta = ['conversaciones' => 'conversaciones de WhatsApp', 'leads' => 'clientes potenciales', 'interacciones' => 'interacciones', 'visitas' => 'visitas a destino'];
?>
<?= $view->renderPartial('pdf/portada', [
    'cliente' => $cliente,
    'subtitulo' => $nombre_reporte,
    'detalle' => $nombresFuentes . ' · ' . $cantidad_elegida . ' elemento' . ($cantidad_elegida === 1 ? '' : 's') . ' seleccionado' . ($cantidad_elegida === 1 ? '' : 's'),
    'desde' => $desde,
    'hasta' => $hasta,
    'generado_en' => $generado_en,
]) ?>
<style>
<?php require __DIR__ . '/anuncio_card_estilos.php'; ?>
    h3.campania-anuncios { font-size: 12pt; margin: 14pt 0 2pt; color: #1a1d24; }
    tr.grupo td { background: #f3f4fa; font-weight: bold; }
</style>

<?php if ($resumen['plataformas'] !== [] && $incluir('resumen_ejecutivo')): ?>
    <h2>Resumen</h2>
    <?php if ($total !== null): ?>
        <table class="kpi-row">
            <?php foreach (array_chunk([
                ['Inversión total', 'gasto', static fn ($v) => $fmtMoneda($v, $mon), null],
                ['Impresiones', 'impresiones', $fmtNum, true],
                ['Clics', 'clicks', $fmtNum, true],
                ['CTR', 'ctr', $fmtPct, true],
                ['CPC promedio', 'cpc', static fn ($v) => $fmtMoneda($v, $mon), false],
                ['CPM promedio', 'cpm', static fn ($v) => $fmtMoneda($v, $mon), false],
            ], 3) as $fila): ?>
                <tr>
                    <?php foreach ($fila as [$etiqueta, $clave, $formato, $subirEsBueno]): ?>
                        <td>
                            <div class="kpi-label"><?= $view->e($etiqueta) ?></div>
                            <div class="kpi-value"><?= $view->e($formato($total[$clave])) ?></div>
                            <div class="kpi-sub"><?= $view->e($variacion(Tendencia::variacion($total[$clave], $anterior[$clave] ?? null, $subirEsBueno))) ?></div>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php else: ?>
        <p class="muted">Las plataformas elegidas usan monedas distintas: la inversión se muestra por plataforma.</p>
    <?php endif; ?>

    <h2>Por plataforma</h2>
    <table>
        <thead><tr><th>Plataforma</th><th class="num">Camp.</th><th class="num">Inversión</th><th class="num">Impr.</th><th class="num">Clics</th><th class="num">CTR</th><th class="num">CPC</th><?php if ($incluir('resultados_por_tipo')): ?><th>Resultados</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($resumen['plataformas'] as $p): ?>
            <tr>
                <td><strong><?= $view->e($p['nombre']) ?></strong></td>
                <td class="num"><?= (int) $p['campanias'] ?></td>
                <td class="num"><?= $view->e($fmtMoneda($p['gasto'], $p['moneda'])) ?><br><span class="muted"><?= $view->e($variacion(Tendencia::variacion($p['gasto'], $p['anterior']['gasto'] ?? null, null))) ?></span></td>
                <td class="num"><?= $fmtNum($p['impresiones']) ?></td>
                <td class="num"><?= $fmtNum($p['clicks']) ?></td>
                <td class="num"><?= $fmtPct($p['ctr']) ?></td>
                <td class="num"><?= $view->e($fmtMoneda($p['cpc'], $p['moneda'])) ?></td>
                <?php if ($incluir('resultados_por_tipo')): ?><td><?= $view->e($fmtResultados($p['resultados'])) ?></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if ($incluir('evolucion_diaria') && $evolucion_inversion !== []): ?>
    <h2>Inversión diaria por plataforma</h2>
    <table>
        <thead><tr><th>Fecha</th>
            <?php foreach (ReporteCombinadoService::PUBLICITARIAS as $f): if (!isset($secciones[$f])) continue; ?>
                <th class="num"><?= $view->e(ReporteCombinadoService::FUENTES[$f]) ?></th>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($evolucion_inversion as $e): ?>
            <tr><td><?= $view->e(date('d/m/Y', strtotime((string) $e['fecha']))) ?></td>
                <?php foreach (ReporteCombinadoService::PUBLICITARIAS as $f): if (!isset($secciones[$f])) continue; ?>
                    <td class="num"><?= $view->e($fmtMoneda($e[$f], $secciones[$f]['moneda'])) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php foreach (ReporteCombinadoService::PUBLICITARIAS as $fuente):
    if (!isset($secciones[$fuente])) continue;
    $s = $secciones[$fuente];
    $monS = $s['moneda'];
    if (!$incluir('tabla_campanias') && !$incluir('grupos_y_anuncios')) continue;
?>
    <h2><?= $view->e(ReporteCombinadoService::FUENTES[$fuente]) ?></h2>
    <?php if ($s['campanias'] === []): ?>
        <p class="muted">Las campañas elegidas no tuvieron actividad en el período.</p>
    <?php elseif ($incluir('tabla_campanias')): ?>
        <table>
            <thead><tr><th>Campaña</th><th class="num">Inversión</th><th class="num">Impr.</th><th class="num">Clics</th><th class="num">CTR</th><th class="num">CPC</th><?php if ($incluir('resultados_por_tipo')): ?><th>Resultados</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($s['campanias'] as $c): ?>
                <tr>
                    <td><?= $view->e((string) $c['campania']) ?></td>
                    <td class="num"><?= $view->e($fmtMoneda($c['gasto'], $monS)) ?></td>
                    <td class="num"><?= $fmtNum($c['impresiones']) ?></td>
                    <td class="num"><?= $fmtNum($c['clicks']) ?></td>
                    <td class="num"><?= $fmtPct($c['ctr']) ?></td>
                    <td class="num"><?= $view->e($fmtMoneda($c['cpc'], $monS)) ?></td>
                    <?php if ($incluir('resultados_por_tipo')): ?><td><?= $view->e($fmtResultados($c['resultados'])) ?></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($incluir('grupos_y_anuncios')):
        foreach ($s['campanias'] as $c):
            $det = $s['detalle'][(int) $c['campania_id']] ?? null;
            if ($det === null) continue;
    ?>
        <h3 class="campania-anuncios"><?= $view->e((string) $c['campania']) ?></h3>

        <?php if ($fuente === 'meta'):
            $objetivoCam = (string) ObjetivoCampania::objetivoEfectivo('', (string) ($c['objetivo'] ?? ''));
        ?>
            <?php if ($det['resultados_por_tipo'] !== []): ?>
                <p class="muted">Resultados: <?= $view->e(implode(' · ', array_map(static fn ($r) => number_format((float) $r['cantidad'], 0, ',', '.') . ' ' . ($resultadosMeta[$r['tipo']] ?? $r['tipo'])
                    . ($r['costo'] !== null ? ' (' . $fmtMoneda($r['costo'], $monS) . ' c/u)' : ''), $det['resultados_por_tipo']))) ?></p>
            <?php endif; ?>
            <?php if ($det['adsets'] !== []): ?>
                <table>
                    <thead><tr><th>Grupo de anuncios</th><th class="num">Gasto</th><th class="num">Impr.</th><th class="num">Clics</th><th class="num">CTR</th><th class="num">Resultados</th><th class="num">Costo/res.</th></tr></thead>
                    <tbody>
                    <?php foreach ($det['adsets'] as $g):
                        $labelCorto = ObjetivoCampania::nombreCortoResultados((string) ObjetivoCampania::objetivoEfectivo(
                            (string) ($g['optimization_goal'] ?? ''), (string) ($g['objetivo_campania'] ?? ($c['objetivo'] ?? ''))
                        ));
                    ?>
                        <tr>
                            <td><?= $view->e((string) $g['adset_nombre']) ?></td>
                            <td class="num"><?= $view->e($fmtMoneda($g['gasto'], $monS)) ?></td>
                            <td class="num"><?= $fmtNum($g['impresiones']) ?></td>
                            <td class="num"><?= $fmtNum($g['clicks']) ?></td>
                            <td class="num"><?= $fmtPct($g['ctr']) ?></td>
                            <td class="num"><?= ((int) ($g['resultados'] ?? 0)) > 0 ? $fmtNum($g['resultados']) . ' ' . $view->e(mb_strtolower($labelCorto)) : '—' ?></td>
                            <td class="num"><?= $view->e($fmtMoneda($g['costo_por_resultado'] ?? null, $monS)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?= $view->renderPartial('pdf/anuncios_por_adset', [
                'adsets' => $det['adsets'],
                'anuncios_por_adset' => $det['anuncios_por_adset'],
                'mon' => $monS,
                'fmtMoneda' => static fn ($v) => $monS === 'PYG' ? number_format((float) ceil((float) $v), 0, ',', '.') : number_format((float) $v, 2, ',', '.'),
                'fmtNum' => $fmtNum,
                'fmtPct' => $fmtPct,
                'labelResultadosCorto' => ObjetivoCampania::nombreCortoResultados($objetivoCam),
                'ocultarConversaciones' => ObjetivoCampania::conversacionesEsRedundante($objetivoCam),
                'ocultarLeads' => ObjetivoCampania::leadsEsRedundante($objetivoCam),
            ]) ?>

        <?php elseif ($fuente === 'google_ads'):
            $anunciosPorGrupo = [];
            foreach ($det['anuncios'] as $a) {
                $anunciosPorGrupo[(int) $a['grupo_id']][] = $a;
            }
        ?>
            <p class="muted"><?= $view->e(EtiquetasGoogle::tipoCampania($c['tipo_canal'] ?? null)) ?> · resultado: conversiones</p>
            <?php if ($det['grupos'] === []): ?>
                <p class="muted">Sin grupos de anuncios con actividad<?= ($c['tipo_canal'] ?? '') === 'PERFORMANCE_MAX' ? ' (Performance Max no usa grupos de anuncios)' : '' ?>.</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>Grupo / anuncio</th><th class="num">Inversión</th><th class="num">Impr.</th><th class="num">Clics</th><th class="num">CTR</th><th class="num">CPC</th><th class="num">Conv.</th><th class="num">Costo/conv.</th></tr></thead>
                    <tbody>
                    <?php foreach ($det['grupos'] as $g): ?>
                        <tr class="grupo">
                            <td><?= $view->e((string) $g['grupo']) ?></td>
                            <td class="num"><?= $view->e($fmtMoneda($g['gasto'], $monS)) ?></td>
                            <td class="num"><?= $fmtNum($g['impresiones']) ?></td>
                            <td class="num"><?= $fmtNum($g['clicks']) ?></td>
                            <td class="num"><?= $fmtPct($g['ctr']) ?></td>
                            <td class="num"><?= $view->e($fmtMoneda($g['cpc'], $monS)) ?></td>
                            <td class="num"><?= $g['conversiones'] > 0 ? $fmtNum($g['conversiones']) : '—' ?></td>
                            <td class="num"><?= $view->e($fmtMoneda($g['costo_por_conversion'], $monS)) ?></td>
                        </tr>
                        <?php foreach ($anunciosPorGrupo[(int) $g['grupo_id']] ?? [] as $a):
                            $titulo = $a['titulos'] !== [] ? implode(' | ', array_slice($a['titulos'], 0, 3))
                                : ((string) ($a['nombre'] ?? '') !== '' ? (string) $a['nombre'] : 'Anuncio ' . EtiquetasGoogle::tipoAnuncio($a['tipo']));
                        ?>
                            <tr>
                                <td style="padding-left:6mm"><?= $view->e(mb_strimwidth($titulo, 0, 110, '…')) ?>
                                    <?php if ($a['descripciones'] !== []): ?><br><span class="muted"><?= $view->e(mb_strimwidth($a['descripciones'][0], 0, 120, '…')) ?></span><?php endif; ?>
                                    <br><span class="muted"><?= $view->e(EtiquetasGoogle::tipoAnuncio($a['tipo'])) ?></span></td>
                                <td class="num"><?= $view->e($fmtMoneda($a['gasto'], $monS)) ?></td>
                                <td class="num"><?= $fmtNum($a['impresiones']) ?></td>
                                <td class="num"><?= $fmtNum($a['clicks']) ?></td>
                                <td class="num"><?= $fmtPct($a['ctr']) ?></td>
                                <td class="num"><?= $view->e($fmtMoneda($a['cpc'], $monS)) ?></td>
                                <td class="num"><?= $a['conversiones'] > 0 ? $fmtNum($a['conversiones']) : '—' ?></td>
                                <td class="num"><?= $view->e($fmtMoneda($a['costo_por_conversion'], $monS)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

        <?php else:
            $r = $det['resultado'];
            $anunciosPorGrupo = [];
            foreach ($det['anuncios'] as $a) {
                $anunciosPorGrupo[(int) $a['grupo_id']][] = $a;
            }
        ?>
            <p class="muted">Objetivo: <?= $view->e(EtiquetasTiktok::objetivo($c['objetivo'] ?? null)) ?> · resultado: <?= $view->e(mb_strtolower($r['plural'])) ?></p>
            <?php foreach ($det['grupos'] as $g): ?>
                <div class="adset-block__header">
                    <?= $view->e((string) $g['grupo']) ?>
                    <span>&nbsp; <?= $view->e($fmtMoneda($g['gasto'], $monS)) ?> · <?= $fmtNum($g[$r['metrica']] ?? 0) ?> <?= $view->e(mb_strtolower($r['plural'])) ?></span>
                </div>
                <?php foreach ($anunciosPorGrupo[(int) $g['grupo_id']] ?? [] as $a):
                    $archivo = $view->archivoImagen($a['imagen_local'] ?? null);
                    $cantidad = (float) ($a[$r['metrica']] ?? 0);
                ?>
                    <table class="ad-card" autosize="1">
                        <tr>
                            <td class="ad-card__media" style="width:40mm">
                                <?php if ($archivo !== null): ?>
                                    <img src="<?= $view->e($archivo) ?>" alt="" style="max-width:38mm; max-height:68mm">
                                <?php else: ?>
                                    <div class="muted" style="padding-top:20mm"><?= !empty($a['video_id']) ? '&#9654; Video' : 'Sin vista previa' ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="ad-card__content">
                                <div class="ad-card__title"><?= $view->e((string) $a['nombre']) ?></div>
                                <?php if (!empty($a['texto'])): ?><div class="ad-card__copy"><?= $view->e(mb_strimwidth((string) $a['texto'], 0, 260, '…')) ?></div><?php endif; ?>
                                <table class="ad-card__metrics-table">
                                    <tr><th><?= $view->e($r['plural']) ?></th><td><?= $fmtNum($cantidad) ?></td><th>Costo por <?= $view->e($r['singular']) ?></th><td><?= $view->e($cantidad > 0 ? $fmtMoneda((float) $a['gasto'] / $cantidad, $monS) : '—') ?></td></tr>
                                    <tr><th>Inversión</th><td><?= $view->e($fmtMoneda($a['gasto'], $monS)) ?></td><th>Impresiones</th><td><?= $fmtNum($a['impresiones']) ?></td></tr>
                                    <tr><th>Clics</th><td><?= $fmtNum($a['clicks']) ?></td><th>CTR</th><td><?= $fmtPct($a['ctr']) ?></td></tr>
                                    <tr><th>Reproducciones</th><td><?= $fmtNum($a['reproducciones']) ?></td><th>Interacciones</th><td><?= $fmtNum($a['interacciones']) ?></td></tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endforeach; endif; ?>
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
    <?php if ($incluir('publicaciones') && $r['publicaciones'] !== []): ?>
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
// Resumen de la inversión: misma fórmula que partials/costos_campania.php
// (comisión 20% + IVA 10% sobre el subtotal), una tabla por moneda.
if ($incluir('costos')):
    foreach ($resumen['por_moneda'] as $monCosto => $gasto):
        if ((float) $gasto <= 0) continue;
        $comision = $gasto * 0.20;
        $subtotal = $gasto + $comision;
        $iva = $subtotal * 0.10;
?>
<h2>Resumen de la inversión<?= count($resumen['por_moneda']) > 1 ? ' en ' . $view->e((string) $monCosto) : '' ?></h2>
<table class="costos">
    <tbody>
        <tr><th>Costo neto</th><td class="num"><?= $view->e($fmtMoneda($gasto, (string) $monCosto)) ?></td></tr>
        <tr><th>Comisión agencia (20%)</th><td class="num"><?= $view->e($fmtMoneda($comision, (string) $monCosto)) ?></td></tr>
        <tr><th>Subtotal sin IVA</th><td class="num"><?= $view->e($fmtMoneda($subtotal, (string) $monCosto)) ?></td></tr>
        <tr><th>IVA (10%)</th><td class="num"><?= $view->e($fmtMoneda($iva, (string) $monCosto)) ?></td></tr>
        <tr class="total"><th>Total con IVA</th><td class="num"><?= $view->e($fmtMoneda($subtotal + $iva, (string) $monCosto)) ?></td></tr>
    </tbody>
</table>
<?php endforeach; endif; ?>

<?php if ($incluir('comentarios') && $comentarios !== null && trim($comentarios) !== ''): ?>
<h2>Comentarios estratégicos</h2>
<div style="white-space:pre-wrap;font-size:10pt;line-height:1.5"><?= $view->e($comentarios) ?></div>
<?php endif; ?>
