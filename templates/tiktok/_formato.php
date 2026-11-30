<?php
/**
 * Formatos y bloques de indicadores de TikTok Ads compartidos por el
 * dashboard, el detalle de campaña y el PDF (se incluye con require).
 *
 * Espera: $view, $moneda, $periodo, $totales, $evolucion y, opcionalmente, $resultados.
 * Define: $fmtMoneda, $fmtNum, $fmtDec, $fmtPct, $delta, $bloquesIndicadores,
 *         $iconoResultado, $claseResultado, $serieGrafico, $gastoTotal.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var string $moneda
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var array<string,mixed> $totales
 * @var list<array<string,mixed>> $evolucion
 */

// PYG no usa decimales; mismo criterio que Meta y Google.
$decimales = $moneda === 'PYG' ? 0 : 2;
$fmtMoneda = static fn ($v): string => $v === null ? '—' : trim($moneda . ' ' . number_format((float) $v, $decimales, ',', '.'));
$fmtNum = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$fmtDec = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.');
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';

$vs = $periodo->etiquetaAnterior();
$delta = static function (?array $d) use ($view, $vs): string {
    if ($d === null) {
        return '';
    }

    return '<span class="delta ' . $d['clase'] . '" title="' . $view->e($vs) . '">'
        . ($d['flecha'] !== '=' ? '<span aria-hidden="true">' . $d['flecha'] . '</span> ' : '')
        . $view->e($d['texto']) . '<span class="sr-only"> ' . $view->e($vs) . '</span></span>';
};

// Indicadores por bloque: [etiqueta, clave en totales, formato, ¿subir es bueno? (null = neutro)].
$bloquesIndicadores = [
    'Entrega y costos' => [
        ['Inversión', 'gasto', $fmtMoneda, null],
        ['Impresiones', 'impresiones', $fmtNum, true],
        ['Alcance', 'alcance', $fmtNum, true],
        ['Frecuencia', 'frecuencia', $fmtDec, null],
        ['Clics', 'clicks', $fmtNum, true],
        ['CTR', 'ctr', $fmtPct, true],
        ['CPC', 'cpc', $fmtMoneda, false],
        ['CPM', 'cpm', $fmtMoneda, false],
        ['Conversiones', 'conversiones', $fmtNum, true],
        ['Costo por conversión', 'costo_por_conversion', $fmtMoneda, false],
    ],
    'Video' => [
        ['Reproducciones', 'reproducciones', $fmtNum, true],
        ['Vistas de 2 segundos', 'vistas_2s', $fmtNum, true],
        ['Vistas de 6 segundos', 'vistas_6s', $fmtNum, true],
        ['Vistas completas', 'vistas_completas', $fmtNum, true],
        ['Tasa de finalización', 'tasa_finalizacion', $fmtPct, true],
        ['Costo por reproducción', 'costo_por_reproduccion', $fmtMoneda, false],
    ],
    'Interacción' => [
        ['Me gusta', 'me_gusta', $fmtNum, true],
        ['Comentarios', 'comentarios', $fmtNum, true],
        ['Compartidos', 'compartidos', $fmtNum, true],
        ['Nuevos seguidores', 'seguidores', $fmtNum, true],
        ['Visitas al perfil', 'visitas_perfil', $fmtNum, true],
        ['Tasa de interacción', 'tasa_interaccion', $fmtPct, true],
    ],
];
// Sin video ni interacción en el período, esos bloques no suman nada.
if ((int) ($totales['reproducciones'] ?? 0) === 0) {
    unset($bloquesIndicadores['Video']);
}
if ((int) ($totales['interacciones'] ?? 0) === 0 && (int) ($totales['visitas_perfil'] ?? 0) === 0) {
    unset($bloquesIndicadores['Interacción']);
}

// Resultado principal (métrica de EtiquetasTiktok::resultado) → ícono y variante de color.
$iconoResultado = [
    'alcance' => 'ojo', 'clicks' => 'visitas', 'reproducciones' => 'tiktok',
    'interacciones' => 'interacciones', 'seguidores' => 'leads', 'conversiones' => 'check',
];
$claseResultado = [
    'alcance' => 'visitas', 'clicks' => 'visitas', 'reproducciones' => 'interacciones',
    'interacciones' => 'interacciones', 'seguidores' => 'leads', 'conversiones' => 'leads',
];

// Segunda serie del gráfico: el resultado con más inversión o, si no hay, los clics.
$primerResultado = isset($resultados) && $resultados !== [] ? reset($resultados) : null;
$serieGrafico = $primerResultado !== null
    ? ['clave' => $primerResultado['metrica'], 'etiqueta' => $primerResultado['plural']]
    : ['clave' => 'clicks', 'etiqueta' => 'Clics'];

$gastoTotal = (float) ($totales['gasto'] ?? 0);
