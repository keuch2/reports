<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services;

use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Repositories\CacheApiRepository;
use MisterCo\Reports\Repositories\GoogleAnalyticsRepository;
use MisterCo\Reports\Repositories\RevisionTecnicaRepository;
use MisterCo\Reports\Repositories\SearchConsoleRepository;
use MisterCo\Reports\Services\Google\GoogleApiClient;
use MisterCo\Reports\Services\Google\GoogleApiException;
use MisterCo\Reports\Services\Google\GoogleTokenService;

/**
 * Informe web completo de un cliente: Google Analytics 4 (tráfico, páginas,
 * navegación, contactos, navegadores) y Search Console (posicionamiento).
 *
 * Se consulta en vivo a las APIs de Google con la conexión de cada propiedad o
 * sitio, y cada consulta queda en caché (CacheApiRepository): 24 h para
 * períodos cerrados, 3 h si el período incluye hoy. Única fuente para el
 * dashboard y el PDF, así ambos muestran lo mismo.
 */
final class AnaliticaWebService
{
    private const CACHE_CERRADO = 86400;
    private const CACHE_ABIERTO = 10800;

    /** Canales de GA4 en español (sessionDefaultChannelGroup). */
    private const CANALES = [
        'Organic Search' => 'Google orgánico (búsqueda)', 'Direct' => 'Acceso directo',
        'Organic Social' => 'Redes sociales', 'Paid Social' => 'Redes sociales (pagado)',
        'Paid Search' => 'Búsqueda pagada', 'Paid Other' => 'Otras campañas pagadas',
        'Display' => 'Display', 'Cross-network' => 'Campañas multicanal', 'Referral' => 'Sitios referidos',
        'Email' => 'Email', 'Organic Video' => 'Video', 'Paid Video' => 'Video (pagado)',
        'Organic Shopping' => 'Shopping', 'Paid Shopping' => 'Shopping (pagado)', 'Affiliates' => 'Afiliados',
        'SMS' => 'SMS', 'Audio' => 'Audio', 'AI Assistant' => 'Asistentes de IA (ChatGPT, Gemini…)', 'Mobile Push Notifications' => 'Notificaciones', 'Unassigned' => 'Sin asignar',
    ];

    private const DISPOSITIVOS = ['mobile' => 'Celular', 'desktop' => 'Computadora', 'tablet' => 'Tablet', 'smart tv' => 'Smart TV'];

    /** Tipos de contacto y cómo se reconocen en nombres de evento y URLs de clic. */
    private const CONTACTOS = [
        'whatsapp' => ['WhatsApp', '/wa\.me|whatsapp/i'],
        'telefono' => ['Llamadas', '/^tel:|phone|llamad|telefon|call/i'],
        'email' => ['Correo', '/^mailto:|e-?mail|correo/i'],
        'formulario' => ['Formularios', '/form_submit|generate_lead|formulario|contact|lead|submit/i'],
        'ubicacion' => ['Ubicación / sucursales', '/maps\.google|google\.[a-z.]+\/maps|goo\.gl\/maps|maps\.app|ubicaci|sucursal|direcci/i'],
    ];

    /** Eventos automáticos de GA4 que no son contactos aunque su nombre coincida. */
    private const EVENTOS_NO_CONTACTO = ['form_start', 'page_view', 'session_start', 'first_visit', 'user_engagement', 'scroll', 'view_search_results', 'file_download', 'video_start', 'video_progress', 'video_complete'];

    private ?GoogleApiClient $clienteGa = null;
    private ?GoogleApiClient $clienteSc = null;

    public function __construct(
        private readonly GoogleTokenService $tokens,
        private readonly GoogleAnalyticsRepository $ga,
        private readonly SearchConsoleRepository $sc,
        private readonly CacheApiRepository $cache,
        private readonly RevisionTecnicaRepository $revisiones,
    ) {
    }

    public function tieneDatos(int $clienteId): bool
    {
        return $this->ga->idsAsignadas($clienteId) !== [] || $this->sc->idsAsignados($clienteId) !== [];
    }

