<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services;

use MisterCo\Reports\Repositories\GoogleAdsRepository;
use MisterCo\Reports\Repositories\GoogleAnalyticsRepository;

/**
 * Datos de los reportes de Google Ads y Google Analytics de un cliente.
 * Única fuente para el dashboard (cliente y preview admin) y el PDF, así ambos
 * muestran exactamente los mismos números para el mismo período.
 */
final class GoogleReporteService
{
    public function __construct(
        private readonly GoogleAdsRepository $adsRepo,
        private readonly GoogleAnalyticsRepository $gaRepo,
    ) {
    }

    public function tieneGoogleAds(int $clienteId): bool
    {
        return $this->adsRepo->idsAsignadas($clienteId) !== [];
    }

    public function tieneAnalytics(int $clienteId): bool
    {
        return $this->gaRepo->idsAsignadas($clienteId) !== [];
    }

    /** @return list<string> */
    public function mesesAds(int $clienteId): array
    {
        return $this->adsRepo->mesesConDatos($clienteId);
    }

    /** @return list<string> */
    public function mesesAnalytics(int $clienteId): array
    {
        return $this->gaRepo->mesesConDatos($clienteId);
    }

    /** @return list<array<string, mixed>> Campañas asignadas (para el selector de campañas). */
    public function campaniasAds(int $clienteId): array
    {
        return $this->adsRepo->campaniasDelCliente($clienteId);
    }

    /**
     * @param list<int>|null $soloCampanias Campañas elegidas (SeleccionCampanias::filtro()); null = todas.
     * @return array<string, mixed>
     */
    public function datosAds(int $clienteId, string $desde, string $hasta, ?array $soloCampanias = null): array
    {
        $asignadas = $this->adsRepo->campaniasDelCliente($clienteId);

        return [
            'campanias_asignadas_count' => $soloCampanias === null ? count($asignadas) : count($soloCampanias),
            // Igual que en Meta: asumimos que las cuentas del cliente comparten moneda.
            'moneda' => (string) ($asignadas[0]['moneda'] ?? ''),
            'totales' => $this->adsRepo->totales($clienteId, $desde, $hasta, $soloCampanias),
            'campanias' => $this->adsRepo->porCampania($clienteId, $desde, $hasta, $soloCampanias),
            'evolucion' => $this->adsRepo->evolucionDiaria($clienteId, $desde, $hasta, $soloCampanias),
        ];
    }

    /**
     * Detalle de una campaña de Google Ads asignada: totales, serie diaria,
     * grupos de anuncios y anuncios. null si la campaña no es del cliente.
     *
     * @return array<string, mixed>|null
     */
    public function datosCampaniaAds(int $clienteId, int $campaniaId, string $desde, string $hasta): ?array
    {
        $campania = $this->adsRepo->campaniaDelCliente($clienteId, $campaniaId);
        if ($campania === null) {
            return null;
        }

        return [
            'campania' => $campania,
            'moneda' => (string) ($campania['moneda'] ?? ''),
            'totales' => $this->adsRepo->totalesCampania($clienteId, $campaniaId, $desde, $hasta),
            'evolucion' => $this->adsRepo->evolucionCampania($clienteId, $campaniaId, $desde, $hasta),
            'grupos' => $this->adsRepo->porGrupo($clienteId, $desde, $hasta, $campaniaId),
            'anuncios' => $this->adsRepo->porAnuncio($clienteId, $desde, $hasta, $campaniaId),
        ];
    }

    /**
     * Grupos de anuncios y anuncios de todas las campañas asignadas, para el PDF.
     *
     * @param list<int>|null $soloCampanias
     * @return array{grupos: list<array<string,mixed>>, anuncios: list<array<string,mixed>>}
     */
    public function detalleAds(int $clienteId, string $desde, string $hasta, ?array $soloCampanias = null): array
    {
        return [
            'grupos' => $this->adsRepo->porGrupo($clienteId, $desde, $hasta, null, $soloCampanias),
            'anuncios' => $this->adsRepo->porAnuncio($clienteId, $desde, $hasta, null, $soloCampanias),
        ];
    }

    /** @return array<string, mixed> */
    public function datosAnalytics(int $clienteId, string $desde, string $hasta): array
    {
        $propiedades = $this->gaRepo->propiedadesDelCliente($clienteId);

        return [
            'propiedades_asignadas' => $propiedades,
            'moneda' => (string) ($propiedades[0]['moneda'] ?? ''),
            'totales' => $this->gaRepo->totales($clienteId, $desde, $hasta),
            'por_propiedad' => $this->gaRepo->porPropiedad($clienteId, $desde, $hasta),
            'canales' => $this->gaRepo->porCanal($clienteId, $desde, $hasta),
            'evolucion' => $this->gaRepo->evolucionDiaria($clienteId, $desde, $hasta),
        ];
    }
}
