<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services;

use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Domain\EtiquetasTiktok;
use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Repositories\GoogleAdsRepository;
use MisterCo\Reports\Repositories\GoogleAnalyticsRepository;
use MisterCo\Reports\Repositories\RedesSocialesRepository;

/**
 * Reporte combinado: campañas de Meta Ads, Google Ads y TikTok Ads,
 * propiedades de Google Analytics y páginas de Facebook / cuentas de Instagram
 * elegidas por el cliente, en un mismo rango.
 *
 * Cada sección sale de las MISMAS consultas que el dashboard de su fuente
 * (DashboardService, GoogleAdsRepository, TiktokReporteService,
 * GoogleAnalyticsRepository, RedesSocialesRepository), así los números coinciden con lo que el cliente
 * ve por separado. Solo se aceptan ids asignados al cliente.
 */
final class ReporteCombinadoService
{
    /** Fuentes del reporte, en el orden en que se muestran. */
    public const FUENTES = [
        'meta' => 'Meta Ads',
        'google_ads' => 'Google Ads',
        'tiktok' => 'TikTok Ads',
        'analytics' => 'Google Analytics',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
    ];

    /** Fuentes orgánicas de Meta y sus indicadores: [etiqueta, columna] (como el dashboard de redes). */
    public const KPIS_REDES = [
        'facebook' => [
            ['Visualizaciones', 'visualizaciones'], ['Espectadores', 'espectadores'], ['Interacciones', 'interacciones'],
            ['Nuevos seguidores', 'nuevos_seguidores'], ['Dejaron de seguir', 'dejaron_de_seguir'], ['Visitas al perfil', 'visitas_perfil'],
        ],
        'instagram' => [
            ['Visualizaciones', 'visualizaciones'], ['Alcance', 'alcance'], ['Cuentas que interactuaron', 'cuentas_interactuaron'],
            ['Interacciones', 'interacciones'], ['Nuevos seguidores', 'nuevos_seguidores'], ['Toques en enlaces', 'toques_enlaces'],
        ],
    ];

    /** Fuentes publicitarias (tienen inversión y se suman en el resumen). */
    public const PUBLICITARIAS = ['meta', 'google_ads', 'tiktok'];

    public const RESULTADOS_META = [
        'conversaciones' => 'conversaciones de WhatsApp',
        'leads' => 'clientes potenciales',
        'interacciones' => 'interacciones',
        'visitas' => 'visitas a destino',
        'visitas_perfil' => 'visitas al perfil',
        'reproducciones' => 'reproducciones de video',
        'conversiones' => 'conversiones',
        'instalaciones' => 'instalaciones',
    ];

    public function __construct(
        private readonly DashboardService $meta,
        private readonly GoogleAdsRepository $googleAds,
        private readonly TiktokReporteService $tiktok,
        private readonly GoogleAnalyticsRepository $analytics,
        private readonly RedesSocialesRepository $redes,
    ) {
    }

    /**
     * Lo que el cliente puede elegir, por fuente (solo lo asignado).
     *
     * @return array<string, list<array{id:int, nombre:string, detalle:string}>>
     */
    public function opciones(int $clienteId): array
    {
        $fila = static fn (int $id, string $nombre, string $detalle): array => ['id' => $id, 'nombre' => $nombre, 'detalle' => $detalle];

        return [
            'meta' => array_map(static fn ($c) => $fila((int) $c['id'], (string) $c['campania'], (string) $c['cuenta_nombre']),
                $this->meta->campaniasDelCliente($clienteId)),
            'google_ads' => array_map(static fn ($c) => $fila((int) $c['id'], (string) $c['campania'], (string) $c['cuenta_nombre']),
                $this->googleAds->campaniasDelCliente($clienteId)),
            'tiktok' => array_map(static fn ($c) => $fila((int) $c['id'], (string) $c['campania'], (string) $c['cuenta_nombre']),
                $this->tiktok->campanias($clienteId)),
            'analytics' => array_map(static fn ($p) => $fila((int) $p['id'], (string) $p['nombre'], (string) ($p['cuenta_nombre'] ?? '')),
                $this->analytics->propiedadesDelCliente($clienteId)),
            'facebook' => array_map(static fn ($p) => $fila((int) $p['id'], (string) $p['nombre'], self::seguidores($p['seguidores'])),
                $this->redes->paginasDelCliente($clienteId)),
            'instagram' => array_map(static fn ($c) => $fila((int) $c['id'], '@' . $c['username'], self::seguidores($c['seguidores'])),
                $this->redes->instagramDelCliente($clienteId)),
        ];
    }

