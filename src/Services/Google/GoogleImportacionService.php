<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Google;

use MisterCo\Reports\Repositories\GoogleAdsRepository;
use MisterCo\Reports\Repositories\GoogleAnalyticsRepository;
use MisterCo\Reports\Repositories\ImportacionGoogleRepository;
use MisterCo\Reports\Repositories\SearchConsoleRepository;
use RuntimeException;
use Throwable;

/**
 * Sincroniza cuentas de Google Ads / propiedades GA4 accesibles e importa
 * métricas diarias on-demand (misma lógica que la importación de Meta).
 * Idempotente: cada importación reemplaza las métricas del rango.
 */
final class GoogleImportacionService
{
    /** Métricas GA4 de los totales diarios, en el orden en que se piden. */
    private const GA4_METRICAS_DIARIAS = [
        'sesiones' => 'sessions',
        'usuarios' => 'totalUsers',
        'usuarios_nuevos' => 'newUsers',
        'vistas' => 'screenPageViews',
        'sesiones_con_interaccion' => 'engagedSessions',
        'duracion_interaccion_seg' => 'userEngagementDuration',
        'eventos_clave' => 'keyEvents',
        'ingresos' => 'totalRevenue',
    ];

    private const GA4_METRICAS_CANAL = [
        'sesiones' => 'sessions',
        'usuarios' => 'totalUsers',
        'eventos_clave' => 'keyEvents',
        'ingresos' => 'totalRevenue',
    ];

    public function __construct(
        private readonly GoogleTokenService $tokenService,
        private readonly GoogleAdsRepository $adsRepo,
        private readonly GoogleAnalyticsRepository $gaRepo,
        private readonly ImportacionGoogleRepository $importacionRepo,
        private readonly SearchConsoleRepository $searchConsole,
    ) {
    }

    /**
     * Descubre las cuentas de Google Ads (incluidas las que cuelgan de un MCC) y
     * las propiedades GA4 accesibles con cada cuenta de Google conectada (o
     * solo con `$conexionId`). Cada propiedad/cuenta queda asociada a la
     * conexión que la encontró, que es la que se usa para importarla.
     *
     * @return array{conexiones:int, cuentas_ads:int, propiedades_ga4:int, sitios_search_console:int, avisos:list<string>}
     * @throws GoogleApiException Si no hay ninguna cuenta de Google conectada.
     */
    public function sincronizar(?int $conexionId = null): array
    {
        $conexiones = $this->tokenService->conexiones();
        if ($conexionId !== null) {
            $conexiones = array_values(array_filter($conexiones, static fn ($c) => (int) $c['id'] === $conexionId));
        }
        if ($conexiones === []) {
            throw new GoogleApiException('No hay una cuenta de Google conectada. Conectala primero.');
        }

        $avisos = [];
        $cuentasAds = 0;
        $propiedades = 0;
        $sitios = 0;
        if (!$this->tokenService->adsDisponible()) {
            $avisos[] = 'Google Ads no se sincronizó: falta GOOGLE_ADS_DEVELOPER_TOKEN en el .env.';
        }
        foreach ($conexiones as $conexion) {
            $id = (int) $conexion['id'];
            $prefijo = count($conexiones) > 1 ? $conexion['nombre'] . ' · ' : '';
            try {
                $cliente = $this->tokenService->clienteDeConexion($id, 'La cuenta ' . $conexion['nombre']);
            } catch (GoogleApiException $e) {
                $avisos[] = $prefijo . ($e->esTokenInvalido() ? 'el acceso fue revocado: reconectala.' : $e->getMessage());
                continue;
            }
            if ($this->tokenService->adsDisponible()) {
                try {
                    $cuentasAds += $this->sincronizarCuentasAds($cliente, $avisos, $id);
                } catch (GoogleApiException $e) {
                    $avisos[] = $prefijo . 'Google Ads: ' . $e->getMessage();
                }
            }
            try {
                $propiedades += $this->sincronizarPropiedadesGa4($cliente, $id);
            } catch (GoogleApiException $e) {
                $avisos[] = $prefijo . 'Google Analytics: ' . $e->getMessage();
            }
            if (GoogleTokenService::tieneSearchConsole($conexion)) {
                try {
                    foreach ($cliente->scSitios() as $sitio) {
                        if ($sitio['siteUrl'] === '' || $sitio['permissionLevel'] === 'siteUnverifiedUser') {
                            continue;
                        }
                        $this->searchConsole->upsertSitio($sitio['siteUrl'], $sitio['permissionLevel'], $id);
                        $sitios++;
                    }
                } catch (GoogleApiException $e) {
                    $avisos[] = $prefijo . 'Search Console: ' . $e->getMessage();
                }
            } else {
                $avisos[] = $conexion['nombre'] . ': reconectala para habilitar Search Console (necesita un permiso nuevo).';
            }
            $this->tokenService->marcarSincronizada($id);
        }

        return [
            'conexiones' => count($conexiones), 'cuentas_ads' => $cuentasAds, 'propiedades_ga4' => $propiedades,
            'sitios_search_console' => $sitios, 'avisos' => $avisos,
        ];
    }

