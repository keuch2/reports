<?php
/**
 * Formatos del informe web (pantalla y PDF de Google Analytics).
 * Se incluye con require. Espera $view y $periodo.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 */

use MisterCo\Reports\Domain\EtiquetasGoogle;
use MisterCo\Reports\Domain\PeriodoReporte;

$fmtNum = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 0, ',', '.');
$fmtDec = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 1, ',', '.');
// Tasas de GA4 (0–1) a porcentaje.
$fmtTasa = static fn ($v): string => $v === null ? '—' : number_format((float) $v * 100, 1, ',', '.') . '%';
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 1, ',', '.') . '%';
$fmtDur = static fn ($v): string => EtiquetasGoogle::duracion($v === null ? null : (float) $v);
$fmtMes = static fn (string $yyyymm): string => ucfirst(mb_substr(PeriodoReporte::MESES[(int) substr($yyyymm, 4, 2) - 1] ?? '', 0, 3)) . ' ' . substr($yyyymm, 2, 2);
$recortar = static fn (string $t, int $n = 70): string => mb_strimwidth($t, 0, $n, '…');
$vs = $periodo->etiquetaAnterior();
$variacionTexto = static function (?array $d) use ($vs): string {
    return $d === null ? '' : ($d['flecha'] !== '=' ? $d['flecha'] . ' ' : '') . $d['texto'] . ' ' . $vs;
};

// --- Funcionamiento técnico ---------------------------------------------------
// Milisegundos a segundos ("2,4 s").
$fmtSeg = static fn ($ms): string => $ms === null ? '—' : number_format((float) $ms / 1000, 1, ',', '.') . ' s';
$fmtCls = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.');
// Puntaje de PageSpeed (0–100) con los umbrales de Google: 90+ bueno, 50–89 mejorable, <50 lento.
$nivelPuntaje = static fn (?int $p): array => match (true) {
    $p === null => ['delta--neutro', '—'],
    $p >= 90 => ['delta--bien', 'Rápida'],
    $p >= 50 => ['delta--neutro', 'Mejorable'],
    default => ['delta--mal', 'Lenta'],
};
// Experiencia real de usuarios de Chrome (CrUX).
$categoriaCampo = static fn (string $c): string => ['FAST' => 'Buena', 'AVERAGE' => 'Mejorable', 'SLOW' => 'Mala'][$c] ?? '—';
$estadoHttp = static function (array $r): string {
    $e = $r['estado_http'] !== null ? (int) $r['estado_http'] : null;

    return match (true) {
        $e === null => (string) ($r['error'] ?? 'No responde'),
        !empty($r['error']) => $e . ' · ' . $r['error'],
        $e === 404 || $e === 410 => $e . ' · No existe',
        $e >= 500 => $e . ' · Error del servidor',
        default => $e . ' · Error',
    };
};
// Mejoras de PageSpeed de todas las páginas medidas: únicas, por ahorro estimado.
$mejorasSitio = static function (array $velocidad): array {
    $mejoras = [];
    foreach ($velocidad as $v) {
        foreach ($v['mejoras'] ?? [] as $m) {
            $t = $m['titulo'];
            $mejoras[$t] ??= ['titulo' => $t, 'ahorro_ms' => 0, 'paginas' => 0];
            $mejoras[$t]['ahorro_ms'] = max($mejoras[$t]['ahorro_ms'], (int) $m['ahorro_ms']);
            $mejoras[$t]['paginas']++;
        }
    }
    usort($mejoras, static fn ($a, $b) => [$b['paginas'], $b['ahorro_ms']] <=> [$a['paginas'], $a['ahorro_ms']]);

    return array_slice($mejoras, 0, 8);
};
// Aviso cuando la página de inicio no responde bien (sitio caído, suspendido o que bloquea revisiones).
$avisoInicio = static function (?array $i): ?string {
    if ($i === null) {
        return null;
    }
    $e = $i['estado_http'] !== null ? (int) $i['estado_http'] : null;

    return match (true) {
        !empty($i['error']) && str_contains((string) $i['error'], 'suspend') => 'La página de inicio muestra que el hosting suspendió el sitio: no está disponible para nadie. Hay que contactar al proveedor de hosting con urgencia.',
        $e === null => 'La página de inicio no responde (' . ($i['error'] ?? 'sin respuesta') . '): el sitio puede estar caído.',
        in_array($e, [401, 403, 429], true) => 'La página de inicio rechazó la revisión (código ' . $e . '): el sitio puede estar caído, suspendido o bloqueando revisiones automáticas con un firewall. Por eso sus páginas figuran con error.',
        default => 'La página de inicio respondió con error (código ' . $e . '): el sitio puede estar caído.',
    };
};
$rutaDe = static fn (string $url): string => ((string) preg_replace('#^https?://[^/]+#i', '', $url)) ?: '/';
