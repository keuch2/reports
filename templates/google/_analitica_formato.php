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