    /**
     * Importa campañas + métricas diarias por campaña de una cuenta de Google Ads.
     *
     * @return array{importacion_id:int, campanias:int, grupos:int, anuncios:int, filas:int}
     */
    public function importarAds(int $cuentaId, string $desde, string $hasta, int $usuarioId): array
    {
        $cuenta = $this->adsRepo->buscarCuenta($cuentaId);
        if ($cuenta === null) {
            throw new RuntimeException("Cuenta de Google Ads {$cuentaId} no existe.");
        }
        $customerId = (string) $cuenta['customer_id'];
        $login = $cuenta['login_customer_id'] !== null ? (string) $cuenta['login_customer_id'] : null;

        $importacionId = $this->importacionRepo->crear('google_ads', $cuentaId, $usuarioId, $desde, $hasta);
        try {
            $cliente = $this->tokenService->clienteDeConexion(
                $cuenta['conexion_id'] !== null ? (int) $cuenta['conexion_id'] : null,
                'La cuenta de Google Ads ' . $cuenta['nombre']
            );

            // 1) Campañas no eliminadas, para poder asignarlas aunque no tengan datos todavía.
            $idsInternos = [];
            $gaqlCampanias = "SELECT campaign.id, campaign.name, campaign.status, campaign.advertising_channel_type,
                                     campaign_budget.amount_micros
                                FROM campaign
                               WHERE campaign.status != 'REMOVED'";
            foreach ($cliente->adsBuscar($customerId, $gaqlCampanias, $login) as $fila) {
                $idsInternos[(string) $fila['campaign']['id']] = $this->upsertCampania($cuentaId, $fila);
            }

            // 2) Métricas diarias. Incluye campañas eliminadas que tuvieron actividad en el rango.
            $gaqlMetricas = sprintf(
                "SELECT campaign.id, campaign.name, campaign.status, campaign.advertising_channel_type,
                        segments.date, metrics.cost_micros, metrics.impressions, metrics.clicks,
                        metrics.conversions, metrics.conversions_value
                   FROM campaign
                  WHERE segments.date BETWEEN '%s' AND '%s'",
                $desde,
                $hasta
            );
            $filas = [];
            foreach ($cliente->adsBuscar($customerId, $gaqlMetricas, $login) as $fila) {
                $googleId = (string) $fila['campaign']['id'];
                $idsInternos[$googleId] ??= $this->upsertCampania($cuentaId, $fila);
                $m = $fila['metrics'] ?? [];
                // Los valores en 0 vienen omitidos en el JSON (defaults de proto3).
                $filas[] = [
                    'campania_id' => $idsInternos[$googleId],
                    'fecha' => (string) $fila['segments']['date'],
                    'gasto' => ((int) ($m['costMicros'] ?? 0)) / 1_000_000,
                    'impresiones' => (int) ($m['impressions'] ?? 0),
                    'clicks' => (int) ($m['clicks'] ?? 0),
                    'conversiones' => (float) ($m['conversions'] ?? 0),
                    'valor_conversiones' => (float) ($m['conversionsValue'] ?? 0),
                ];
            }

            $this->adsRepo->reemplazarMetricas($cuentaId, $desde, $hasta, $filas);

            // 3) Grupos de anuncios y anuncios. Si falla (permisos, tipo de
            // campaña sin grupos) la campaña igual queda importada: se avisa.
            $avisos = [];
            $detalle = ['grupos' => 0, 'anuncios' => 0, 'filas' => 0];
            try {
                $detalle = $this->importarDetalleAds($cliente, $customerId, $login, $cuentaId, $desde, $hasta, $idsInternos);
            } catch (GoogleApiException $e) {
                $avisos[] = 'No se pudieron importar los grupos de anuncios y anuncios: ' . $e->getMessage();
            }
            $this->adsRepo->marcarSincronizada($cuentaId);

            if ($filas === [] && $idsInternos !== []) {
                $avisos[] = "Google Ads no devolvió métricas para {$desde} → {$hasta}: las campañas no tuvieron actividad en ese rango.";
            }
            $this->importacionRepo->marcarCompletada(
                $importacionId,
                count($idsInternos) + $detalle['grupos'] + $detalle['anuncios'],
                count($filas) + $detalle['filas'],
                $avisos === [] ? null : implode(' ', $avisos)
            );
        } catch (Throwable $e) {
            $this->importacionRepo->marcarFallida($importacionId, $e->getMessage());
            throw $e;
        }

        return [
            'importacion_id' => $importacionId,
            'campanias' => count($idsInternos),
            'grupos' => $detalle['grupos'],
            'anuncios' => $detalle['anuncios'],
            'filas' => count($filas) + $detalle['filas'],
        ];
    }