    /**
     * Ids elegidos por fuente (`meta=1,2` o `meta[]=1`), validados contra las
     * opciones. Las fuentes sin elegidos no aparecen.
     *
     * @param array<string, list<array{id:int}>> $opciones
     * @return array<string, list<int>>
     */
    public static function seleccion(Request $request, array $opciones): array
    {
        $seleccion = [];
        foreach (array_keys(self::FUENTES) as $fuente) {
            $valor = $request->input($fuente, '');
            $crudos = is_array($valor) ? $valor : explode(',', (string) $valor);
            $pedidos = array_map('intval', array_filter(array_map(static fn ($v) => trim((string) $v), $crudos), 'ctype_digit'));
            $validos = array_values(array_intersect(array_column($opciones[$fuente] ?? [], 'id'), $pedidos));
            if ($validos !== []) {
                $seleccion[$fuente] = $validos;
            }
        }

        return $seleccion;
    }

    /**
     * Parámetros que reproducen la selección en una URL o formulario.
     *
     * @param array<string, list<int>> $seleccion
     * @return array<string, string>
     */
    public static function parametros(array $seleccion): array
    {
        return array_map(static fn (array $ids): string => implode(',', $ids), $seleccion);
    }

    /**
     * Meses con datos en alguna fuente del cliente (para los accesos rápidos).
     *
     * @return list<string>
     */
    public function meses(int $clienteId): array
    {
        $meses = array_unique(array_merge(
            $this->meta->mesesConDatosDelCliente($clienteId),
            $this->googleAds->mesesConDatos($clienteId),
            $this->tiktok->meses($clienteId),
            $this->analytics->mesesConDatos($clienteId),
            $this->redes->mesesConDatos($clienteId),
        ));
        rsort($meses);

        return array_values($meses);
    }

