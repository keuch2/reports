<?php
/**
 * Informe web del cliente (cliente y vista previa del admin): Google Analytics 4
 * (tráfico, páginas, navegación, contactos) y Search Console (posicionamiento).
 * Datos de AnaliticaWebService::datos(), consultados en vivo con caché.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array<string,mixed> $cliente
 * @var bool $es_admin
 * @var string $base
 * @var array<string,bool> $fuentes
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 * @var list<array<string,mixed>> $propiedades
 * @var array<string,mixed>|null $propiedad
 * @var list<array<string,mixed>> $sitios
 * @var array<string,mixed>|null $sitio
 * @var array<string,mixed>|null $ga4
 * @var string|null $error_ga4
 * @var array<string,mixed>|null $search_console
 * @var string|null $error_search_console
 * @var string|null $dominio
 * @var array<string,mixed>|null $revision
 * @var bool $revision_en_curso
 */

use MisterCo\Reports\Domain\Tendencia;

require __DIR__ . '/_analitica_formato.php';

$delta = static function (?array $d) use ($view, $vs): string {
    if ($d === null) {
        return '';
    }

    return '<span class="delta ' . $d['clase'] . '" title="' . $view->e($vs) . '">'
        . ($d['flecha'] !== '=' ? '<span aria-hidden="true">' . $d['flecha'] . '</span> ' : '')
        . $view->e($d['texto']) . '<span class="sr-only"> ' . $view->e($vs) . '</span></span>';
};
$extra = array_filter(['propiedad' => $propiedad['id'] ?? null, 'sitio' => $sitio['id'] ?? null]);
$query = http_build_query($extra + ($periodo->esRango ? ['desde' => $periodo->desde, 'hasta' => $periodo->hasta] : ['mes' => $periodo->mes]));
$t = $ga4['totales']['actual'] ?? [];
$ta = $ga4['totales']['anterior'] ?? [];
$secciones = array_filter([
    'trafico' => $ga4 !== null ? 'Tráfico' : null,
    'paginas' => $ga4 !== null ? 'Páginas y contenidos' : null,
    'navegacion' => $ga4 !== null ? 'Navegación' : null,
    'contactos' => $ga4 !== null ? 'Contactos' : null,
    'posicionamiento' => $search_console !== null ? 'Posicionamiento en Google' : null,
    'tecnico' => $ga4 !== null || $dominio !== null ? 'Funcionamiento técnico' : null,
]);
$tabla = static function (array $cabeceras, array $filas) use ($view): string {
    $html = '<div class="tabla-scroll"><table class="table table--datos"><thead><tr>';
    foreach ($cabeceras as [$texto, $num]) {
        $html .= '<th scope="col"' . ($num ? ' class="num"' : '') . '>' . $view->e($texto) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($filas as $fila) {
        $html .= '<tr>';
        foreach ($fila as $i => $celda) {
            $html .= '<td' . ($cabeceras[$i][1] ? ' class="num"' : '') . '>' . $celda . '</td>';
        }
        $html .= '</tr>';
    }

    return $html . '</tbody></table></div>';
};
$pagina = static fn (string $ruta, string $titulo = ''): string =>($titulo !== '' && $titulo !== '(not set)'
    ? '<strong>' . $view->e($recortar($titulo, 60)) . '</strong><br>' : '') . '<small class="muted">' . $view->e($recortar($ruta, 80)) . '</small>';
?>
<?= $view->renderPartial('partials/encabezado_cliente', [
    'usuario' => $usuario, 'cliente' => $cliente, 'es_admin' => $es_admin,
    'seccion' => 'analytics', 'descripcion' => 'Vista previa del informe web',
]) ?>

<section class="shell__body">
    <?= $view->renderPartial('partials/pestanas_dashboard', ['es_admin' => $es_admin, 'cliente_id' => (int) $cliente['id'], 'fuentes' => $fuentes,
        'activa' => 'analytics', 'periodo' => $periodo,
    ]) ?>

    <div class="page-header">
        <div class="page-header__texto">
            <span class="page-header__eyebrow">Informe web · Google Analytics<?= $search_console !== null ? ' y Search Console' : '' ?></span>
            <h1><?= $view->e((string) ($propiedad['nombre'] ?? $sitio['site_url'] ?? 'Sitio web')) ?></h1>
            <p class="page-header__sub"><?= $view->e($periodo->etiqueta()) ?><?= $sitio !== null ? ' · ' . $view->e((string) $sitio['site_url']) : '' ?></p>
        </div>
        <div class="page-header__acciones">
            <form method="POST" action="<?= $view->url($base . '/actualizar') ?>">
                <?= $view->csrfField() ?>
                <?php foreach ($extra + ($periodo->esRango ? ['desde' => $periodo->desde, 'hasta' => $periodo->hasta] : ['mes' => (string) $periodo->mes]) as $k => $v): ?>
                    <input type="hidden" name="<?= $view->e((string) $k) ?>" value="<?= $view->e((string) $v) ?>">
                <?php endforeach; ?>
                <button type="submit" class="btn btn--secondary" title="Los datos se guardan hasta 24 h: esto los vuelve a pedir a Google"><?= $view->icono('importar', 16) ?> Actualizar datos</button>
            </form>
            <a href="<?= $view->e($view->url($base . '/reporte') . '?' . $query) ?>" class="btn btn--primary"><?= $view->icono('descargar', 16) ?> Exportar PDF</a>
        </div>
    </div>

    <?php if (count($propiedades) > 1 || count($sitios) > 1): ?>
        <form method="GET" action="<?= $view->url($base) ?>" class="filtro-periodo" style="margin-bottom:0.75rem">
            <?php if ($periodo->esRango): ?>
                <input type="hidden" name="desde" value="<?= $view->e($periodo->desde) ?>"><input type="hidden" name="hasta" value="<?= $view->e($periodo->hasta) ?>">
            <?php else: ?>
                <input type="hidden" name="mes" value="<?= $view->e((string) $periodo->mes) ?>">
            <?php endif; ?>
            <?php if (count($propiedades) > 1): ?>
                <label class="field"><span class="field__label">Sitio (Analytics)</span>
                    <select class="field__input field__input--compacto" name="propiedad" data-autoenviar>
                        <?php foreach ($propiedades as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) ($propiedad['id'] ?? 0) ? 'selected' : '' ?>><?= $view->e((string) $p['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <?php if (count($sitios) > 1): ?>
                <label class="field"><span class="field__label">Search Console</span>
                    <select class="field__input field__input--compacto" name="sitio" data-autoenviar>
                        <?php foreach ($sitios as $s): ?>
                            <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) ($sitio['id'] ?? 0) ? 'selected' : '' ?>><?= $view->e((string) $s['site_url']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?= $view->renderPartial('partials/filtro_periodo', [
        'action' => $view->url($base),
        'periodo' => $periodo,
        'meses_disponibles' => $meses_disponibles,
        'parametros_extra' => $extra,
    ]) ?>

    <?php if ($error_ga4): ?><div class="alert alert--error">Google Analytics: <?= $view->e($error_ga4) ?></div><?php endif; ?>
    <?php if ($error_search_console): ?><div class="alert alert--error">Search Console: <?= $view->e($error_search_console) ?></div><?php endif; ?>

    <?php if (count($secciones) > 1): ?>
        <nav class="tabs" aria-label="Secciones del informe" style="margin-top:1rem">
            <?php foreach ($secciones as $ancla => $nombre): ?>
                <a href="#<?= $ancla ?>" class="tabs__item"><?= $view->e($nombre) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($ga4 !== null):
        $canalesTotal = max(1, array_sum(array_column($ga4['canales'], 'sessions')));
        $dispositivosTotal = max(1, array_sum(array_column($ga4['dispositivos'], 'sessions')));
        $c = $ga4['contactos'];
    ?>
        <h2 id="trafico" style="margin-top:1.5rem">Tráfico de la web</h2>
        <section class="indicadores" aria-label="Tráfico">
            <?php foreach ([
                ['Usuarios', 'totalUsers', $fmtNum, true], ['Usuarios nuevos', 'newUsers', $fmtNum, true],
                ['Sesiones', 'sessions', $fmtNum, true], ['Visualizaciones', 'screenPageViews', $fmtNum, true],
                ['Tasa de interacción', 'engagementRate', $fmtTasa, true], ['Tasa de rebote', 'bounceRate', $fmtTasa, false],
                ['Duración media de sesión', 'averageSessionDuration', $fmtDur, true], ['Eventos clave', 'keyEvents', $fmtNum, true],
            ] as [$etiqueta, $clave, $formato, $subirEsBueno]): ?>
                <div class="indicador">
                    <span class="indicador__label"><?= $view->e($etiqueta) ?></span>
                    <span class="indicador__valor"><?= $view->e($formato($t[$clave] ?? null)) ?></span>
                    <?= $delta(Tendencia::variacion($t[$clave] ?? null, $ta[$clave] ?? null, $subirEsBueno)) ?>
                </div>
            <?php endforeach; ?>
        </section>

        <?php if (count($ga4['mensual']) > 1): ?>
            <section class="card grafico">
                <div class="card__cabecera"><div><h2>Evolución mensual</h2><p class="muted">Usuarios, sesiones y visualizaciones de los últimos 13 meses</p></div></div>
                <div class="grafico__lienzo"><canvas id="grafico-mensual" role="img" aria-label="Evolución mensual de usuarios, sesiones y visualizaciones"></canvas></div>
            </section>
        <?php endif; ?>

        <section class="card card--tabla">
            <div class="card__cabecera"><h2>Fuentes de tráfico</h2></div>
            <?= $tabla([['Fuente', false], ['Sesiones', true], ['% del total', true], ['Usuarios', true], ['Tasa de interacción', true], ['Eventos clave', true]],
                array_map(static fn ($x) => [$view->e($x['canal']), $fmtNum($x['sessions']), $fmtPct($x['sessions'] / $canalesTotal * 100), $fmtNum($x['totalUsers']), $fmtTasa($x['engagementRate']), $fmtNum($x['keyEvents'])], $ga4['canales'])) ?>
            <details style="margin-top:0.75rem"><summary class="muted" style="cursor:pointer">Detalle por fuente / medio</summary>
                <?= $tabla([['Fuente / medio', false], ['Sesiones', true], ['Usuarios', true], ['Eventos clave', true]],
                    array_map(static fn ($x) => [$view->e($x['fuente']), $fmtNum($x['sessions']), $fmtNum($x['totalUsers']), $fmtNum($x['keyEvents'])], $ga4['fuentes'])) ?>
            </details>
        </section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><h2>Dispositivos</h2></div>
                <?= $tabla([['Dispositivo', false], ['Sesiones', true], ['%', true], ['Interacción', true], ['Duración media', true]],
                    array_map(static fn ($x) => [$view->e($x['dispositivo']), $fmtNum($x['sessions']), $fmtPct($x['sessions'] / $dispositivosTotal * 100), $fmtTasa($x['engagementRate']), $fmtDur($x['averageSessionDuration'])], $ga4['dispositivos'])) ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><h2>Ciudades</h2></div>
                <?= $tabla([['Ciudad', false], ['Usuarios', true], ['Sesiones', true]],
                    array_map(static fn ($x) => [$view->e($x['ciudad']) . ($x['region'] !== '' ? '<br><small class="muted">' . $view->e($x['region']) . '</small>' : ''), $fmtNum($x['totalUsers']), $fmtNum($x['sessions'])], $ga4['ciudades'])) ?>
            </section>
        </div>

        <h2 id="paginas" style="margin-top:1.5rem">Rendimiento de páginas y contenidos</h2>
        <section class="card card--tabla">
            <div class="card__cabecera"><div><h2>Páginas más visitadas</h2><p class="muted">Tiempo medio = tiempo de interacción por visualización</p></div></div>
            <?= $tabla([['Página', false], ['Visualizaciones', true], ['Usuarios', true], ['Tiempo medio', true], ['Eventos clave', true]],
                array_map(static fn ($p) => [$pagina($p['pagina'], $p['titulo']), $fmtNum($p['vistas']), $fmtNum($p['usuarios']), $fmtDur($p['tiempo_medio']), $fmtNum($p['conversiones'])], $ga4['paginas']['mas_vistas'])) ?>
        </section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Secciones más consultadas</h2><p class="muted">Agrupadas por la dirección: marcas, divisiones, productos o modelos</p></div></div>
                <?= $tabla([['Sección', false], ['Visualizaciones', true]],
                    array_map(static fn ($s) => ['<code>' . $view->e($s['seccion']) . '</code>', $fmtNum($s['vistas'])], array_slice($ga4['paginas']['secciones']['nivel1'], 0, 10))) ?>
                <?php if ($ga4['paginas']['secciones']['nivel2'] !== []): ?>
                    <details style="margin-top:0.75rem"><summary class="muted" style="cursor:pointer">Segundo nivel (p. ej. marca o producto dentro de una sección)</summary>
                        <?= $tabla([['Sección', false], ['Visualizaciones', true]],
                            array_map(static fn ($s) => ['<code>' . $view->e($s['seccion']) . '</code>', $fmtNum($s['vistas'])], $ga4['paginas']['secciones']['nivel2'])) ?>
                    </details>
                <?php endif; ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Páginas de entrada</h2><p class="muted">Por dónde ingresan los usuarios</p></div></div>
                <?= $tabla([['Página', false], ['Sesiones', true], ['Interacción', true], ['Rebote', true]],
                    array_map(static fn ($e) => [$pagina($e['pagina']), $fmtNum($e['sessions']), $fmtTasa($e['engagementRate']), $fmtTasa($e['bounceRate'])], array_slice($ga4['entradas'], 0, 15))) ?>
            </section>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Páginas que crecieron</h2><p class="muted"><?= $view->e($vs) ?></p></div></div>
                <?= $ga4['paginas']['suben'] === [] ? '<p class="muted">Sin cambios relevantes.</p>' : $tabla([['Página', false], ['Antes', true], ['Ahora', true], ['Cambio', true]],
                    array_map(static fn ($v) => [$pagina($v['pagina'], $v['titulo'] ?? ''), $fmtNum($v['antes']), $fmtNum($v['vistas']), '<span class="delta delta--bien">▲ ' . ($v['cambio_pct'] !== null ? $fmtPct($v['cambio_pct']) : 'nueva') . '</span>'], $ga4['paginas']['suben'])) ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Páginas que cayeron</h2><p class="muted"><?= $view->e($vs) ?></p></div></div>
                <?= $ga4['paginas']['bajan'] === [] ? '<p class="muted">Sin caídas relevantes.</p>' : $tabla([['Página', false], ['Antes', true], ['Ahora', true], ['Cambio', true]],
                    array_map(static fn ($v) => [$pagina($v['pagina'], $v['titulo'] ?? ''), $fmtNum($v['antes']), $fmtNum($v['vistas']), '<span class="delta delta--mal">▼ ' . $fmtPct(abs((float) $v['cambio_pct'])) . '</span>'], $ga4['paginas']['bajan'])) ?>
            </section>
        </div>

        <section class="card card--tabla">
            <div class="card__cabecera"><div><h2>Contenidos con poco tráfico</h2><p class="muted">Candidatos a actualizar, darles más visibilidad o replantearlos</p></div></div>
            <?= $tabla([['Página', false], ['Visualizaciones', true], ['Tiempo medio', true]],
                array_map(static fn ($p) => [$pagina($p['pagina'], $p['titulo']), $fmtNum($p['vistas']), $fmtDur($p['tiempo_medio'])], $ga4['paginas']['menos_vistas'])) ?>
        </section>

        <h2 id="navegacion" style="margin-top:1.5rem">Navegación y comportamiento</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Recorridos más frecuentes</h2><p class="muted">De qué página a cuál pasan los usuarios</p></div></div>
                <?= $ga4['recorridos'] === [] ? '<p class="muted">Sin datos suficientes.</p>' : $tabla([['Desde', false], ['Hacia', false], ['Veces', true]],
                    array_map(static fn ($r) => ['<small>' . $view->e($recortar($r['desde'], 45)) . '</small>', '<small>' . $view->e($recortar($r['hacia'], 45)) . '</small>', $fmtNum($r['veces'])], $ga4['recorridos'])) ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Páginas con más abandono</h2><p class="muted">Páginas de entrada donde más usuarios se van sin interactuar</p></div></div>
                <?= $ga4['abandono'] === [] ? '<p class="muted">Sin datos suficientes.</p>' : $tabla([['Página', false], ['Sesiones', true], ['Rebote', true]],
                    array_map(static fn ($e) => [$pagina($e['pagina']), $fmtNum($e['sessions']), $fmtTasa($e['bounceRate'])], $ga4['abandono'])) ?>
            </section>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><h2>Búsquedas dentro de la web</h2></div>
                <?= $ga4['busquedas'] === [] ? '<p class="muted">No se registraron búsquedas internas (el sitio no tiene buscador o GA4 no lo mide).</p>' : $tabla([['Término buscado', false], ['Veces', true]],
                    array_map(static fn ($b) => [$view->e($b['termino']), $fmtNum($b['veces'])], $ga4['busquedas'])) ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Enlaces con pocos clics</h2><p class="muted">Enlaces a otros sitios con menos clics (GA4 mide solo los enlaces salientes)</p></div></div>
                <?= $ga4['enlaces_pocos_clics'] === [] ? '<p class="muted">Sin clics en enlaces salientes medidos.</p>' : $tabla([['Enlace', false], ['Clics', true]],
                    array_map(static fn ($e) => ['<small>' . $view->e($recortar($e['enlace'], 90)) . '</small>', $fmtNum($e['clics'])], $ga4['enlaces_pocos_clics'])) ?>
            </section>
        </div>

        <h2 id="contactos" style="margin-top:1.5rem">Contactos y conversiones</h2>
        <section class="indicadores" aria-label="Contactos">
            <div class="indicador"><span class="indicador__label">Contactos totales</span><span class="indicador__valor"><?= $fmtNum($c['total']) ?></span></div>
            <?php foreach ($c['tipos'] as $tipo): ?>
                <div class="indicador"><span class="indicador__label"><?= $view->e($tipo['nombre']) ?></span><span class="indicador__valor"><?= $fmtNum($tipo['total']) ?></span></div>
            <?php endforeach; ?>
            <?php if ($c['formularios']['iniciados'] > 0): ?>
                <div class="indicador"><span class="indicador__label">Formularios iniciados → enviados</span>
                    <span class="indicador__valor"><?= $fmtNum($c['formularios']['iniciados']) ?> → <?= $fmtNum($c['formularios']['enviados']) ?></span>
                    <span class="muted" style="font-size:0.8rem"><?= $fmtPct($c['formularios']['enviados'] / $c['formularios']['iniciados'] * 100) ?> se completa</span></div>
            <?php endif; ?>
        </section>

        <?php if ($c['sin_medir'] !== []): ?>
            <div class="alert alert--warning">
                <strong>No se miden: <?= $view->e(implode(', ', $c['sin_medir'])) ?>.</strong>
                GA4 mide solo los clics en WhatsApp y mapas (enlaces a otros sitios) y, si está activado, el envío de formularios.
                <details style="margin-top:0.5rem"><summary style="cursor:pointer">Cómo medir los que faltan</summary>
                    <ol style="margin:0.5rem 0 0 1.25rem">
                        <li><strong>Llamadas y correo:</strong> en Google Tag Manager, un activador "Clic – Solo enlaces" con <em>Click URL empieza con</em> <code>tel:</code> (o <code>mailto:</code>) y una etiqueta de evento GA4 llamada <code>click_telefono</code> (o <code>click_correo</code>).</li>
                        <li><strong>Formularios:</strong> en GA4 → Administrar → Flujos de datos → Medición mejorada, activar "Interacciones con formularios" (<code>form_start</code> y <code>form_submit</code>), o un evento <code>generate_lead</code> al enviarlos.</li>
                        <li><strong>WhatsApp o sucursales con botones propios:</strong> un evento con un nombre que los incluya (<code>click_whatsapp</code>, <code>click_sucursal</code>). El informe los reconoce solo.</li>
                    </ol>
                </details>
            </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><h2>Páginas que generan más contactos</h2></div>
                <?= $c['paginas'] === [] ? '<p class="muted">Sin contactos medidos en el período.</p>' : $tabla([['Página', false], ['Contactos', true], ['Detalle', false]],
                    array_map(static fn ($p) => [$pagina($p['pagina']), $fmtNum($p['total']), '<small class="muted">' . $view->e(implode(' · ', array_map(
                        static fn ($k, $n) => $n . ' ' . mb_strtolower(['whatsapp' => 'WhatsApp', 'telefono' => 'llamadas', 'email' => 'correos', 'formulario' => 'formularios', 'ubicacion' => 'ubicación'][$k] ?? $k),
                        array_keys($p['por_tipo']), $p['por_tipo']))) . '</small>'], $c['paginas'])) ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><h2>Fuentes que generan más contactos</h2></div>
                <?= $c['canales'] === [] ? '<p class="muted">Sin contactos medidos en el período.</p>' : $tabla([['Fuente', false], ['Contactos', true]],
                    array_map(static fn ($x) => [$view->e($x['canal']), $fmtNum($x['total'])], $c['canales'])) ?>
            </section>
        </div>

        <section class="card card--tabla">
            <div class="card__cabecera"><div><h2>Páginas con visitas pero sin ninguna acción</h2><p class="muted">Buen volumen de tráfico y ningún contacto ni evento clave</p></div></div>
            <?= $ga4['paginas']['sin_accion'] === [] ? '<p class="muted">No hay páginas con mucho tráfico sin acciones.</p>' : $tabla([['Página', false], ['Visualizaciones', true], ['Tiempo medio', true]],
                array_map(static fn ($p) => [$pagina($p['pagina'], $p['titulo']), $fmtNum($p['vistas']), $fmtDur($p['tiempo_medio'])], $ga4['paginas']['sin_accion'])) ?>
            <details style="margin-top:0.75rem"><summary class="muted" style="cursor:pointer">Todos los eventos que mide el sitio</summary>
                <?= $tabla([['Evento', false], ['Veces', true], ['Usuarios', true]], array_map(static fn ($e) => ['<code>' . $view->e($e['evento']) . '</code>', $fmtNum($e['veces']), $fmtNum($e['usuarios'])], $c['eventos'])) ?>
            </details>
        </section>
    <?php elseif ($propiedad === null && $es_admin): ?>
        <div class="alert alert--warning">Este cliente no tiene propiedades de Google Analytics asignadas: asignalas desde su ficha.</div>
    <?php endif; ?>

    <?php if ($search_console !== null):
        $sc = $search_console;
        $st = $sc['totales']['actual'];
        $sta = $sc['totales']['anterior'];
        $marca = $sc['marca'];
        $totalClicsMarca = max(1, $marca['marca']['clics'] + $marca['generica']['clics']);
    ?>
        <h2 id="posicionamiento" style="margin-top:1.5rem">Posicionamiento en Google</h2>
        <p class="muted">Datos de Search Console de <?= $view->e($sc['sitio']) ?>. Google los publica con 2 a 3 días de demora.</p>
        <section class="indicadores" aria-label="Posicionamiento">
            <?php foreach ([
                ['Clics desde Google', 'clics', $fmtNum, true], ['Impresiones', 'impresiones', $fmtNum, true],
                ['CTR', 'ctr', $fmtPct, true], ['Posición media', 'posicion', $fmtDec, false],
            ] as [$etiqueta, $clave, $formato, $subirEsBueno]): ?>
                <div class="indicador">
                    <span class="indicador__label"><?= $view->e($etiqueta) ?></span>
                    <span class="indicador__valor"><?= $view->e($formato($st[$clave])) ?></span>
                    <?= $delta(Tendencia::variacion($st[$clave], $sta[$clave], $subirEsBueno)) ?>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="card card--tabla">
            <div class="card__cabecera"><div><h2>Búsquedas de marca y genéricas</h2>
                <p class="muted">De marca: contienen <?= $view->e($marca['terminos'] === [] ? '(sin términos configurados)' : '"' . implode('", "', $marca['terminos']) . '"') ?><?= $es_admin ? ' — se configuran en Admin → Google' : '' ?></p></div></div>
            <?= $tabla([['Tipo', false], ['Consultas', true], ['Clics', true], ['% de clics', true], ['Impresiones', true]], [
                ['De marca', $fmtNum($marca['marca']['consultas']), $fmtNum($marca['marca']['clics']), $fmtPct($marca['marca']['clics'] / $totalClicsMarca * 100), $fmtNum($marca['marca']['impresiones'])],
                ['Genéricas (productos o soluciones)', $fmtNum($marca['generica']['consultas']), $fmtNum($marca['generica']['clics']), $fmtPct($marca['generica']['clics'] / $totalClicsMarca * 100), $fmtNum($marca['generica']['impresiones'])],
            ]) ?>
        </section>

        <section class="card card--tabla">
            <div class="card__cabecera"><h2>Principales búsquedas por las que llegan</h2></div>
            <?= $tabla([['Búsqueda', false], ['Clics', true], ['Impresiones', true], ['CTR', true], ['Posición', true]],
                array_map(static fn ($q) => [$view->e($q['consulta']) . ($q['marca'] ? ' <span class="badge">marca</span>' : ''), $fmtNum($q['clics']), $fmtNum($q['impresiones']), $fmtPct($q['ctr']), $fmtDec($q['posicion'])], $sc['consultas'])) ?>
        </section>

        <section class="card card--tabla">
            <div class="card__cabecera"><h2>Páginas con más impresiones y clics en Google</h2></div>
            <?= $tabla([['Página', false], ['Clics', true], ['Impresiones', true], ['CTR', true], ['Posición', true]],
                array_map(static fn ($p) => ['<small>' . $view->e($recortar((string) preg_replace('#^https?://[^/]+#', '', $p['pagina']) ?: '/', 80)) . '</small>', $fmtNum($p['clics']), $fmtNum($p['impresiones']), $fmtPct($p['ctr']), $fmtDec($p['posicion'])], $sc['paginas'])) ?>
        </section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Muchas impresiones, pocos clics</h2><p class="muted">Aparecen en Google pero casi no las eligen: revisar títulos y descripciones</p></div></div>
                <?= $sc['pocos_clics'] === [] ? '<p class="muted">Ninguna búsqueda relevante con CTR bajo.</p>' : $tabla([['Búsqueda', false], ['Impresiones', true], ['CTR', true], ['Posición', true]],
                    array_map(static fn ($q) => [$view->e($q['consulta']), $fmtNum($q['impresiones']), $fmtPct($q['ctr']), $fmtDec($q['posicion'])], $sc['pocos_clics'])) ?>
            </section>
            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Oportunidades de posicionamiento</h2><p class="muted">Búsquedas genéricas en posiciones 8 a 30: con trabajo pueden llegar a la primera página</p></div></div>
                <?= $sc['bajo_posicionamiento'] === [] ? '<p class="muted">Sin oportunidades destacadas en el período.</p>' : $tabla([['Búsqueda', false], ['Impresiones', true], ['Posición', true], ['Clics', true]],
                    array_map(static fn ($q) => [$view->e($q['consulta']), $fmtNum($q['impresiones']), $fmtDec($q['posicion']), $fmtNum($q['clics'])], $sc['bajo_posicionamiento'])) ?>
            </section>
        </div>
    <?php elseif ($sitio === null && $es_admin): ?>
        <div class="alert alert--warning" style="margin-top:1rem">Para el bloque de posicionamiento, asigná a este cliente su sitio de Search Console desde su ficha (antes, reconectá la cuenta de Google en Admin → Google para habilitar Search Console).</div>
    <?php endif; ?>

    <?php if ($ga4 !== null || $dominio !== null):
        $rev = $revision;
        $velocidad = $rev['velocidad'] ?? [];
        $puntajes = array_values(array_filter(array_column($velocidad, 'puntaje'), static fn ($p) => $p !== null));
        $puntajeMedio = $puntajes !== [] ? (int) round(array_sum($puntajes) / count($puntajes)) : null;
        $inicio = array_values(array_filter($velocidad, static fn ($v) => $rutaDe($v['url']) === '/'))[0] ?? ($velocidad[0] ?? null);
    ?>
        <h2 id="tecnico" style="margin-top:1.5rem">Funcionamiento técnico</h2>
        <div class="card" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;justify-content:space-between">
            <div>
                <?php if ($rev !== null): ?>
                    <strong>Última revisión de <?= $view->e((string) $dominio) ?>:</strong> <?= $view->e(date('d/m/Y H:i', strtotime($rev['finalizada_en']))) ?>
                    <p class="muted" style="margin:0.25rem 0 0">Se recorrieron <?= $fmtNum($rev['paginas_revisadas']) ?> páginas del sitio y <?= $fmtNum($rev['externos_revisados']) ?> enlaces a otros sitios, y se midió la velocidad en celulares de <?= count($velocidad) ?> páginas clave con Google PageSpeed.</p>
                <?php elseif ($dominio !== null): ?>
                    <strong>Todavía no se revisó <?= $view->e($dominio) ?>.</strong>
                    <p class="muted" style="margin:0.25rem 0 0">La revisión mide la velocidad en celulares de la página de inicio y las más visitadas, y recorre el sitio buscando páginas que no existen (404) y enlaces rotos. Tarda de 2 a 5 minutos.</p>
                <?php else: ?>
                    <p class="muted" style="margin:0">No se pudo identificar la dirección del sitio para revisarlo.</p>
                <?php endif; ?>
                <?php if ($revision_en_curso): ?><p class="muted" style="margin:0.25rem 0 0">Hay una revisión en curso: recargá la página en unos minutos.</p><?php endif; ?>
            </div>
            <?php if ($dominio !== null): ?>
                <form data-revision action="<?= $view->url($base . '/revision') ?>">
                    <?= $view->csrfField() ?>
                    <?php foreach ($extra as $k => $v): ?><input type="hidden" name="<?= $view->e((string) $k) ?>" value="<?= $view->e((string) $v) ?>"><?php endforeach; ?>
                    <button type="submit" class="btn btn--secondary"<?= $revision_en_curso ? ' disabled' : '' ?>><?= $view->icono('importar', 16) ?> <?= $rev !== null ? 'Volver a revisar' : 'Revisar el sitio ahora' ?></button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($rev !== null): ?>
            <?php if (($aviso = $avisoInicio($rev['inicio_con_error'])) !== null): ?>
                <div class="alert alert--error"><strong>Atención:</strong> <?= $view->e($aviso) ?></div>
            <?php endif; ?>
            <section class="indicadores" aria-label="Funcionamiento técnico">
                <div class="indicador"><span class="indicador__label">Velocidad en celulares</span>
                    <span class="indicador__valor"><?= $puntajeMedio !== null ? $puntajeMedio . '/100' : '—' ?></span>
                    <?php if ($puntajeMedio !== null): [$clase, $texto] = $nivelPuntaje($puntajeMedio); ?><span class="delta <?= $clase ?>"><?= $view->e($texto) ?> · promedio de <?= count($puntajes) ?> páginas</span><?php endif; ?></div>
                <div class="indicador"><span class="indicador__label">Carga de la página de inicio (celular)</span>
                    <span class="indicador__valor"><?= $view->e($fmtSeg($inicio['lcp_ms'] ?? null)) ?></span>
                    <span class="muted" style="font-size:0.8rem">hasta ver el contenido principal (ideal: menos de 2,5 s)</span></div>
                <div class="indicador"><span class="indicador__label">Páginas que no existen (404) o con error</span>
                    <span class="indicador__valor"><?= $fmtNum($rev['rotos_internos']) ?></span>
                    <span class="delta <?= $rev['rotos_internos'] > 0 ? 'delta--mal' : 'delta--bien' ?>"><?= $rev['rotos_internos'] > 0 ? 'enlazadas desde el propio sitio' : 'ninguna' ?></span></div>
                <div class="indicador"><span class="indicador__label">Enlaces rotos a otros sitios</span>
                    <span class="indicador__valor"><?= $fmtNum($rev['rotos_externos']) ?></span>
                    <span class="delta <?= $rev['rotos_externos'] > 0 ? 'delta--mal' : 'delta--bien' ?>"><?= $rev['rotos_externos'] > 0 ? 'de ' . $fmtNum($rev['externos_revisados']) . ' revisados' : 'ninguno' ?></span></div>
                <div class="indicador"><span class="indicador__label">Respuesta media del servidor</span>
                    <span class="indicador__valor"><?= $view->e($fmtSeg($rev['tiempo_medio_ms'])) ?></span>
                    <span class="muted" style="font-size:0.8rem"><?= $fmtNum(count($rev['lentas'])) ?> páginas tardan más de 1,5 s</span></div>
            </section>

            <?php if ($velocidad !== []): ?>
                <section class="card card--tabla">
                    <div class="card__cabecera"><div><h2>Velocidad de carga en celulares</h2>
                        <p class="muted">Google PageSpeed, simulando un celular con conexión 4G. Puntaje 90+ rápida, 50–89 mejorable, menos de 50 lenta. "Usuarios reales": experiencia medida por Chrome en los últimos 28 días.</p></div></div>
                    <?= $tabla([['Página', false], ['Puntaje', true], ['Contenido principal', true], ['Bloqueo', true], ['Estabilidad visual', true], ['Peso', true], ['Usuarios reales', false]],
                        array_map(static function ($v) use ($view, $nivelPuntaje, $fmtSeg, $fmtCls, $fmtNum, $categoriaCampo, $rutaDe, $recortar) {
                            [$clase, $texto] = $nivelPuntaje($v['puntaje']);
                            $campo = $v['campo'];

                            return [
                                '<small>' . $view->e($recortar($rutaDe($v['url']), 70)) . '</small>',
                                '<span class="delta ' . $clase . '">' . ($v['puntaje'] ?? '—') . ' · ' . $view->e($texto) . '</span>',
                                $view->e($fmtSeg($v['lcp_ms'])), $view->e($fmtSeg($v['tbt_ms'])), $view->e($fmtCls($v['cls'])),
                                $v['peso_kb'] !== null ? $fmtNum($v['peso_kb']) . ' KB' : '—',
                                $campo === null ? '<small class="muted">Sin tráfico suficiente</small>'
                                    : $view->e($categoriaCampo($campo['categoria'])) . '<br><small class="muted">' . $view->e('carga ' . $fmtSeg($campo['lcp_ms']) . ($campo['inp_ms'] !== null ? ' · respuesta ' . $fmtNum($campo['inp_ms']) . ' ms' : '') . ($campo['de_todo_el_sitio'] ? ' (todo el sitio)' : '')) . '</small>',
                            ];
                        }, $velocidad)) ?>
                    <?php if ($rev['velocidad_errores'] !== []): ?>
                        <p class="muted" style="margin-top:0.5rem">No se pudo medir: <?= $view->e(implode(' · ', array_map(static fn ($v) => $rutaDe($v['url']) . ' (' . $v['error'] . ')', $rev['velocidad_errores']))) ?></p>
                    <?php endif; ?>
                    <?php $mejoras = $mejorasSitio($velocidad); if ($mejoras !== []): ?>
                        <h3 style="margin-top:1rem">Qué mejorar para que cargue más rápido</h3>
                        <?= $tabla([['Recomendación de Google', false], ['Páginas', true], ['Ahorro estimado', true]],
                            array_map(static fn ($m) => [$view->e($m['titulo']), $fmtNum($m['paginas']), $m['ahorro_ms'] > 0 ? $view->e($fmtSeg($m['ahorro_ms'])) : '—'], $mejoras)) ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="card card--tabla">
                <div class="card__cabecera"><div><h2>Páginas que no existen y enlaces rotos</h2><p class="muted">Enlaces del sitio que llevan a una página inexistente (404), con error o que no responde, y en qué página están</p></div></div>
                <?= $rev['rotos'] === [] ? '<p class="muted">No se encontraron enlaces rotos.</p>' : $tabla([['Enlace roto', false], ['Problema', false], ['Dónde está', false], ['Veces', true]],
                    array_map(static fn ($r) => [
                        '<small>' . $view->e($recortar($r['tipo'] === 'pagina' ? $rutaDe($r['url']) : $r['url'], 70)) . '</small>' . ($r['texto_enlace'] ? '<br><small class="muted">"' . $view->e($recortar($r['texto_enlace'], 50)) . '"</small>' : '') . ($r['tipo'] === 'externo' ? ' <span class="badge">otro sitio</span>' : ''),
                        '<span class="delta delta--mal">' . $view->e($estadoHttp($r)) . '</span>',
                        '<small>' . ($r['encontrada_en'] ? $view->e($recortar($rutaDe($r['encontrada_en']), 50)) : 'Página clave') . '</small>',
                        $fmtNum($r['apariciones']),
                    ], $rev['rotos'])) ?>
                <p class="muted" style="margin-top:0.5rem">Los enlaces a redes sociales no se revisan: bloquean las revisiones automáticas.</p>
                <?php if ($rev['no_verificables'] > 0): ?><p class="muted" style="margin-top:0.5rem"><?= $fmtNum($rev['no_verificables']) ?> enlaces a sitios que bloquean revisiones automáticas no se pudieron verificar.</p><?php endif; ?>
            </section>

            <?php if ($rev['lentas'] !== []): ?>
                <section class="card card--tabla">
                    <div class="card__cabecera"><div><h2>Páginas lentas</h2><p class="muted">Páginas del sitio cuyo servidor tardó más de 1,5 s en entregarlas</p></div></div>
                    <?= $tabla([['Página', false], ['Tiempo de respuesta', true]], array_map(static fn ($l) => ['<small>' . $view->e($recortar($rutaDe($l['url']), 80)) . '</small>', $view->e($fmtSeg($l['tiempo_ms']))], $rev['lentas'])) ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($ga4 !== null): ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
                <section class="card card--tabla">
                    <div class="card__cabecera"><div><h2>Páginas de error que vieron los usuarios</h2><p class="muted">Visitas a páginas "no encontrada" en el período (Analytics) y desde dónde llegaron</p></div></div>
                    <?= $ga4['errores'] === [] ? '<p class="muted">Ningún usuario llegó a una página de error en el período (o el sitio no la identifica en el título).</p>' : $tabla([['Dirección pedida', false], ['Visitas', true], ['Llegaron desde', false]],
                        array_map(static fn ($e) => ['<small>' . $view->e($recortar($e['pagina'], 60)) . '</small>', $fmtNum($e['vistas']), '<small class="muted">' . $view->e($e['desde'] !== '' ? $recortar($e['desde'], 50) : 'Acceso directo o desconocido') . '</small>'], $ga4['errores'])) ?>
                </section>
                <section class="card card--tabla">
                    <div class="card__cabecera"><div><h2>Navegadores y dispositivos</h2><p class="muted">⚠ = interacción muy por debajo del promedio: posible problema de visualización</p></div></div>
                    <?= $tabla([['Navegador', false], ['Sesiones', true], ['Interacción', true], ['Rebote', true]],
                        array_map(static fn ($n) => [($n['alerta'] ? '<span class="delta delta--mal">⚠</span> ' : '') . $view->e($n['navegador']) . '<br><small class="muted">' . $view->e((string) $n['dispositivo']) . '</small>', $fmtNum($n['sessions']), $fmtTasa($n['engagementRate']), $fmtTasa($n['bounceRate'])], array_slice($ga4['navegadores'], 0, 12))) ?>
                </section>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?= $view->renderPartial('partials/progreso_importacion') ?>
<script>
(function () {
    // Revisión técnica por tramos: iniciar → velocidad de cada página clave →
    // lotes de enlaces hasta que no queden → finalizar. Ver ReporteFuenteController.
    const form = document.querySelector('form[data-revision]');
    if (!form) return;
    const P = window.ProgresoImportacion;
    const base = form.getAttribute('action');
    const esc = s => String(s).replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

    async function post(url, datos) {
        const cuerpo = new URLSearchParams({ _csrf: form.elements._csrf.value, ...datos });
        let resp;
        try {
            resp = await fetch(url, { method: 'POST', body: cuerpo, headers: { 'Accept': 'application/json' } });
        } catch (e) {
            throw new Error('Se perdió la conexión con el servidor.');
        }
        const json = await resp.json().catch(() => null);
        if (!resp.ok || json === null || json.error) {
            throw new Error(json && json.error ? json.error : `El servidor respondió ${resp.status}.`);
        }
        return json;
    }

    form.addEventListener('submit', async ev => {
        ev.preventDefault();
        const datos = Object.fromEntries(new FormData(form));
        delete datos._csrf;
        P.mostrar({ titulo: 'Revisando el sitio', detalle: 'Preparando la revisión…', alCerrar: () => location.reload(),
            aviso: 'No cierres ni recargues esta pestaña mientras se revisa el sitio.', tituloError: 'La revisión no se completó' });
        try {
            const inicio = await post(base, datos);
            const rev = `${base}/${inicio.revision_id}`;
            const pasosVelocidad = inicio.velocidad;
            let medidas = 0;
            for (let i = 0; i < pasosVelocidad; i++) {
                P.avance(i, pasosVelocidad + 10, `Midiendo la velocidad en celulares (${i + 1} de ${pasosVelocidad})… cada página tarda unos 20 segundos.`);
                // Una medición que falla (PageSpeed lento o sin cupo) no corta la revisión.
                try { const v = await post(`${rev}/velocidad`, { indice: i }); if (v.estado === 'ok') medidas++; } catch (e) { /* sigue */ }
            }
            let a = { pendientes: 1, revisadas: 0, paginas: 0, externos: 0 };
            for (let vuelta = 0; a.pendientes > 0 && vuelta < 60; vuelta++) {
                a = await post(`${rev}/enlaces`, {});
                const hechos = pasosVelocidad + Math.round(10 * a.revisadas / Math.max(1, a.revisadas + a.pendientes));
                P.avance(hechos, pasosVelocidad + 10, `Recorriendo el sitio: ${a.revisadas} de ${a.revisadas + a.pendientes} páginas y enlaces revisados…`);
            }
            await post(`${rev}/finalizar`, {});
            P.terminar('Revisión completada', `<p>Se midió la velocidad de <strong>${medidas}</strong> de ${pasosVelocidad} páginas y se revisaron <strong>${a.revisadas}</strong> páginas y enlaces de ${esc(inicio.sitio)}.</p>`);
        } catch (e) {
            P.error(e.message);
        }
    });
})();
</script>

<?php if ($ga4 !== null && count($ga4['mensual']) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
(function () {
    const meses = <?= json_encode(array_map(static fn ($x) => $fmtMes((string) $x['mes']), $ga4['mensual']), JSON_UNESCAPED_UNICODE) ?>;
    const datos = <?= json_encode($ga4['mensual'], JSON_NUMERIC_CHECK) ?>;
    new Chart(document.getElementById('grafico-mensual'), {
        type: 'bar',
        data: {
            labels: meses,
            datasets: [
                { type: 'bar', label: 'Visualizaciones', data: datos.map(d => d.screenPageViews), backgroundColor: 'rgba(33,40,214,0.18)', borderColor: '#2128d6', borderWidth: 1, yAxisID: 'y2' },
                { type: 'line', label: 'Sesiones', data: datos.map(d => d.sessions), borderColor: '#2128d6', backgroundColor: '#2128d6', tension: 0.3, yAxisID: 'y1' },
                { type: 'line', label: 'Usuarios', data: datos.map(d => d.totalUsers), borderColor: '#c93a86', backgroundColor: '#c93a86', tension: 0.3, yAxisID: 'y1' }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false, locale: 'es-PY',
            interaction: { mode: 'index', intersect: false },
            scales: {
                y1: { position: 'left', beginAtZero: true, title: { display: true, text: 'Usuarios y sesiones' } },
                y2: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Visualizaciones' } }
            }
        }
    });
})();
</script>
<?php endif; ?>