    /**
     * Métricas diarias por grupo de anuncios y por anuncio, con sus datos
     * (nombre, tipo, estado, títulos y descripciones). Solo trae lo que tuvo
     * actividad en el rango: Google omite los días sin métricas.
     *
     * @param array<string, int> $campanias google campaign id => id interno
     * @return array{grupos:int, anuncios:int, filas:int}
     * @throws GoogleApiException
     */
    private function importarDetalleAds(GoogleApiClient $cliente, string $customerId, ?string $login, int $cuentaId, string $desde, string $hasta, array $campanias): array
    {
        $metricas = 'metrics.cost_micros, metrics.impressions, metrics.clicks, metrics.conversions, metrics.conversions_value';
        $rango = sprintf("segments.date BETWEEN '%s' AND '%s'", $desde, $hasta);

        $grupos = [];
        $filasGrupos = [];
        $gaqlGrupos = "SELECT campaign.id, ad_group.id, ad_group.name, ad_group.status, ad_group.type, segments.date, {$metricas}
                         FROM ad_group WHERE {$rango}";
        foreach ($cliente->adsBuscar($customerId, $gaqlGrupos, $login) as $fila) {
            $campaniaId = $campanias[(string) ($fila['campaign']['id'] ?? '')] ?? null;
            if ($campaniaId === null) {
                continue;
            }
            $g = $fila['adGroup'];
            $googleId = (string) $g['id'];
            $grupos[$googleId] ??= $this->adsRepo->upsertGrupo(
                $campaniaId, $googleId, (string) ($g['name'] ?? $googleId),
                isset($g['status']) ? (string) $g['status'] : null, isset($g['type']) ? (string) $g['type'] : null,
            );
            $filasGrupos[] = ['id' => $grupos[$googleId], 'fecha' => (string) $fila['segments']['date']] + $this->metricasAds($fila);
        }

        $anuncios = [];
        $filasAnuncios = [];
        $gaqlAnuncios = "SELECT ad_group.id, ad_group_ad.ad.id, ad_group_ad.ad.name, ad_group_ad.ad.type, ad_group_ad.status,
                                ad_group_ad.ad.final_urls,
                                ad_group_ad.ad.responsive_search_ad.headlines, ad_group_ad.ad.responsive_search_ad.descriptions,
                                ad_group_ad.ad.responsive_display_ad.headlines, ad_group_ad.ad.responsive_display_ad.long_headline,
                                ad_group_ad.ad.responsive_display_ad.descriptions,
                                segments.date, {$metricas}
                           FROM ad_group_ad WHERE {$rango}";
        foreach ($cliente->adsBuscar($customerId, $gaqlAnuncios, $login) as $fila) {
            $grupoId = $grupos[(string) ($fila['adGroup']['id'] ?? '')] ?? null;
            if ($grupoId === null) {
                continue;
            }
            $ad = $fila['adGroupAd']['ad'] ?? [];
            $clave = $grupoId . ':' . (string) ($ad['id'] ?? '');
            if (!isset($anuncios[$clave])) {
                $rsa = $ad['responsiveSearchAd'] ?? [];
                $rda = $ad['responsiveDisplayAd'] ?? [];
                $textos = static fn (array $assets): array => array_values(array_filter(array_map(
                    static fn ($a) => trim((string) ($a['text'] ?? '')), $assets
                )));
                $titulos = $textos(array_merge($rsa['headlines'] ?? [], isset($rda['longHeadline']) ? [$rda['longHeadline']] : [], $rda['headlines'] ?? []));
                $anuncios[$clave] = $this->adsRepo->upsertAnuncio(
                    $grupoId,
                    (string) ($ad['id'] ?? ''),
                    isset($ad['name']) && $ad['name'] !== '' ? (string) $ad['name'] : null,
                    isset($ad['type']) ? (string) $ad['type'] : null,
                    isset($fila['adGroupAd']['status']) ? (string) $fila['adGroupAd']['status'] : null,
                    $titulos,
                    $textos(array_merge($rsa['descriptions'] ?? [], $rda['descriptions'] ?? [])),
                    isset($ad['finalUrls'][0]) ? (string) $ad['finalUrls'][0] : null,
                );
            }
            $filasAnuncios[] = ['id' => $anuncios[$clave], 'fecha' => (string) $fila['segments']['date']] + $this->metricasAds($fila);
        }

        $this->adsRepo->reemplazarMetricasDetalle('grupo', $cuentaId, $desde, $hasta, $filasGrupos);
        $this->adsRepo->reemplazarMetricasDetalle('anuncio', $cuentaId, $desde, $hasta, $filasAnuncios);

        return ['grupos' => count($grupos), 'anuncios' => count($anuncios), 'filas' => count($filasGrupos) + count($filasAnuncios)];
    }