    /**
     * @param array<string, list<int>> $seleccion
     * @param bool $conDetalle Grupos de anuncios y anuncios de cada campaña (sección grupos_y_anuncios).
     * @return array<string, mixed>
     */
    public function datos(int $clienteId, PeriodoReporte $periodo, array $seleccion, bool $conDetalle = true): array
    {
        [$desde, $hasta] = [$periodo->desde, $periodo->hasta];
        [$desdeAnt, $hastaAnt] = $periodo->rangoAnterior();
        $secciones = [];
        $conActividad = static fn (array $c): bool => (float) $c['gasto'] > 0 || (int) $c['impresiones'] > 0;

        if (isset($seleccion['meta'])) {
            $ids = $seleccion['meta'];
            $campanias = $this->meta->porCampania($clienteId, $desde, $hasta, $ids);
            foreach ($campanias as $i => $c) {
                $campanias[$i]['resultados'] = $this->resultadosMeta($c);
            }
            $totales = $this->meta->totalesGlobales($clienteId, $desde, $hasta, $ids);
            $anterior = $this->meta->totalesGlobales($clienteId, $desdeAnt, $hastaAnt, $ids);
            $detalle = [];
            if ($conDetalle) {
                foreach (array_filter($campanias, $conActividad) as $c) {
                    $cid = (int) $c['campania_id'];
                    $porAdset = [];
                    foreach ($this->meta->anunciosDeCampaniaConMetricas($clienteId, $cid, $desde, $hasta) as $a) {
                        $porAdset[(int) $a['adset_id']][] = $a;
                    }
                    $detalle[$cid] = [
                        'adsets' => $this->meta->adsetsDeCampaniaConMetricas($clienteId, $cid, $desde, $hasta),
                        'anuncios_por_adset' => $porAdset,
                        'resultados_por_tipo' => $this->meta->resultadosPorTipoCampania($clienteId, $cid, $desde, $hasta),
                    ];
                }
            }
            $secciones['meta'] = [
                'moneda' => (string) ($campanias[0]['moneda'] ?? ''),
                'totales' => ['gasto' => (float) $totales['gasto'], 'impresiones' => (int) $totales['impresiones'],
                    'clicks' => (int) $totales['clicks_totales'], 'alcance' => (int) $totales['alcance']],
                'anterior' => ['gasto' => (float) $anterior['gasto'], 'impresiones' => (int) $anterior['impresiones'],
                    'clicks' => (int) $anterior['clicks_totales']],
                'detalle' => $detalle,
                'resultados' => array_map(
                    fn ($r) => ['cantidad' => (float) $r['cantidad'], 'etiqueta' => self::RESULTADOS_META[$r['tipo']] ?? $r['tipo'], 'costo' => $r['costo']],
                    $this->meta->resultadosPorTipoGlobal($clienteId, $desde, $hasta, $ids)
                ),
                'campanias' => $campanias,
                'evolucion' => $this->meta->evolucionDiaria($clienteId, $desde, $hasta, $ids),
            ];
        }

        if (isset($seleccion['google_ads'])) {
            $ids = $seleccion['google_ads'];
            $totales = $this->googleAds->totales($clienteId, $desde, $hasta, $ids);
            $campanias = $this->googleAds->porCampania($clienteId, $desde, $hasta, $ids);
            $anterior = $this->googleAds->totales($clienteId, $desdeAnt, $hastaAnt, $ids);
            $detalle = [];
            if ($conDetalle) {
                foreach (array_filter($campanias, $conActividad) as $c) {
                    $cid = (int) $c['campania_id'];
                    $detalle[$cid] = [
                        'grupos' => $this->googleAds->porGrupo($clienteId, $desde, $hasta, $cid),
                        'anuncios' => $this->googleAds->porAnuncio($clienteId, $desde, $hasta, $cid),
                    ];
                }
            }
            $secciones['google_ads'] = [
                'moneda' => (string) ($campanias[0]['moneda'] ?? $this->monedaGoogle($clienteId)),
                'totales' => $totales,
                'anterior' => ['gasto' => (float) $anterior['gasto'], 'impresiones' => (int) $anterior['impresiones'], 'clicks' => (int) $anterior['clicks']],
                'detalle' => $detalle,
                'resultados' => $totales['conversiones'] > 0
                    ? [['cantidad' => (float) $totales['conversiones'], 'etiqueta' => 'conversiones', 'costo' => $totales['costo_por_conversion']]]
                    : [],
                'campanias' => array_map(static fn ($c) => $c + ['resultados' => $c['conversiones'] > 0
                    ? [['cantidad' => (float) $c['conversiones'], 'etiqueta' => 'conversiones']] : []], $campanias),
                'evolucion' => $this->googleAds->evolucionDiaria($clienteId, $desde, $hasta, $ids),
            ];
        }

        if (isset($seleccion['tiktok'])) {
            $d = $this->tiktok->datos($clienteId, $periodo, $seleccion['tiktok']);
            $detalle = [];
            if ($conDetalle) {
                foreach (array_filter($d['campanias'], $conActividad) as $c) {
                    $dc = $this->tiktok->datosCampania($clienteId, (int) $c['campania_id'], $periodo);
                    if ($dc !== null) {
                        $detalle[(int) $c['campania_id']] = ['grupos' => $dc['grupos'], 'anuncios' => $dc['anuncios'], 'resultado' => $dc['resultado']];
                    }
                }
            }
            $secciones['tiktok'] = [
                'moneda' => (string) $d['moneda'],
                'totales' => $d['totales'],
                'anterior' => ['gasto' => (float) $d['totales_anterior']['gasto'], 'impresiones' => (int) $d['totales_anterior']['impresiones'],
                    'clicks' => (int) $d['totales_anterior']['clicks']],
                'detalle' => $detalle,
                'resultados' => array_values(array_map(
                    static fn ($r) => ['cantidad' => (float) $r['cantidad'], 'etiqueta' => mb_strtolower($r['plural']), 'costo' => $r['costo']],
                    $d['resultados']
                )),
                'campanias' => array_map(static fn ($c) => $c + ['resultados' => $c['resultado']['cantidad'] > 0
                    ? [['cantidad' => (float) $c['resultado']['cantidad'], 'etiqueta' => mb_strtolower($c['resultado']['plural'])]] : []]
                    + ['objetivo_texto' => EtiquetasTiktok::objetivo($c['objetivo'])], $d['campanias']),
                'evolucion' => $d['evolucion'],
                'anuncios_destacados' => $d['anuncios_destacados'],
            ];
        }

        if (isset($seleccion['analytics'])) {
            $ids = $seleccion['analytics'];
            $secciones['analytics'] = [
                'totales' => $this->analytics->totales($clienteId, $desde, $hasta, $ids),
                'propiedades' => $this->analytics->porPropiedad($clienteId, $desde, $hasta, $ids),
                'canales' => $this->analytics->porCanal($clienteId, $desde, $hasta, $ids),
                'evolucion' => $this->analytics->evolucionDiaria($clienteId, $desde, $hasta, $ids),
            ];
        }

        foreach (['facebook', 'instagram'] as $red) {
            if (!isset($seleccion[$red])) {
                continue;
            }
            $ids = $seleccion[$red];
            $metricas = fn (?string $agrupar) => $red === 'facebook'
                ? $this->redes->metricasFacebook($clienteId, $desde, $hasta, $agrupar, $ids)
                : $this->redes->metricasInstagram($clienteId, $desde, $hasta, $agrupar, $ids);
            $entidades = $red === 'facebook' ? $this->redes->paginasDelCliente($clienteId) : $this->redes->instagramDelCliente($clienteId);
            $elegidas = array_filter($entidades, static fn ($e) => in_array((int) $e['id'], $ids, true) && $e['seguidores'] !== null);
            $secciones[$red] = [
                'totales' => $metricas(null)[0] ?? [],
                'por_entidad' => $metricas('entidad'),
                'seguidores' => $elegidas === [] ? null : (int) array_sum(array_column($elegidas, 'seguidores')),
                'cantidad_publicaciones' => $this->redes->cantidadPublicaciones($red, $clienteId, $desde, $hasta, $ids),
                'publicaciones' => $this->redes->publicaciones($red, $clienteId, $desde, $hasta, 5, $ids),
            ];
        }

        return [
            'secciones' => $secciones,
            'resumen' => $this->resumen($secciones),
            'evolucion_inversion' => $this->evolucionInversion($secciones),
            'cantidad_elegida' => array_sum(array_map('count', $seleccion)),
        ];
    }

