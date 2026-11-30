<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services;

use MisterCo\Reports\Domain\EtiquetasTiktok;
use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Repositories\TiktokAdsRepository;

/**
 * Datos del reporte de TikTok Ads de un cliente. Es la única fuente para el
 * dashboard (cliente y vista previa del admin) y el PDF, así ambos muestran
 * los mismos números para el mismo período. Todas las consultas respetan las
 * campañas asignadas y los anuncios ocultos (TiktokAdsRepository::fromCliente).
 */
final class TiktokReporteService
{
    private const ANUNCIOS_DESTACADOS = 6;

    public function __construct(private readonly TiktokAdsRepository $repo)
    {
    }

    public function tieneTiktok(int $clienteId): bool
    {
        return $this->repo->idsAsignadas($clienteId) !== [];
    }

    /** @return list<string> */
    public function meses(int $clienteId): array
    {
        return $this->repo->mesesConDatos($clienteId);
    }

    /** @return list<array<string, mixed>> Campañas asignadas (para el selector de campañas). */
    public function campanias(int $clienteId): array
    {
        return $this->repo->campaniasDelCliente($clienteId);
    }

    /**
     * @param list<int>|null $soloCampanias Campañas elegidas (SeleccionCampanias::filtro()); null = todas.
     * @return array<string, mixed>
     */
    public function datos(int $clienteId, PeriodoReporte $periodo, ?array $soloCampanias = null): array
    {
        $asignadas = $this->repo->campaniasDelCliente($clienteId);
        [$desdeAnt, $hastaAnt] = $periodo->rangoAnterior();
        $campanias = $this->conResultado($this->repo->porCampania($clienteId, $periodo->desde, $periodo->hasta, $soloCampanias));

        return [
            'campanias_asignadas_count' => $soloCampanias === null ? count($asignadas) : count($soloCampanias),
            // Igual que en Meta y Google: las cuentas del cliente comparten moneda.
            'moneda' => (string) ($asignadas[0]['moneda'] ?? ''),
            'totales' => $this->repo->totales($clienteId, $periodo->desde, $periodo->hasta, null, $soloCampanias),
            'totales_anterior' => $this->repo->totales($clienteId, $desdeAnt, $hastaAnt, null, $soloCampanias),
            'resultados' => self::resultadosPorTipo($campanias),
            'resultados_anterior' => self::resultadosPorTipo(
                $this->conResultado($this->repo->porCampania($clienteId, $desdeAnt, $hastaAnt, $soloCampanias))
            ),
            'campanias' => $campanias,
            'evolucion' => $this->repo->evolucionDiaria($clienteId, $periodo->desde, $periodo->hasta, null, $soloCampanias),
            'anuncios_destacados' => $this->repo->porAnuncio($clienteId, $periodo->desde, $periodo->hasta, null, self::ANUNCIOS_DESTACADOS, $soloCampanias),
        ];
    }

    /**
     * Detalle de una campaña asignada; null si no es del cliente.
     *
     * @return array<string, mixed>|null
     */
    public function datosCampania(int $clienteId, int $campaniaId, PeriodoReporte $periodo): ?array
    {
        $campania = $this->repo->campaniaDelCliente($clienteId, $campaniaId);
        if ($campania === null) {
            return null;
        }
        [$desdeAnt, $hastaAnt] = $periodo->rangoAnterior();

        return [
            'campania' => $campania,
            'moneda' => (string) ($campania['moneda'] ?? ''),
            'resultado' => EtiquetasTiktok::resultado($campania['objetivo'] ?? null),
            'totales' => $this->repo->totales($clienteId, $periodo->desde, $periodo->hasta, $campaniaId),
            'totales_anterior' => $this->repo->totales($clienteId, $desdeAnt, $hastaAnt, $campaniaId),
            'grupos' => $this->repo->porGrupo($clienteId, $campaniaId, $periodo->desde, $periodo->hasta),
            'anuncios' => $this->repo->porAnuncio($clienteId, $periodo->desde, $periodo->hasta, $campaniaId),
            'evolucion' => $this->repo->evolucionDiaria($clienteId, $periodo->desde, $periodo->hasta, $campaniaId),
        ];
    }

    /**
     * Agrega a cada campaña su resultado principal según el objetivo y su costo.
     *
     * @param list<array<string, mixed>> $campanias
     * @return list<array<string, mixed>>
     */
    private function conResultado(array $campanias): array
    {
        foreach ($campanias as $i => $c) {
            $r = EtiquetasTiktok::resultado($c['objetivo'] ?? null);
            $cantidad = (float) ($c[$r['metrica']] ?? 0);
            $campanias[$i]['resultado'] = $r + [
                'cantidad' => $cantidad,
                'costo' => $cantidad > 0 ? (float) $c['gasto'] / $cantidad : null,
            ];
        }

        return $campanias;
    }

    /**
     * Resultados sumados por tipo (métrica), con su costo, del tipo con más
     * inversión al de menos.
     *
     * @param list<array<string, mixed>> $campanias Con `resultado` (ver conResultado).
     * @return array<string, array{metrica:string, plural:string, singular:string, cantidad:float, gasto:float, costo:?float}>
     */
    private static function resultadosPorTipo(array $campanias): array
    {
        $tipos = [];
        foreach ($campanias as $c) {
            $r = $c['resultado'];
            $tipos[$r['metrica']] ??= ['metrica' => $r['metrica'], 'plural' => $r['plural'], 'singular' => $r['singular'], 'cantidad' => 0.0, 'gasto' => 0.0];
            $tipos[$r['metrica']]['cantidad'] += $r['cantidad'];
            $tipos[$r['metrica']]['gasto'] += (float) $c['gasto'];
        }
        foreach ($tipos as $k => $t) {
            $tipos[$k]['costo'] = $t['cantidad'] > 0 ? $t['gasto'] / $t['cantidad'] : null;
        }
        uasort($tipos, static fn ($a, $b) => $b['gasto'] <=> $a['gasto']);

        return array_filter($tipos, static fn ($t) => $t['cantidad'] > 0);
    }
}