    /**
     * Métricas de una fila de Google Ads. Los valores en 0 vienen omitidos en
     * el JSON (defaults de proto3).
     *
     * @param array<string, mixed> $fila
     * @return array{gasto:float, impresiones:int, clicks:int, conversiones:float, valor_conversiones:float}
     */
    private function metricasAds(array $fila): array
    {
        $m = $fila['metrics'] ?? [];

        return [
            'gasto' => ((int) ($m['costMicros'] ?? 0)) / 1_000_000,
            'impresiones' => (int) ($m['impressions'] ?? 0),
            'clicks' => (int) ($m['clicks'] ?? 0),
            'conversiones' => (float) ($m['conversions'] ?? 0),
            'valor_conversiones' => (float) ($m['conversionsValue'] ?? 0),
        ];
    }

    /**
     * Importa métricas diarias (totales y por canal) de una propiedad GA4.
     *
     * @return array{importacion_id:int, dias:int, filas_canal:int}
     */
    public function importarAnalytics(int $propiedadId, string $desde, string $hasta, int $usuarioId): array
    {
        $propiedad = $this->gaRepo->buscarPropiedad($propiedadId);
        if ($propiedad === null) {
            throw new RuntimeException("Propiedad GA4 {$propiedadId} no existe.");
        }
        $propertyId = (string) $propiedad['property_id'];

        $importacionId = $this->importacionRepo->crear('ga4', $propiedadId, $usuarioId, $desde, $hasta);
        try {
            $cliente = $this->tokenService->clienteDeConexion(
                $propiedad['conexion_id'] !== null ? (int) $propiedad['conexion_id'] : null,
                'La propiedad de Analytics ' . $propiedad['nombre']
            );
            $rango = [['startDate' => $desde, 'endDate' => $hasta]];

            $diarias = [];
            foreach ($cliente->gaReporte($propertyId, [
                'dateRanges' => $rango,
                'dimensions' => [['name' => 'date']],
                'metrics' => array_map(static fn ($m) => ['name' => $m], array_values(self::GA4_METRICAS_DIARIAS)),
            ]) as $fila) {
                $diarias[] = ['fecha' => $this->fechaGa4($fila['dimensiones'][0])]
                    + $this->mapearMetricas(self::GA4_METRICAS_DIARIAS, $fila['metricas']);
            }

            $canales = [];
            foreach ($cliente->gaReporte($propertyId, [
                'dateRanges' => $rango,
                'dimensions' => [['name' => 'date'], ['name' => 'sessionDefaultChannelGroup']],
                'metrics' => array_map(static fn ($m) => ['name' => $m], array_values(self::GA4_METRICAS_CANAL)),
            ]) as $fila) {
                $canales[] = [
                    'fecha' => $this->fechaGa4($fila['dimensiones'][0]),
                    'canal' => mb_substr($fila['dimensiones'][1] !== '' ? $fila['dimensiones'][1] : '(sin canal)', 0, 100),
                ] + $this->mapearMetricas(self::GA4_METRICAS_CANAL, $fila['metricas']);
            }

            $this->gaRepo->reemplazarMetricas($propiedadId, $desde, $hasta, $diarias, $canales);
            $this->gaRepo->marcarSincronizada($propiedadId);

            $aviso = $diarias === []
                ? "Google Analytics no devolvió datos para {$desde} → {$hasta}: la propiedad no registró tráfico en ese rango."
                : null;
            $this->importacionRepo->marcarCompletada($importacionId, 1, count($diarias) + count($canales), $aviso);
        } catch (Throwable $e) {
            $this->importacionRepo->marcarFallida($importacionId, $e->getMessage());
            throw $e;
        }

        return ['importacion_id' => $importacionId, 'dias' => count($diarias), 'filas_canal' => count($canales)];
    }