    /**
     * Comparación por plataforma y total. El total solo se suma si todas las
     * plataformas usan la misma moneda.
     *
     * @param array<string, array<string, mixed>> $secciones
     * @return array{plataformas: list<array<string, mixed>>, total: ?array<string, mixed>, total_anterior: ?array<string, mixed>, moneda: string, por_moneda: array<string, float>}
     */
    private function resumen(array $secciones): array
    {
        $plataformas = [];
        foreach (self::PUBLICITARIAS as $fuente) {
            if (!isset($secciones[$fuente])) {
                continue;
            }
            $s = $secciones[$fuente];
            $gasto = (float) $s['totales']['gasto'];
            $impresiones = (int) $s['totales']['impresiones'];
            $clicks = (int) $s['totales']['clicks'];
            $plataformas[] = [
                'fuente' => $fuente,
                'nombre' => self::FUENTES[$fuente],
                'moneda' => $s['moneda'],
                'campanias' => count($s['campanias']),
                'gasto' => $gasto,
                'impresiones' => $impresiones,
                'clicks' => $clicks,
                'ctr' => $impresiones > 0 ? $clicks / $impresiones * 100 : null,
                'cpc' => $clicks > 0 ? $gasto / $clicks : null,
                'cpm' => $impresiones > 0 ? $gasto / $impresiones * 1000 : null,
                'resultados' => $s['resultados'],
                'anterior' => self::conDerivadas($s['anterior']),
            ];
        }
        // Resumen de la inversión (costos) por moneda: una tabla por cada una.
        $porMoneda = [];
        foreach ($plataformas as $p) {
            $porMoneda[$p['moneda']] = ($porMoneda[$p['moneda']] ?? 0.0) + $p['gasto'];
        }

        $monedas = array_unique(array_filter(array_column($plataformas, 'moneda')));
        $total = null;
        $totalAnterior = null;
        if ($plataformas !== [] && count($monedas) <= 1) {
            $sumar = static fn (array $filas): array => self::conDerivadas([
                'gasto' => array_sum(array_column($filas, 'gasto')),
                'impresiones' => array_sum(array_column($filas, 'impresiones')),
                'clicks' => array_sum(array_column($filas, 'clicks')),
            ]);
            $total = $sumar($plataformas);
            $totalAnterior = $sumar(array_column($plataformas, 'anterior'));
        }

        return [
            'plataformas' => $plataformas,
            'total' => $total,
            'total_anterior' => $totalAnterior,
            'moneda' => (string) (reset($monedas) ?: ''),
            'por_moneda' => $porMoneda,
        ];
    }