    /**
     * Meses para el filtro de período: los últimos 13 (no dependen de importar).
     *
     * @return list<string>
     */
    public static function meses(): array
    {
        $meses = [];
        for ($i = 0; $i < 13; $i++) {
            $meses[] = date('Y-m', strtotime(date('Y-m-01') . " -{$i} months"));
        }

        return $meses;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(int $clienteId, PeriodoReporte $periodo, ?int $propiedadId = null, ?int $sitioId = null): array
    {
        $propiedades = $this->ga->propiedadesDelCliente($clienteId);
        $sitios = $this->sc->sitiosDelCliente($clienteId);
        $propiedad = self::elegir($propiedades, $propiedadId);
        $sitio = self::elegir($sitios, $sitioId) ?? ($propiedad !== null ? self::sitioParecido($sitios, (string) $propiedad['nombre']) : null);
        [$desdeAnt, $hastaAnt] = $periodo->rangoAnterior();
        $ttl = $periodo->hasta >= date('Y-m-d') ? self::CACHE_ABIERTO : self::CACHE_CERRADO;

        $ga4 = null;
        $errorGa4 = null;
        if ($propiedad !== null) {
            try {
                $this->clienteGa = null;
                $ga4 = $this->analizarGa4($propiedad, $periodo->desde, $periodo->hasta, $desdeAnt, $hastaAnt, $ttl);
            } catch (GoogleApiException $e) {
                $errorGa4 = $this->mensaje($e);
            }
        }

        $searchConsole = null;
        $errorSc = null;
        if ($sitio !== null) {
            try {
                $this->clienteSc = null;
                $searchConsole = $this->analizarSearchConsole($sitio, $periodo->desde, $periodo->hasta, $desdeAnt, $hastaAnt, $ttl, $clienteId);
            } catch (GoogleApiException $e) {
                $errorSc = $this->mensaje($e);
            }
        }

        // Funcionamiento técnico: la última revisión del sitio (velocidad, 404, enlaces rotos).
        $host = $sitio !== null ? self::hostDeSitio((string) $sitio['site_url']) : ($ga4['hosts'][0] ?? null);
        $dominio = $host !== null && $host !== '' ? RevisionTecnicaService::dominio($host) : null;

        return [
            'propiedades' => $propiedades,
            'propiedad' => $propiedad,
            'sitios' => $sitios,
            'sitio' => $sitio,
            'dominio' => $dominio,
            'revision' => $dominio !== null ? $this->revisiones->resultado($dominio) : null,
            'revision_en_curso' => $dominio !== null && $this->revisiones->enCurso($dominio) !== null,
            'ga4' => $ga4,
            'error_ga4' => $errorGa4,
            'search_console' => $searchConsole,
            'error_search_console' => $errorSc,
        ];
    }

    /** Vacía el caché de una propiedad y un sitio (botón "Actualizar datos"). */
    public function olvidar(?int $propiedadId, ?int $sitioId): void
    {
        if ($propiedadId !== null) {
            $this->cache->olvidarPrefijo('ga4:' . $propiedadId);
        }
        if ($sitioId !== null) {
            $this->cache->olvidarPrefijo('sc:' . $sitioId);
        }
    }

    /**
     * Sitio a revisar en "Funcionamiento técnico": el de la propiedad o sitio
     * elegidos, con su página de inicio y las 4 páginas más visitadas del mes
     * (las que se miden con PageSpeed).
     *
     * @return array{dominio:string, url:string, paginas:list<string>}|null
     */
    public function objetivoRevision(int $clienteId, ?int $propiedadId, ?int $sitioId): ?array
    {
        $propiedades = $this->ga->propiedadesDelCliente($clienteId);
        $sitios = $this->sc->sitiosDelCliente($clienteId);
        $propiedad = self::elegir($propiedades, $propiedadId);
        $sitio = self::elegir($sitios, $sitioId) ?? ($propiedad !== null ? self::sitioParecido($sitios, (string) $propiedad['nombre']) : null);

        $host = $sitio !== null ? self::hostDeSitio((string) $sitio['site_url']) : null;
        $rutas = [];
        if ($propiedad !== null) {
            $body = ['dateRanges' => [['startDate' => date('Y-m-d', strtotime('-30 days')), 'endDate' => date('Y-m-d', strtotime('-1 day'))]],
                'dimensions' => [['name' => 'hostName'], ['name' => 'pagePath']], 'metrics' => [['name' => 'screenPageViews']],
                'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]], 'limit' => 50];
            try {
                $filas = $this->cache->recordar('ga4:' . (int) $propiedad['id'], $body, self::CACHE_CERRADO, fn (): array => $this->tokens->clienteDeConexion(
                    $propiedad['conexion_id'] !== null ? (int) $propiedad['conexion_id'] : null, 'La propiedad de Analytics ' . $propiedad['nombre']
                )->gaConsulta((string) $propiedad['property_id'], $body));
            } catch (GoogleApiException) {
                $filas = [];
            }
            $porHost = [];
            foreach ($filas as $f) {
                if (preg_match('/^(localhost|[\d.]+)$|translate\.goog$/', $f['hostName'])) {
                    continue;
                }
                $porHost[$f['hostName']] = ($porHost[$f['hostName']] ?? 0) + (int) $f['screenPageViews'];
            }
            arsort($porHost);
            $host ??= array_key_first($porHost);
            foreach ($filas as $f) {
                if (RevisionTecnicaService::dominio($f['hostName']) === RevisionTecnicaService::dominio((string) $host) && $f['pagePath'] !== '/' && $f['pagePath'] !== '' && $f['pagePath'][0] === '/' && count($rutas) < 4) {
                    $rutas[] = $f['pagePath'];
                }
            }
        }
        if ($host === null || $host === '') {
            return null;
        }
        $inicio = 'https://' . $host . '/';

        return [
            'dominio' => RevisionTecnicaService::dominio($host),
            'url' => $inicio,
            'paginas' => array_values(array_unique(array_merge([$inicio], array_map(static fn ($r) => 'https://' . $host . $r, $rutas)))),
        ];
    }

    /** Host de un sitio de Search Console ("sc-domain:x.com" o "https://www.x.com/"). */
    private static function hostDeSitio(string $siteUrl): string
    {
        return strtolower((string) parse_url(str_replace('sc-domain:', 'https://', $siteUrl), PHP_URL_HOST));
    }

    // --- Google Analytics 4 --------------------------------------------------

    /**
     * @param array<string, mixed> $propiedad
     * @return array<string, mixed>
     */
    private function analizarGa4(array $propiedad, string $desde, string $hasta, string $desdeAnt, string $hastaAnt, int $ttl): array
    {
        $pid = (string) $propiedad['property_id'];
        $fuente = 'ga4:' . (int) $propiedad['id'];
        $actual = [['startDate' => $desde, 'endDate' => $hasta]];
        $conectar = function () use ($propiedad): GoogleApiClient {
            return $this->clienteGa ??= $this->tokens->clienteDeConexion(
                $propiedad['conexion_id'] !== null ? (int) $propiedad['conexion_id'] : null,
                'La propiedad de Analytics ' . $propiedad['nombre']
            );
        };
        $ga = fn (array $body): array => $this->cache->recordar($fuente, $body, $ttl, static fn (): array => $conectar()->gaConsulta($pid, $body));
        $m = static fn (array $nombres): array => array_map(static fn ($n) => ['name' => $n], $nombres);
        $d = $m;
        $orden = static fn (string $metrica, bool $desc = true): array => [['metric' => ['metricName' => $metrica], 'desc' => $desc]];
        $filtroEvento = static fn (string $patron): array => ['filter' => ['fieldName' => 'eventName', 'stringFilter' => [
            'matchType' => 'FULL_REGEXP', 'value' => $patron, 'caseSensitive' => false,
        ]]];
        $metricasTotales = ['totalUsers', 'newUsers', 'sessions', 'engagedSessions', 'screenPageViews', 'engagementRate',
            'bounceRate', 'averageSessionDuration', 'userEngagementDuration', 'keyEvents'];

        // Todas las consultas independientes: las que no están en caché se piden
        // a GA4 de a 5 por llamada (batchRunReports) en lugar de una por una.
        $q = [
            'totales' => ['dateRanges' => [['startDate' => $desde, 'endDate' => $hasta, 'name' => 'actual'], ['startDate' => $desdeAnt, 'endDate' => $hastaAnt, 'name' => 'anterior']],
                'metrics' => $m($metricasTotales)],
            'mensual' => ['dateRanges' => [['startDate' => date('Y-m-01', strtotime(substr($hasta, 0, 7) . '-01 -12 months')), 'endDate' => $hasta]],
                'dimensions' => $d(['yearMonth']), 'metrics' => $m(['totalUsers', 'sessions', 'screenPageViews']),
                'orderBys' => [['dimension' => ['dimensionName' => 'yearMonth']]]],
            'canales' => ['dateRanges' => $actual, 'dimensions' => $d(['sessionDefaultChannelGroup']),
                'metrics' => $m(['sessions', 'totalUsers', 'engagementRate', 'keyEvents']), 'orderBys' => $orden('sessions'), 'limit' => 25],
            'fuentes' => ['dateRanges' => $actual, 'dimensions' => $d(['sessionSourceMedium']),
                'metrics' => $m(['sessions', 'totalUsers', 'keyEvents']), 'orderBys' => $orden('sessions'), 'limit' => 15],
            'dispositivos' => ['dateRanges' => $actual, 'dimensions' => $d(['deviceCategory']),
                'metrics' => $m(['sessions', 'totalUsers', 'engagementRate', 'averageSessionDuration']), 'orderBys' => $orden('sessions')],
            'ciudades' => ['dateRanges' => $actual, 'dimensions' => $d(['city', 'region']),
                'metrics' => $m(['totalUsers', 'sessions']), 'orderBys' => $orden('totalUsers'), 'limit' => 15],
            'navegadores' => ['dateRanges' => $actual, 'dimensions' => $d(['browser', 'deviceCategory']),
                'metrics' => $m(['sessions', 'engagementRate', 'averageSessionDuration', 'bounceRate']), 'orderBys' => $orden('sessions'), 'limit' => 20],
            'paginas' => ['dateRanges' => $actual, 'dimensions' => $d(['pagePath', 'pageTitle']),
                'metrics' => $m(['screenPageViews', 'totalUsers', 'userEngagementDuration', 'keyEvents']), 'orderBys' => $orden('screenPageViews'), 'limit' => 500],
            'paginas_anteriores' => ['dateRanges' => [['startDate' => $desdeAnt, 'endDate' => $hastaAnt]], 'dimensions' => $d(['pagePath']),
                'metrics' => $m(['screenPageViews']), 'orderBys' => $orden('screenPageViews'), 'limit' => 500],
            'entradas' => ['dateRanges' => $actual, 'dimensions' => $d(['landingPage']),
                'metrics' => $m(['sessions', 'engagementRate', 'bounceRate', 'averageSessionDuration', 'keyEvents']), 'orderBys' => $orden('sessions'), 'limit' => 50],
            'hosts' => ['dateRanges' => $actual, 'dimensions' => $d(['hostName']), 'metrics' => $m(['screenPageViews']),
                'orderBys' => $orden('screenPageViews'), 'limit' => 5],
            'recorridos' => ['dateRanges' => $actual, 'dimensions' => $d(['pageReferrer', 'pagePath']),
                'metrics' => $m(['screenPageViews']), 'orderBys' => $orden('screenPageViews'), 'limit' => 1000],
            'busquedas' => ['dateRanges' => $actual, 'dimensions' => $d(['searchTerm']), 'metrics' => $m(['eventCount']),
                'dimensionFilter' => $filtroEvento('view_search_results'), 'orderBys' => $orden('eventCount'), 'limit' => 25],
            'eventos' => ['dateRanges' => $actual, 'dimensions' => $d(['eventName']), 'metrics' => $m(['eventCount', 'totalUsers']),
                'orderBys' => $orden('eventCount'), 'limit' => 100],
            'clics' => ['dateRanges' => $actual, 'dimensions' => $d(['linkUrl', 'pagePath', 'sessionDefaultChannelGroup']), 'metrics' => $m(['eventCount']),
                'dimensionFilter' => $filtroEvento('click'), 'orderBys' => $orden('eventCount'), 'limit' => 1000],
            // Páginas de error que vieron los usuarios (título de 404) y desde dónde llegaron.
            'errores' => ['dateRanges' => $actual, 'dimensions' => $d(['pagePath', 'pageTitle', 'pageReferrer']), 'metrics' => $m(['screenPageViews']),
                'dimensionFilter' => ['filter' => ['fieldName' => 'pageTitle', 'stringFilter' => [
                    'matchType' => 'FULL_REGEXP', 'value' => '.*(404|not found|no encontrad|no se encontr|no existe|page missing).*', 'caseSensitive' => false,
                ]]], 'orderBys' => $orden('screenPageViews'), 'limit' => 300],
        ];
        $this->precargarGa4($fuente, $pid, $q, $ttl, $conectar);

        // 1. Totales del período y del anterior.
        $totales = ['actual' => [], 'anterior' => []];
        foreach ($ga($q['totales']) as $f) {
            $totales[$f['dateRange'] ?? 'actual'] = self::numeros($f, $metricasTotales);
        }

        // 2. Evolución mensual (últimos 13 meses hasta el fin del período).
        $mensual = array_map(fn ($f) => self::numeros($f, ['totalUsers', 'sessions', 'screenPageViews']) + ['mes' => $f['yearMonth']], $ga($q['mensual']));

        // 3. Fuentes de tráfico, fuente/medio, dispositivos, ciudades y navegadores.
        $canales = array_map(fn ($f) => self::numeros($f, ['sessions', 'totalUsers', 'engagementRate', 'keyEvents'])
            + ['canal' => self::CANALES[$f['sessionDefaultChannelGroup']] ?? $f['sessionDefaultChannelGroup']], $ga($q['canales']));
        $fuentes = array_map(fn ($f) => self::numeros($f, ['sessions', 'totalUsers', 'keyEvents']) + ['fuente' => $f['sessionSourceMedium']], $ga($q['fuentes']));
        $dispositivos = array_map(fn ($f) => self::numeros($f, ['sessions', 'totalUsers', 'engagementRate', 'averageSessionDuration'])
            + ['dispositivo' => self::DISPOSITIVOS[$f['deviceCategory']] ?? ucfirst($f['deviceCategory'])], $ga($q['dispositivos']));
        $ciudades = array_map(fn ($f) => self::numeros($f, ['totalUsers', 'sessions'])
            + ['ciudad' => $f['city'] === '(not set)' ? 'Sin identificar' : $f['city'], 'region' => $f['region'] === '(not set)' ? '' : $f['region']], $ga($q['ciudades']));
        $navegadores = array_map(fn ($f) => self::numeros($f, ['sessions', 'engagementRate', 'averageSessionDuration', 'bounceRate'])
            + ['navegador' => $f['browser'], 'dispositivo' => self::DISPOSITIVOS[$f['deviceCategory']] ?? $f['deviceCategory']], $ga($q['navegadores']));

        // 4. Páginas (actual y anterior, para la variación mes a mes) y páginas de entrada.
        $paginas = $this->agruparPaginas($ga($q['paginas']));
        $paginasAnteriores = [];
        foreach ($ga($q['paginas_anteriores']) as $f) {
            $paginasAnteriores[$f['pagePath']] = (int) $f['screenPageViews'];
        }
        $entradas = array_map(fn ($f) => self::numeros($f, ['sessions', 'engagementRate', 'bounceRate', 'averageSessionDuration', 'keyEvents'])
            + ['pagina' => $f['landingPage']], $ga($q['entradas']));

        // 5. Navegación: de qué página a qué página se mueven (pageReferrer → pagePath).
        $hosts = array_column($ga($q['hosts']), 'hostName');
        $recorridos = $this->recorridosInternos($ga($q['recorridos']), $hosts);
        $busquedas = array_map(static fn ($f) => ['termino' => $f['searchTerm'], 'veces' => (int) $f['eventCount']],
            array_values(array_filter($ga($q['busquedas']), static fn ($f) => $f['searchTerm'] !== '' && $f['searchTerm'] !== '(not set)')));

        // 6. Eventos y contactos (los eventos con nombre de contacto dependen de la lista de eventos).
        $eventos = array_map(static fn ($f) => ['evento' => $f['eventName'], 'veces' => (int) $f['eventCount'], 'usuarios' => (int) $f['totalUsers']], $ga($q['eventos']));
        $clics = $ga($q['clics']);
        $nombresContacto = array_values(array_filter(array_column($eventos, 'evento'), fn ($e) => $e !== 'click'
            && !in_array($e, self::EVENTOS_NO_CONTACTO, true) && self::tipoContacto($e) !== null));
        $eventosContacto = $nombresContacto === [] ? [] : $ga(['dateRanges' => $actual,
            'dimensions' => $d(['eventName', 'pagePath', 'sessionDefaultChannelGroup']), 'metrics' => $m(['eventCount']),
            'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => $nombresContacto]]],
            'orderBys' => $orden('eventCount'), 'limit' => 1000]);
        $contactos = $this->contactos($clics, $eventosContacto, $eventos);

        return [
            'totales' => $totales,
            'mensual' => $mensual,
            'canales' => $canales,
            'fuentes' => $fuentes,
            'dispositivos' => $dispositivos,
            'ciudades' => $ciudades,
            'navegadores' => self::navegadoresConProblemas($navegadores, (float) ($totales['actual']['engagementRate'] ?? 0)),
            'paginas' => $this->analizarPaginas($paginas, $paginasAnteriores, $contactos['por_pagina']),
            'entradas' => $entradas,
            'abandono' => array_slice(self::ordenar(array_values(array_filter($entradas, static fn ($e) => $e['sessions'] >= 20)), 'bounceRate'), 0, 10),
            'recorridos' => $recorridos,
            'busquedas' => $busquedas,
            'contactos' => $contactos,
            'enlaces_pocos_clics' => $this->enlacesPocosClics($clics),
            'errores' => self::paginasDeError($ga($q['errores']), $hosts),
            'hosts' => $hosts,
        ];
    }

    /**
     * Trae a caché, de a 5 por llamada (batchRunReports), las consultas que
     * todavía no están. Después cada consulta se lee del caché.
     *
     * @param array<string, array<string, mixed>> $consultas
     * @param callable(): GoogleApiClient $conectar
     */
    private function precargarGa4(string $fuente, string $propertyId, array $consultas, int $ttl, callable $conectar): void
    {
        $faltan = array_values(array_filter($consultas, fn ($body) => !$this->cache->tiene($fuente, $body)));
        foreach (array_chunk($faltan, 5) as $lote) {
            foreach ($conectar()->gaLote($propertyId, $lote) as $i => $filas) {
                $this->cache->guardar($fuente, $lote[$i], $ttl, $filas);
            }
        }
    }

    /**
     * Las filas pagePath + pageTitle a una por página (una página puede tener
     * varios títulos). Tiempo medio = segundos de interacción / vistas.
     *
     * @param list<array<string, string>> $filas
     * @return array<string, array<string, mixed>>
     */
    private function agruparPaginas(array $filas): array
    {
        $paginas = [];
        foreach ($filas as $f) {
            $p = $f['pagePath'];
            $paginas[$p] ??= ['pagina' => $p, 'titulo' => $f['pageTitle'], 'vistas' => 0, 'usuarios' => 0, 'segundos' => 0.0, 'conversiones' => 0.0];
            $paginas[$p]['vistas'] += (int) $f['screenPageViews'];
            $paginas[$p]['usuarios'] += (int) $f['totalUsers'];
            $paginas[$p]['segundos'] += (float) $f['userEngagementDuration'];
            $paginas[$p]['conversiones'] += (float) $f['keyEvents'];
        }
        foreach ($paginas as $p => $x) {
            $paginas[$p]['tiempo_medio'] = $x['vistas'] > 0 ? $x['segundos'] / $x['vistas'] : null;
        }

        return $paginas;
    }

    /**
     * Rankings de páginas: más y menos visitadas, variaciones contra el período
     * anterior, con tráfico pero sin acción, y secciones del sitio.
     *
     * @param array<string, array<string, mixed>> $paginas
     * @param array<string, int> $anteriores
     * @param array<string, int> $contactosPorPagina
     * @return array<string, mixed>
     */
    private function analizarPaginas(array $paginas, array $anteriores, array $contactosPorPagina): array
    {
        $lista = array_values($paginas);
        $totalVistas = array_sum(array_column($lista, 'vistas'));

        $variaciones = [];
        foreach ($lista as $p) {
            $antes = $anteriores[$p['pagina']] ?? 0;
            if (max($antes, $p['vistas']) >= 30) {
                $variaciones[] = $p + ['antes' => $antes, 'cambio' => $p['vistas'] - $antes,
                    'cambio_pct' => $antes > 0 ? ($p['vistas'] - $antes) / $antes * 100 : null];
            }
        }
        foreach ($anteriores as $pagina => $antes) {
            if (!isset($paginas[$pagina]) && $antes >= 30) {
                $variaciones[] = ['pagina' => $pagina, 'titulo' => '', 'vistas' => 0, 'antes' => $antes, 'cambio' => -$antes, 'cambio_pct' => -100.0];
            }
        }
        $suben = self::ordenar(array_values(array_filter($variaciones, static fn ($v) => $v['cambio'] > 0)), 'cambio');
        $bajan = self::ordenar(array_values(array_filter($variaciones, static fn ($v) => $v['cambio'] < 0)), 'cambio', false);

        // Con buen volumen y ninguna acción: ni contactos ni eventos clave.
        $umbral = max(30, (int) round($totalVistas * 0.01));
        $sinAccion = array_values(array_filter($lista, static fn ($p) => $p['vistas'] >= $umbral
            && $p['conversiones'] <= 0 && ($contactosPorPagina[$p['pagina']] ?? 0) === 0));

        return [
            'total_vistas' => $totalVistas,
            'mas_vistas' => array_slice($lista, 0, 20),
            'menos_vistas' => array_slice(self::ordenar(array_values(array_filter($lista, static fn ($p) => $p['vistas'] > 0)), 'vistas', false), 0, 15),
            'suben' => array_slice($suben, 0, 10),
            'bajan' => array_slice($bajan, 0, 10),
            'sin_accion' => array_slice($sinAccion, 0, 10),
            'secciones' => self::secciones($lista),
        ];
    }

    /**
     * Vistas por sección del sitio (primer y segundo nivel de la URL): sirve
     * para ver marcas, divisiones, productos o modelos más consultados.
     *
     * @param list<array<string, mixed>> $paginas
     * @return array{nivel1: list<array<string, mixed>>, nivel2: list<array<string, mixed>>}
     */
    private static function secciones(array $paginas): array
    {
        $n1 = [];
        $n2 = [];
        foreach ($paginas as $p) {
            $partes = array_values(array_filter(explode('/', (string) parse_url((string) $p['pagina'], PHP_URL_PATH))));
            if ($partes === []) {
                continue;
            }
            // Solo carpetas: "/Historia.php" es una página, no una sección.
            $esCarpeta = count($partes) > 1 || str_ends_with((string) parse_url((string) $p['pagina'], PHP_URL_PATH), '/');
            if (!$esCarpeta) {
                continue;
            }
            $s1 = '/' . $partes[0] . '/';
            $n1[$s1] = ($n1[$s1] ?? 0) + $p['vistas'];
            if (isset($partes[1])) {
                $s2 = $s1 . $partes[1] . '/';
                $n2[$s2] = ($n2[$s2] ?? 0) + $p['vistas'];
            }
        }
        arsort($n1);
        arsort($n2);
        $fila = static fn (array $mapa, int $n): array => array_map(
            static fn ($s, $v) => ['seccion' => $s, 'vistas' => $v], array_keys(array_slice($mapa, 0, $n, true)), array_slice($mapa, 0, $n, true)
        );

        return ['nivel1' => $fila($n1, 12), 'nivel2' => $fila($n2, 20)];
    }

    /**
     * Pasos internos más frecuentes "página A → página B" (la referencia es del
     * mismo sitio). Es la aproximación de recorridos que permite la API de GA4.
     *
     * @param list<array<string, string>> $filas
     * @param list<string> $hosts
     * @return list<array{desde: string, hacia: string, veces: int}>
     */
    private function recorridosInternos(array $filas, array $hosts): array
    {
        $hosts = array_map(static fn ($h) => preg_replace('/^www\./', '', $h), $hosts);
        $pasos = [];
        foreach ($filas as $f) {
            $ref = $f['pageReferrer'];
            $host = preg_replace('/^www\./', '', (string) parse_url($ref, PHP_URL_HOST));
            if ($host === '' || !in_array($host, $hosts, true)) {
                continue;
            }
            $desde = (string) (parse_url($ref, PHP_URL_PATH) ?: '/');
            if ($desde === $f['pagePath']) {
                continue;
            }
            $clave = $desde . '→' . $f['pagePath'];
            $pasos[$clave] = ['desde' => $desde, 'hacia' => $f['pagePath'], 'veces' => ($pasos[$clave]['veces'] ?? 0) + (int) $f['screenPageViews']];
        }

        return array_slice(self::ordenar(array_values($pasos), 'veces'), 0, 20);
    }

    /**
     * Contactos por tipo, por página y por canal, desde los clics en enlaces
     * (evento automático "click": WhatsApp, mapas…) y los eventos con nombre de
     * contacto (formularios, llamadas, correos…). Indica qué tipos no se miden.
     *
     * @param list<array<string, string>> $clics
     * @param list<array<string, string>> $eventosContacto
     * @param list<array<string, mixed>> $eventos
     * @return array<string, mixed>
     */
    private function contactos(array $clics, array $eventosContacto, array $eventos): array
    {
        $porTipo = array_fill_keys(array_keys(self::CONTACTOS), 0);
        $porPagina = [];
        $porPaginaTipo = [];
        $porCanal = [];
        $sumar = function (string $tipo, string $pagina, string $canal, int $n) use (&$porTipo, &$porPagina, &$porPaginaTipo, &$porCanal): void {
            $porTipo[$tipo] += $n;
            $porPagina[$pagina] = ($porPagina[$pagina] ?? 0) + $n;
            $porPaginaTipo[$pagina][$tipo] = ($porPaginaTipo[$pagina][$tipo] ?? 0) + $n;
            $canal = self::CANALES[$canal] ?? $canal;
            $porCanal[$canal] = ($porCanal[$canal] ?? 0) + $n;
        };
        foreach ($clics as $c) {
            $tipo = self::tipoContacto($c['linkUrl']);
            if ($tipo !== null) {
                $sumar($tipo, $c['pagePath'], $c['sessionDefaultChannelGroup'], (int) $c['eventCount']);
            }
        }
        foreach ($eventosContacto as $e) {
            $tipo = self::tipoContacto($e['eventName']);
            if ($tipo !== null) {
                $sumar($tipo, $e['pagePath'], $e['sessionDefaultChannelGroup'], (int) $e['eventCount']);
            }
        }
        arsort($porPagina);
        arsort($porCanal);

        $veces = array_column($eventos, 'veces', 'evento');
        $paginas = [];
        foreach (array_slice($porPagina, 0, 15, true) as $pagina => $n) {
            $paginas[] = ['pagina' => $pagina, 'total' => $n, 'por_tipo' => $porPaginaTipo[$pagina]];
        }

        return [
            'tipos' => array_map(static fn ($k, $v) => ['tipo' => $k, 'nombre' => self::CONTACTOS[$k][0], 'total' => $v], array_keys($porTipo), $porTipo),
            'total' => array_sum($porTipo),
            'paginas' => $paginas,
            'por_pagina' => $porPagina,
            'canales' => array_map(static fn ($k, $v) => ['canal' => $k, 'total' => $v], array_keys($porCanal), $porCanal),
            'formularios' => ['iniciados' => (int) ($veces['form_start'] ?? 0), 'enviados' => (int) ($veces['form_submit'] ?? 0)],
            'sin_medir' => array_values(array_map(static fn ($k) => self::CONTACTOS[$k][0], array_keys(array_filter($porTipo, static fn ($v) => $v === 0)))),
            'eventos' => array_slice($eventos, 0, 40),
        ];
    }

    /**
     * Enlaces que no son de contacto con muy pocos clics (solo los medidos por
     * el evento automático "click", es decir enlaces a otros sitios).
     *
     * @param list<array<string, string>> $clics
     * @return list<array{enlace: string, clics: int}>
     */
    private function enlacesPocosClics(array $clics): array
    {
        $porEnlace = [];
        foreach ($clics as $c) {
            if ($c['linkUrl'] !== '' && self::tipoContacto($c['linkUrl']) === null) {
                $porEnlace[$c['linkUrl']] = ($porEnlace[$c['linkUrl']] ?? 0) + (int) $c['eventCount'];
            }
        }
        asort($porEnlace);

        return array_map(static fn ($e, $n) => ['enlace' => $e, 'clics' => $n], array_keys(array_slice($porEnlace, 0, 10, true)), array_slice($porEnlace, 0, 10, true));
    }

    /**
     * Navegadores/dispositivos con interacción muy por debajo del promedio:
     * indicio de que el sitio se ve o funciona mal ahí.
     *
     * @param list<array<string, mixed>> $navegadores
     * @return list<array<string, mixed>>
     */
    private static function navegadoresConProblemas(array $navegadores, float $tasaGeneral): array
    {
        return array_map(static fn ($n) => $n + [
            'alerta' => $n['sessions'] >= 30 && $tasaGeneral > 0 && $n['engagementRate'] < $tasaGeneral * 0.7,
        ], $navegadores);
    }

    /**
     * Páginas de error (404) que vieron los usuarios, con la página desde la
     * que más llegaron (un enlace roto del propio sitio o de otro).
     *
     * @param list<array<string, string>> $filas
     * @param list<string> $hosts
     * @return list<array{pagina:string, titulo:string, vistas:int, desde:string}>
     */
    private static function paginasDeError(array $filas, array $hosts): array
    {
        $paginas = [];
        $desde = [];
        foreach ($filas as $f) {
            $p = $f['pagePath'];
            $paginas[$p] ??= ['pagina' => $p, 'titulo' => $f['pageTitle'], 'vistas' => 0, 'desde' => ''];
            $paginas[$p]['vistas'] += (int) $f['screenPageViews'];
            $ref = trim($f['pageReferrer']);
            if ($ref !== '' && $ref !== '(not set)') {
                $host = (string) parse_url($ref, PHP_URL_HOST);
                $ref = in_array($host, $hosts, true) ? ((string) parse_url($ref, PHP_URL_PATH) ?: '/') : $ref;
                $desde[$p][$ref] = ($desde[$p][$ref] ?? 0) + (int) $f['screenPageViews'];
            }
        }
        foreach ($paginas as $p => $x) {
            if (!empty($desde[$p])) {
                arsort($desde[$p]);
                $paginas[$p]['desde'] = (string) array_key_first($desde[$p]);
            }
        }

        return array_slice(self::ordenar(array_values($paginas), 'vistas'), 0, 20);
    }

    public static function tipoContacto(string $texto): ?string
    {
        foreach (self::CONTACTOS as $tipo => [, $patron]) {
            if (preg_match($patron, $texto)) {
                return $tipo;
            }
        }

        return null;
    }

    // --- Search Console --------------------------------------------------------

    /**
     * @param array<string, mixed> $sitio
     * @return array<string, mixed>
     */
    private function analizarSearchConsole(array $sitio, string $desde, string $hasta, string $desdeAnt, string $hastaAnt, int $ttl, int $clienteId): array
    {
        $url = (string) $sitio['site_url'];
        $sc = function (array $body) use ($sitio, $url, $ttl): array {
            return $this->cache->recordar('sc:' . (int) $sitio['id'], $body, $ttl, function () use ($sitio, $url, $body): array {
                $this->clienteSc ??= $this->tokens->clienteDeConexion(
                    $sitio['conexion_id'] !== null ? (int) $sitio['conexion_id'] : null,
                    'El sitio de Search Console ' . $sitio['site_url']
                );

                return $this->clienteSc->scConsulta($url, $body);
            });
        };
        $base = ['startDate' => $desde, 'endDate' => $hasta];
        $total = static fn (array $filas): array => [
            'clics' => (int) ($filas[0]['clicks'] ?? 0), 'impresiones' => (int) ($filas[0]['impressions'] ?? 0),
            'ctr' => isset($filas[0]['ctr']) ? (float) $filas[0]['ctr'] * 100 : null, 'posicion' => isset($filas[0]['position']) ? (float) $filas[0]['position'] : null,
        ];
        $fila = static fn (array $r, string $clave): array => [
            $clave => (string) ($r['keys'][0] ?? ''), 'clics' => (int) $r['clicks'], 'impresiones' => (int) $r['impressions'],
            'ctr' => (float) $r['ctr'] * 100, 'posicion' => (float) $r['position'],
        ];

        $consultas = array_map(static fn ($r) => $fila($r, 'consulta'), $sc($base + ['dimensions' => ['query'], 'rowLimit' => 1000]));
        $paginas = array_map(static fn ($r) => $fila($r, 'pagina'), $sc($base + ['dimensions' => ['page'], 'rowLimit' => 100]));

        $terminos = $this->terminosMarca($sitio);
        $grupos = ['marca' => ['clics' => 0, 'impresiones' => 0, 'consultas' => 0], 'generica' => ['clics' => 0, 'impresiones' => 0, 'consultas' => 0]];
        foreach ($consultas as $i => $c) {
            $grupo = self::esMarca($c['consulta'], $terminos) ? 'marca' : 'generica';
            $consultas[$i]['marca'] = $grupo === 'marca';
            $grupos[$grupo]['clics'] += $c['clics'];
            $grupos[$grupo]['impresiones'] += $c['impresiones'];
            $grupos[$grupo]['consultas']++;
        }
        $minImpresiones = max(50, (int) round(array_sum(array_column($consultas, 'impresiones')) * 0.002));

        return [
            'sitio' => $url,
            'totales' => ['actual' => $total($sc($base)), 'anterior' => $total($sc(['startDate' => $desdeAnt, 'endDate' => $hastaAnt]))],
            'consultas' => array_slice($consultas, 0, 30),
            'paginas' => array_slice($paginas, 0, 20),
            'marca' => $grupos + ['terminos' => $terminos],
            'pocos_clics' => array_slice(self::ordenar(array_values(array_filter($consultas, static fn ($c) => $c['impresiones'] >= $minImpresiones && $c['ctr'] < 2.0)), 'impresiones'), 0, 15),
            'bajo_posicionamiento' => array_slice(self::ordenar(array_values(array_filter($consultas,
                static fn ($c) => !$c['marca'] && $c['posicion'] > 8 && $c['posicion'] <= 30 && $c['impresiones'] >= $minImpresiones)), 'impresiones'), 0, 15),
        ];
    }

    /**
     * Términos de marca del sitio (configurables en Admin → Google); si no hay,
     * se usan el nombre del dominio y del cliente.
     *
     * @param array<string, mixed> $sitio
     * @return list<string>
     */
    private function terminosMarca(array $sitio): array
    {
        $configurados = trim((string) ($sitio['terminos_marca'] ?? ''));
        if ($configurados !== '') {
            return array_values(array_filter(array_map(static fn ($t) => self::normalizar(trim($t)), explode(',', $configurados))));
        }
        $host = (string) (parse_url(str_replace('sc-domain:', 'https://', (string) $sitio['site_url']), PHP_URL_HOST) ?? '');
        $nombre = explode('.', preg_replace('/^www\./', '', $host))[0] ?? '';

        return array_values(array_filter([self::normalizar($nombre)], static fn ($t) => mb_strlen($t) >= 3));
    }

    /** @param list<string> $terminos */
    private static function esMarca(string $consulta, array $terminos): bool
    {
        $consulta = self::normalizar($consulta);
        foreach ($terminos as $t) {
            if ($t !== '' && str_contains($consulta, $t)) {
                return true;
            }
        }

        return false;
    }

    // --- Utilidades ------------------------------------------------------------

    private static function normalizar(string $texto): string
    {
        $texto = mb_strtolower($texto);

        return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    /**
     * @param array<string, string> $fila
     * @param list<string> $metricas
     * @return array<string, float|int>
     */
    private static function numeros(array $fila, array $metricas): array
    {
        $r = [];
        foreach ($metricas as $m) {
            $v = (string) ($fila[$m] ?? '0');
            $r[$m] = str_contains($v, '.') || str_contains($m, 'Rate') || str_contains($m, 'Duration') ? (float) $v : (int) $v;
        }

        return $r;
    }

    /**
     * @param list<array<string, mixed>> $filas
     * @return list<array<string, mixed>>
     */
    private static function ordenar(array $filas, string $campo, bool $desc = true): array
    {
        usort($filas, static fn ($a, $b) => $desc ? $b[$campo] <=> $a[$campo] : $a[$campo] <=> $b[$campo]);

        return $filas;
    }

    /**
     * @param list<array<string, mixed>> $lista
     * @return array<string, mixed>|null
     */
    private static function elegir(array $lista, ?int $id): ?array
    {
        foreach ($lista as $x) {
            if ($id !== null && (int) $x['id'] === $id) {
                return $x;
            }
        }

        return $lista[0] ?? null;
    }

    /**
     * Sitio de Search Console que corresponde a la propiedad (por el nombre del
     * dominio), o el primero.
     *
     * @param list<array<string, mixed>> $sitios
     * @return array<string, mixed>|null
     */
    private static function sitioParecido(array $sitios, string $nombrePropiedad): ?array
    {
        $nombre = self::normalizar($nombrePropiedad);
        foreach ($sitios as $s) {
            $host = (string) (parse_url(str_replace('sc-domain:', 'https://', (string) $s['site_url']), PHP_URL_HOST) ?? '');
            $base = explode('.', preg_replace('/^www\./', '', $host))[0] ?? '';
            if ($base !== '' && str_contains($nombre, self::normalizar($base))) {
                return $s;
            }
        }

        return $sitios[0] ?? null;
    }

    private function mensaje(GoogleApiException $e): string
    {
        return $e->esTokenInvalido()
            ? 'El acceso a la cuenta de Google se revocó o venció: hay que reconectarla en Admin → Google.'
            : $e->getMessage();
    }
}
