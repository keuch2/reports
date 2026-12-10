<?php
/**
 * PDF del informe web: mismos datos que la pantalla (AnaliticaWebService::datos).
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var array<string,mixed> $cliente
 * @var string $desde
 * @var string $hasta
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var array<string,mixed>|null $propiedad
 * @var array<string,mixed>|null $sitio
 * @var array<string,mixed>|null $ga4
 * @var string|null $error_ga4
 * @var array<string,mixed>|null $search_console
 * @var string|null $error_search_console
 * @var string|null $dominio
 * @var array<string,mixed>|null $revision
 * @var string|null $comentarios
 * @var string $generado_en
 */

use MisterCo\Reports\Domain\Tendencia;

require __DIR__ . '/../google/_analitica_formato.php';

$tabla = static function (array $cabeceras, array $filas) use ($view): string {
    if ($filas === []) {
        return '<p class="muted">Sin datos en el período.</p>';
    }
    $html = '<table><thead><tr>';
    foreach ($cabeceras as [$texto, $num]) {
        $html .= '<th' . ($num ? ' class="num"' : '') . '>' . $view->e($texto) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($filas as $fila) {
        $html .= '<tr>';
        foreach ($fila as $i => $celda) {
            $html .= '<td' . ($cabeceras[$i][1] ? ' class="num"' : '') . '>' . $celda . '</td>';
        }
        $html .= '</tr>';
    }

    return $html . '</tbody></table>';
};
$kpis = static function (array $items) use ($view, $variacionTexto): string {
    $html = '<table class="kpi-row">';
    foreach (array_chunk($items, 4) as $fila) {
        $html .= '<tr>';
        foreach ($fila as [$etiqueta, $valor, $d]) {
            $html .= '<td style="width:25%"><div class="kpi-label">' . $view->e($etiqueta) . '</div><div class="kpi-value">' . $view->e($valor) . '</div>'
                . ($d !== null ? '<div class="kpi-sub">' . $view->e($variacionTexto($d)) . '</div>' : '') . '</td>';
        }
        $html .= str_repeat('<td></td>', 4 - count($fila)) . '</tr>';
    }

    return $html . '</table>';
};
$pag = static fn (string $ruta, string $titulo = ''): string => ($titulo !== '' && $titulo !== '(not set)' ? $view->e($recortar($titulo, 55)) . '<br>' : '')
    . '<span class="muted">' . $view->e($recortar($ruta, 70)) . '</span>';
$t = $ga4['totales']['actual'] ?? [];
$ta = $ga4['totales']['anterior'] ?? [];
?>
<?= $view->renderPartial('pdf/portada', [
    'cliente' => $cliente,
    'subtitulo' => 'Informe web',
    'detalle' => trim(($propiedad['nombre'] ?? '') . ($sitio !== null ? ' · ' . $sitio['site_url'] : '')),
    'desde' => $desde,
    'hasta' => $hasta,
    'generado_en' => $generado_en,
]) ?>

<?php if ($error_ga4): ?><p class="muted">Google Analytics no respondió: <?= $view->e($error_ga4) ?></p><?php endif; ?>
<?php if ($error_search_console): ?><p class="muted">Search Console no respondió: <?= $view->e($error_search_console) ?></p><?php endif; ?>

<?php if ($ga4 !== null):
    $c = $ga4['contactos'];
    $canalesTotal = max(1, array_sum(array_column($ga4['canales'], 'sessions')));
    $dispositivosTotal = max(1, array_sum(array_column($ga4['dispositivos'], 'sessions')));
?>
<h2>Tráfico de la web</h2>
<?= $kpis([
    ['Usuarios', $fmtNum($t['totalUsers'] ?? null), Tendencia::variacion($t['totalUsers'] ?? null, $ta['totalUsers'] ?? null, true)],
    ['Usuarios nuevos', $fmtNum($t['newUsers'] ?? null), Tendencia::variacion($t['newUsers'] ?? null, $ta['newUsers'] ?? null, true)],
    ['Sesiones', $fmtNum($t['sessions'] ?? null), Tendencia::variacion($t['sessions'] ?? null, $ta['sessions'] ?? null, true)],
    ['Visualizaciones', $fmtNum($t['screenPageViews'] ?? null), Tendencia::variacion($t['screenPageViews'] ?? null, $ta['screenPageViews'] ?? null, true)],
    ['Tasa de interacción', $fmtTasa($t['engagementRate'] ?? null), Tendencia::variacion($t['engagementRate'] ?? null, $ta['engagementRate'] ?? null, true)],
    ['Tasa de rebote', $fmtTasa($t['bounceRate'] ?? null), Tendencia::variacion($t['bounceRate'] ?? null, $ta['bounceRate'] ?? null, false)],
    ['Duración media de sesión', $fmtDur($t['averageSessionDuration'] ?? null), Tendencia::variacion($t['averageSessionDuration'] ?? null, $ta['averageSessionDuration'] ?? null, true)],
    ['Eventos clave', $fmtNum($t['keyEvents'] ?? null), Tendencia::variacion($t['keyEvents'] ?? null, $ta['keyEvents'] ?? null, true)],
]) ?>

<p><strong>Evolución mensual</strong></p>
<?= $tabla([['Mes', false], ['Usuarios', true], ['Sesiones', true], ['Visualizaciones', true]],
    array_map(static fn ($x) => [$view->e($fmtMes((string) $x['mes'])), $fmtNum($x['totalUsers']), $fmtNum($x['sessions']), $fmtNum($x['screenPageViews'])], $ga4['mensual'])) ?>

<p><strong>Fuentes de tráfico</strong></p>
<?= $tabla([['Fuente', false], ['Sesiones', true], ['%', true], ['Usuarios', true], ['Interacción', true], ['Eventos clave', true]],
    array_map(static fn ($x) => [$view->e($x['canal']), $fmtNum($x['sessions']), $fmtPct($x['sessions'] / $canalesTotal * 100), $fmtNum($x['totalUsers']), $fmtTasa($x['engagementRate']), $fmtNum($x['keyEvents'])], $ga4['canales'])) ?>

<p><strong>Dispositivos</strong></p>
<?= $tabla([['Dispositivo', false], ['Sesiones', true], ['%', true], ['Interacción', true], ['Duración media', true]],
    array_map(static fn ($x) => [$view->e($x['dispositivo']), $fmtNum($x['sessions']), $fmtPct($x['sessions'] / $dispositivosTotal * 100), $fmtTasa($x['engagementRate']), $fmtDur($x['averageSessionDuration'])], $ga4['dispositivos'])) ?>

<p><strong>Ciudades</strong></p>
<?= $tabla([['Ciudad', false], ['Región', false], ['Usuarios', true], ['Sesiones', true]],
    array_map(static fn ($x) => [$view->e($x['ciudad']), $view->e($x['region']), $fmtNum($x['totalUsers']), $fmtNum($x['sessions'])], $ga4['ciudades'])) ?>

<h2>Rendimiento de páginas y contenidos</h2>
<p><strong>Páginas más visitadas</strong></p>
<?= $tabla([['Página', false], ['Vistas', true], ['Usuarios', true], ['Tiempo medio', true], ['Ev. clave', true]],
    array_map(static fn ($p) => [$pag($p['pagina'], $p['titulo']), $fmtNum($p['vistas']), $fmtNum($p['usuarios']), $fmtDur($p['tiempo_medio']), $fmtNum($p['conversiones'])], $ga4['paginas']['mas_vistas'])) ?>

<p><strong>Secciones más consultadas</strong> <span class="muted">(marcas, divisiones, productos o modelos según la dirección)</span></p>
<?= $tabla([['Sección', false], ['Vistas', true]], array_map(static fn ($s) => [$view->e($s['seccion']), $fmtNum($s['vistas'])],
    array_merge(array_slice($ga4['paginas']['secciones']['nivel1'], 0, 8), array_slice($ga4['paginas']['secciones']['nivel2'], 0, 10)))) ?>

<p><strong>Principales páginas de entrada</strong></p>
<?= $tabla([['Página', false], ['Sesiones', true], ['Interacción', true], ['Rebote', true]],
    array_map(static fn ($e) => [$pag($e['pagina']), $fmtNum($e['sessions']), $fmtTasa($e['engagementRate']), $fmtTasa($e['bounceRate'])], array_slice($ga4['entradas'], 0, 12))) ?>

<p><strong>Páginas que crecieron</strong> <span class="muted">(<?= $view->e($vs) ?>)</span></p>
<?= $tabla([['Página', false], ['Antes', true], ['Ahora', true], ['Cambio', true]],
    array_map(static fn ($v) => [$pag($v['pagina'], $v['titulo'] ?? ''), $fmtNum($v['antes']), $fmtNum($v['vistas']), $v['cambio_pct'] !== null ? '+' . $fmtPct($v['cambio_pct']) : 'nueva'], $ga4['paginas']['suben'])) ?>

<p><strong>Páginas que cayeron</strong></p>
<?= $tabla([['Página', false], ['Antes', true], ['Ahora', true], ['Cambio', true]],
    array_map(static fn ($v) => [$pag($v['pagina'], $v['titulo'] ?? ''), $fmtNum($v['antes']), $fmtNum($v['vistas']), '-' . $fmtPct(abs((float) $v['cambio_pct']))], $ga4['paginas']['bajan'])) ?>

<p><strong>Contenidos con poco tráfico</strong> <span class="muted">(candidatos a actualizar o darles visibilidad)</span></p>
<?= $tabla([['Página', false], ['Vistas', true], ['Tiempo medio', true]],
    array_map(static fn ($p) => [$pag($p['pagina'], $p['titulo']), $fmtNum($p['vistas']), $fmtDur($p['tiempo_medio'])], $ga4['paginas']['menos_vistas'])) ?>

<h2>Navegación y comportamiento</h2>
<p><strong>Recorridos más frecuentes</strong></p>
<?= $tabla([['Desde', false], ['Hacia', false], ['Veces', true]],
    array_map(static fn ($r) => [$view->e($recortar($r['desde'], 45)), $view->e($recortar($r['hacia'], 45)), $fmtNum($r['veces'])], $ga4['recorridos'])) ?>

<p><strong>Páginas con más abandono</strong> <span class="muted">(entradas donde más usuarios se van sin interactuar)</span></p>
<?= $tabla([['Página', false], ['Sesiones', true], ['Rebote', true]],
    array_map(static fn ($e) => [$pag($e['pagina']), $fmtNum($e['sessions']), $fmtTasa($e['bounceRate'])], $ga4['abandono'])) ?>

<p><strong>Búsquedas dentro de la web</strong></p>
<?= $ga4['busquedas'] === [] ? '<p class="muted">No se registraron búsquedas internas.</p>'
    : $tabla([['Término', false], ['Veces', true]], array_map(static fn ($b) => [$view->e($b['termino']), $fmtNum($b['veces'])], $ga4['busquedas'])) ?>


<h2>Contactos y conversiones</h2>
<?= $kpis(array_merge(
    [['Contactos totales', $fmtNum($c['total']), null]],
    array_map(static fn ($x) => [$x['nombre'], $fmtNum($x['total']), null], $c['tipos']),
    $c['formularios']['iniciados'] > 0 ? [['Formularios iniciados → enviados', $fmtNum($c['formularios']['iniciados']) . ' → ' . $fmtNum($c['formularios']['enviados']), null]] : [],
)) ?>
<?php if ($c['sin_medir'] !== []): ?>
    <p class="muted">No se miden en este sitio: <?= $view->e(implode(', ', $c['sin_medir'])) ?>. Se pueden medir configurando eventos en Google Tag Manager.</p>
<?php endif; ?>

<p><strong>Páginas que generan más contactos</strong></p>
<?= $tabla([['Página', false], ['Contactos', true]], array_map(static fn ($p) => [$pag($p['pagina']), $fmtNum($p['total'])], $c['paginas'])) ?>

<p><strong>Fuentes que generan más contactos</strong></p>
<?= $tabla([['Fuente', false], ['Contactos', true]], array_map(static fn ($x) => [$view->e($x['canal']), $fmtNum($x['total'])], $c['canales'])) ?>

<p><strong>Páginas con visitas pero sin ninguna acción</strong></p>
<?= $tabla([['Página', false], ['Vistas', true], ['Tiempo medio', true]],
    array_map(static fn ($p) => [$pag($p['pagina'], $p['titulo']), $fmtNum($p['vistas']), $fmtDur($p['tiempo_medio'])], $ga4['paginas']['sin_accion'])) ?>
<?php endif; ?>

<?php if ($search_console !== null):
    $sc = $search_console;
    $st = $sc['totales']['actual'];
    $sta = $sc['totales']['anterior'];
    $marca = $sc['marca'];
    $totalClics = max(1, $marca['marca']['clics'] + $marca['generica']['clics']);
?>
<h2>Posicionamiento en Google</h2>
<p class="muted">Search Console · <?= $view->e($sc['sitio']) ?> · Google publica estos datos con 2 a 3 días de demora.</p>
<?= $kpis([
    ['Clics desde Google', $fmtNum($st['clics']), Tendencia::variacion($st['clics'], $sta['clics'], true)],
    ['Impresiones', $fmtNum($st['impresiones']), Tendencia::variacion($st['impresiones'], $sta['impresiones'], true)],
    ['CTR', $fmtPct($st['ctr']), Tendencia::variacion($st['ctr'], $sta['ctr'], true)],
    ['Posición media', $fmtDec($st['posicion']), Tendencia::variacion($st['posicion'], $sta['posicion'], false)],
]) ?>

<p><strong>Búsquedas de marca y genéricas</strong> <span class="muted">(de marca: contienen <?= $view->e($marca['terminos'] === [] ? '—' : implode(', ', $marca['terminos'])) ?>)</span></p>
<?= $tabla([['Tipo', false], ['Consultas', true], ['Clics', true], ['% clics', true], ['Impresiones', true]], [
    ['De marca', $fmtNum($marca['marca']['consultas']), $fmtNum($marca['marca']['clics']), $fmtPct($marca['marca']['clics'] / $totalClics * 100), $fmtNum($marca['marca']['impresiones'])],
    ['Genéricas', $fmtNum($marca['generica']['consultas']), $fmtNum($marca['generica']['clics']), $fmtPct($marca['generica']['clics'] / $totalClics * 100), $fmtNum($marca['generica']['impresiones'])],
]) ?>

<p><strong>Principales búsquedas</strong></p>
<?= $tabla([['Búsqueda', false], ['Clics', true], ['Impresiones', true], ['CTR', true], ['Posición', true]],
    array_map(static fn ($q) => [$view->e($q['consulta']) . ($q['marca'] ? ' (marca)' : ''), $fmtNum($q['clics']), $fmtNum($q['impresiones']), $fmtPct($q['ctr']), $fmtDec($q['posicion'])], array_slice($sc['consultas'], 0, 25))) ?>

<p><strong>Páginas con más impresiones y clics</strong></p>
<?= $tabla([['Página', false], ['Clics', true], ['Impresiones', true], ['CTR', true], ['Posición', true]],
    array_map(static fn ($p) => [$view->e($recortar((string) preg_replace('#^https?://[^/]+#', '', $p['pagina']) ?: '/', 70)), $fmtNum($p['clics']), $fmtNum($p['impresiones']), $fmtPct($p['ctr']), $fmtDec($p['posicion'])], array_slice($sc['paginas'], 0, 15))) ?>

<p><strong>Muchas impresiones, pocos clics</strong> <span class="muted">(revisar títulos y descripciones)</span></p>
<?= $tabla([['Búsqueda', false], ['Impresiones', true], ['CTR', true], ['Posición', true]],
    array_map(static fn ($q) => [$view->e($q['consulta']), $fmtNum($q['impresiones']), $fmtPct($q['ctr']), $fmtDec($q['posicion'])], $sc['pocos_clics'])) ?>

<p><strong>Oportunidades de posicionamiento</strong> <span class="muted">(búsquedas genéricas en posiciones 8 a 30)</span></p>
<?= $tabla([['Búsqueda', false], ['Impresiones', true], ['Posición', true], ['Clics', true]],
    array_map(static fn ($q) => [$view->e($q['consulta']), $fmtNum($q['impresiones']), $fmtDec($q['posicion']), $fmtNum($q['clics'])], $sc['bajo_posicionamiento'])) ?>
<?php endif; ?>

<?php if ($revision !== null || $ga4 !== null):
    $rev = $revision;
    $velocidad = $rev['velocidad'] ?? [];
?>
<h2>Funcionamiento técnico</h2>
<?php if ($rev !== null):
    $puntajes = array_values(array_filter(array_column($velocidad, 'puntaje'), static fn ($p) => $p !== null));
    $puntajeMedio = $puntajes !== [] ? (int) round(array_sum($puntajes) / count($puntajes)) : null;
?>
<?php if (($aviso = $avisoInicio($rev['inicio_con_error'])) !== null): ?>
<p><strong>Atención:</strong> <?= $view->e($aviso) ?></p>
<?php endif; ?>
<p class="muted">Revisión del <?= $view->e(date('d/m/Y', strtotime($rev['finalizada_en']))) ?> de <?= $view->e((string) $dominio) ?>: <?= $fmtNum($rev['paginas_revisadas']) ?> páginas del sitio y <?= $fmtNum($rev['externos_revisados']) ?> enlaces a otros sitios; velocidad medida con Google PageSpeed simulando un celular.</p>
<?= $kpis([
    ['Velocidad en celulares', $puntajeMedio !== null ? $puntajeMedio . '/100 · ' . $nivelPuntaje($puntajeMedio)[1] : '—', null],
    ['Páginas 404 o con error', $fmtNum($rev['rotos_internos']), null],
    ['Enlaces rotos a otros sitios', $fmtNum($rev['rotos_externos']), null],
    ['Respuesta media del servidor', $fmtSeg($rev['tiempo_medio_ms']), null],
]) ?>

<?php if ($velocidad !== []): ?>
<p><strong>Velocidad de carga en celulares</strong> <span class="muted">(90+ rápida, 50–89 mejorable, menos de 50 lenta)</span></p>
<?= $tabla([['Página', false], ['Puntaje', true], ['Contenido principal', true], ['Bloqueo', true], ['Estabilidad', true], ['Usuarios reales', false]],
    array_map(static fn ($v) => [$view->e($recortar($rutaDe($v['url']), 60)), ($v['puntaje'] ?? '—') . ' · ' . $nivelPuntaje($v['puntaje'])[1],
        $fmtSeg($v['lcp_ms']), $fmtSeg($v['tbt_ms']), $fmtCls($v['cls']), $v['campo'] !== null ? $categoriaCampo($v['campo']['categoria']) : '—'], $velocidad)) ?>
<?php $mejoras = $mejorasSitio($velocidad); if ($mejoras !== []): ?>
<p><strong>Qué mejorar para que cargue más rápido</strong></p>
<?= $tabla([['Recomendación de Google', false], ['Páginas', true], ['Ahorro estimado', true]],
    array_map(static fn ($m) => [$view->e($m['titulo']), $fmtNum($m['paginas']), $m['ahorro_ms'] > 0 ? $fmtSeg($m['ahorro_ms']) : '—'], $mejoras)) ?>
<?php endif; ?>
<?php endif; ?>

<p><strong>Páginas que no existen y enlaces rotos</strong></p>
<?= $rev['rotos'] === [] ? '<p class="muted">No se encontraron enlaces rotos.</p>' : $tabla([['Enlace roto', false], ['Problema', false], ['Dónde está', false]],
    array_map(static fn ($r) => [$view->e($recortar($r['tipo'] === 'pagina' ? $rutaDe($r['url']) : $r['url'], 60)), $view->e($estadoHttp($r)),
        $r['encontrada_en'] ? $view->e($recortar($rutaDe($r['encontrada_en']), 45)) : 'Página clave'], array_slice($rev['rotos'], 0, 40))) ?>

<?php if ($rev['lentas'] !== []): ?>
<p><strong>Páginas lentas</strong> <span class="muted">(el servidor tardó más de 1,5 s)</span></p>
<?= $tabla([['Página', false], ['Tiempo de respuesta', true]], array_map(static fn ($l) => [$view->e($recortar($rutaDe($l['url']), 70)), $fmtSeg($l['tiempo_ms'])], $rev['lentas'])) ?>
<?php endif; ?>
<?php endif; ?>

<?php if ($ga4 !== null): ?>
<p><strong>Páginas de error que vieron los usuarios</strong> <span class="muted">(Analytics, en el período)</span></p>
<?= $ga4['errores'] === [] ? '<p class="muted">Ningún usuario llegó a una página de error en el período.</p>' : $tabla([['Dirección pedida', false], ['Visitas', true], ['Llegaron desde', false]],
    array_map(static fn ($e) => [$view->e($recortar($e['pagina'], 55)), $fmtNum($e['vistas']), $view->e($e['desde'] !== '' ? $recortar($e['desde'], 45) : 'Directo o desconocido')], $ga4['errores'])) ?>

<p><strong>Navegadores y dispositivos</strong> <span class="muted">(⚠ interacción muy baja: posible problema de visualización)</span></p>
<?= $tabla([['Navegador', false], ['Dispositivo', false], ['Sesiones', true], ['Interacción', true]],
    array_map(static fn ($n) => [($n['alerta'] ? '⚠ ' : '') . $view->e($n['navegador']), $view->e((string) $n['dispositivo']), $fmtNum($n['sessions']), $fmtTasa($n['engagementRate'])], array_slice($ga4['navegadores'], 0, 10))) ?>
<?php endif; ?>
<?php endif; ?>

<?php if ($comentarios !== null && trim($comentarios) !== ''): ?>
<h2>Comentarios estratégicos</h2>
<div style="white-space:pre-wrap;font-size:10pt;line-height:1.5"><?= $view->e($comentarios) ?></div>
<?php endif; ?>