    /**
     * Inversión por plataforma para guardar en el historial (referencia).
     *
     * @param array<string, mixed> $resumen Salida de resumen().
     * @return list<array{fuente:string, nombre:string, moneda:string, gasto:float}>
     */
    public static function resumenParaHistorial(array $resumen): array
    {
        return array_map(static fn (array $p): array => [
            'fuente' => $p['fuente'], 'nombre' => $p['nombre'], 'moneda' => $p['moneda'], 'gasto' => round((float) $p['gasto'], 2),
        ], $resumen['plataformas']);
    }

    /**
     * @param array<string, int|float> $t gasto, impresiones, clicks
     * @return array<string, int|float|null>
     */
    private static function conDerivadas(array $t): array
    {
        $gasto = (float) ($t['gasto'] ?? 0);
        $impresiones = (int) ($t['impresiones'] ?? 0);
        $clicks = (int) ($t['clicks'] ?? 0);

        return [
            'gasto' => $gasto,
            'impresiones' => $impresiones,
            'clicks' => $clicks,
            'ctr' => $impresiones > 0 ? $clicks / $impresiones * 100 : null,
            'cpc' => $clicks > 0 ? $gasto / $clicks : null,
            'cpm' => $impresiones > 0 ? $gasto / $impresiones * 1000 : null,
        ];
    }

    /**
     * Inversión diaria por plataforma, una fila por fecha (para el gráfico).
     *
     * @param array<string, array<string, mixed>> $secciones
     * @return list<array<string, mixed>>
     */
    private function evolucionInversion(array $secciones): array
    {
        $porFecha = [];
        foreach (self::PUBLICITARIAS as $fuente) {
            foreach ($secciones[$fuente]['evolucion'] ?? [] as $e) {
                $fecha = (string) $e['fecha'];
                $porFecha[$fecha] ??= ['fecha' => $fecha] + array_fill_keys(self::PUBLICITARIAS, 0.0);
                $porFecha[$fecha][$fuente] += (float) $e['gasto'];
            }
        }
        ksort($porFecha);

        return array_values($porFecha);
    }

    /**
     * Resultados de una campaña de Meta por tipo, solo los que tienen volumen.
     *
     * @param array<string, mixed> $c
     * @return list<array{cantidad: float, etiqueta: string}>
     */
    private function resultadosMeta(array $c): array
    {
        $resultados = [];
        foreach (self::RESULTADOS_META as $tipo => $etiqueta) {
            if ((float) ($c[$tipo] ?? 0) > 0) {
                $resultados[] = ['cantidad' => (float) $c[$tipo], 'etiqueta' => $etiqueta];
            }
        }

        return $resultados;
    }

    private static function seguidores(mixed $n): string
    {
        return $n === null ? '' : number_format((int) $n, 0, ',', '.') . ' seguidores';
    }

    private function monedaGoogle(int $clienteId): string
    {
        return (string) ($this->googleAds->campaniasDelCliente($clienteId)[0]['moneda'] ?? '');
    }
}
