<?php

declare(strict_types=1);

namespace MisterCo\Reports\Domain;

/**
 * Cálculos de presentación para los indicadores del dashboard: la variación
 * contra el período anterior y la línea de tendencia (sparkline) de una serie.
 */
final class Tendencia
{
    /**
     * Variación porcentual contra el período anterior. `$subirEsBueno` define el
     * color: en gasto es neutro, en costos (CPC, CPM, costo por resultado) subir es malo.
     *
     * @param bool|null $subirEsBueno null = neutro (sin juicio, p. ej. el gasto)
     * @return array{texto:string, clase:string, flecha:string}|null null si no hay base para comparar
     */
    public static function variacion(float|int|string|null $actual, float|int|string|null $anterior, ?bool $subirEsBueno = true): ?array
    {
        if ($actual === null || $anterior === null || (float) $anterior == 0.0) {
            return null;
        }

        $pct = ((float) $actual - (float) $anterior) / abs((float) $anterior) * 100;
        if (abs($pct) < 0.5) {
            return ['texto' => 'Sin cambios', 'clase' => 'delta--neutro', 'flecha' => '='];
        }

        $sube = $pct > 0;
        $clase = match (true) {
            $subirEsBueno === null => 'delta--neutro',
            $sube === $subirEsBueno => 'delta--bien',
            default => 'delta--mal',
        };

        return [
            'texto' => number_format(abs($pct), 0, ',', '.') . '%',
            'clase' => $clase,
            'flecha' => $sube ? '▲' : '▼',
        ];
    }

    /**
     * Puntos de un <polyline> para una sparkline de `$ancho`×`$alto` (viewBox).
     * Devuelve '' si la serie tiene menos de 2 puntos.
     *
     * @param list<float|int> $serie
     */
    public static function sparkline(array $serie, int $ancho = 120, int $alto = 36): string
    {
        $n = count($serie);
        if ($n < 2) {
            return '';
        }
        $min = min($serie);
        $max = max($serie);
        $rango = ($max - $min) ?: 1;
        $margen = 2;

        $puntos = [];
        foreach (array_values($serie) as $i => $v) {
            $x = $i / ($n - 1) * $ancho;
            $y = $alto - $margen - (($v - $min) / $rango) * ($alto - 2 * $margen);
            $puntos[] = round($x, 1) . ',' . round($y, 1);
        }

        return implode(' ', $puntos);
    }
}