    /** @param list<string> $avisos */
    private function sincronizarCuentasAds(GoogleApiClient $cliente, array &$avisos, int $conexionId): int
    {
        $sincronizadas = [];
        // customer_client incluye la propia cuenta (nivel 0) y, si es MCC, todas
        // las cuentas que administra. Las MCC no tienen campañas: las salteamos.
        $gaql = "SELECT customer_client.id, customer_client.descriptive_name, customer_client.currency_code,
                        customer_client.time_zone, customer_client.manager
                   FROM customer_client
                  WHERE customer_client.status = 'ENABLED'";

        foreach ($cliente->adsCuentasAccesibles() as $raiz) {
            try {
                foreach ($cliente->adsBuscar($raiz, $gaql, $raiz) as $fila) {
                    $cc = $fila['customerClient'] ?? [];
                    $id = (string) ($cc['id'] ?? '');
                    if ($id === '' || !empty($cc['manager']) || isset($sincronizadas[$id])) {
                        continue;
                    }
                    $this->adsRepo->upsertCuenta(
                        $id,
                        (string) ($cc['descriptiveName'] ?? '') !== '' ? (string) $cc['descriptiveName'] : "Cuenta {$id}",
                        isset($cc['currencyCode']) ? (string) $cc['currencyCode'] : null,
                        isset($cc['timeZone']) ? (string) $cc['timeZone'] : null,
                        $raiz,
                        $conexionId,
                    );
                    $sincronizadas[$id] = true;
                }
            } catch (GoogleApiException $e) {
                // Cuentas canceladas/suspendidas devuelven error: seguimos con las demás.
                $avisos[] = "Google Ads (cuenta {$raiz}): " . $e->getMessage();
            }
        }

        return count($sincronizadas);
    }

    private function sincronizarPropiedadesGa4(GoogleApiClient $cliente, int $conexionId): int
    {
        $total = 0;
        foreach ($cliente->gaResumenCuentas() as $cuenta) {
            foreach ($cuenta['propertySummaries'] ?? [] as $p) {
                $propertyId = substr((string) ($p['property'] ?? ''), strlen('properties/'));
                if ($propertyId === '') {
                    continue;
                }
                $detalle = [];
                try {
                    $detalle = $cliente->gaPropiedad($propertyId);
                } catch (GoogleApiException) {
                    // Sin moneda/zona no se rompe nada: el reporte las muestra vacías.
                }
                $this->gaRepo->upsertPropiedad(
                    $propertyId,
                    (string) ($p['displayName'] ?? "Propiedad {$propertyId}"),
                    isset($cuenta['displayName']) ? (string) $cuenta['displayName'] : null,
                    isset($detalle['currencyCode']) ? (string) $detalle['currencyCode'] : null,
                    isset($detalle['timeZone']) ? (string) $detalle['timeZone'] : null,
                    $conexionId,
                );
                $total++;
            }
        }

        return $total;
    }

    /** @param array<string, mixed> $fila */
    private function upsertCampania(int $cuentaId, array $fila): int
    {
        $c = $fila['campaign'];
        $micros = $fila['campaignBudget']['amountMicros'] ?? null;

        return $this->adsRepo->upsertCampania(
            $cuentaId,
            (string) $c['id'],
            (string) ($c['name'] ?? 'Sin nombre'),
            isset($c['status']) ? (string) $c['status'] : null,
            isset($c['advertisingChannelType']) ? (string) $c['advertisingChannelType'] : null,
            $micros !== null ? ((int) $micros) / 1_000_000 : null,
        );
    }

    /**
     * @param array<string, string> $mapa columna => métrica GA4, en el orden pedido
     * @param list<string> $valores
     * @return array<string, int|float>
     */
    private function mapearMetricas(array $mapa, array $valores): array
    {
        $resultado = [];
        foreach (array_keys($mapa) as $i => $columna) {
            $valor = (float) ($valores[$i] ?? 0);
            $resultado[$columna] = in_array($columna, ['eventos_clave', 'ingresos'], true) ? round($valor, 2) : (int) round($valor);
        }

        return $resultado;
    }

    /** GA4 devuelve la dimensión date como YYYYMMDD. */
    private function fechaGa4(string $yyyymmdd): string
    {
        return substr($yyyymmdd, 0, 4) . '-' . substr($yyyymmdd, 4, 2) . '-' . substr($yyyymmdd, 6, 2);
    }
}
