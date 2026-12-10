<?php

declare(strict_types=1);

namespace MisterCo\Reports\Controllers;

use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Core\View;
use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Domain\SeleccionCampanias;
use MisterCo\Reports\Domain\Usuario;
use MisterCo\Reports\Repositories\ClienteRepository;
use MisterCo\Reports\Services\AnaliticaWebService;
use MisterCo\Reports\Services\AuditService;
use MisterCo\Reports\Services\GoogleReporteService;
use MisterCo\Reports\Services\RedesReporteService;
use MisterCo\Reports\Repositories\RevisionTecnicaRepository;
use MisterCo\Reports\Services\ReportePdfService;
use MisterCo\Reports\Services\RevisionTecnicaException;
use MisterCo\Reports\Services\RevisionTecnicaService;
use MisterCo\Reports\Services\TiktokReporteService;

/**
 * Dashboards y PDF por fuente de un cliente: Google Ads, Google Analytics,
 * Facebook/Instagram (analíticas orgánicas de Meta) y TikTok Ads.
 *
 * Las mismas acciones sirven al cliente (/cliente/...) y a la vista previa del
 * admin (/admin/clientes/{id}/...): el admin ve exactamente lo mismo que el
 * cliente, con su header y un banner, y los PDF quedan a su nombre.
 */
final class ReporteFuenteController
{
    private const FUENTES = [
        'ads' => ['ruta' => 'google-ads', 'nombre' => 'Google Ads', 'template' => 'google/ads_dashboard'],
        'analytics' => ['ruta' => 'analytics', 'nombre' => 'Google Analytics', 'template' => 'google/analytics_dashboard'],
        'redes' => ['ruta' => 'redes', 'nombre' => 'Facebook e Instagram', 'template' => 'redes/dashboard'],
        'tiktok' => ['ruta' => 'tiktok-ads', 'nombre' => 'TikTok Ads', 'template' => 'tiktok/ads_dashboard'],
    ];

    public function __construct(private readonly Container $container)
    {
    }

    public function adsDashboard(Request $request): Response
    {
        return $this->dashboard($request, 'ads');
    }

    public function adsPrevia(Request $request): Response
    {
        return $this->previa($request, 'ads');
    }

    public function adsPdf(Request $request): Response
    {
        return $this->pdf($request, 'ads');
    }

    /** Detalle de una campaña de Google Ads asignada: grupos de anuncios y anuncios. */
    public function adsCampania(Request $request): Response
    {
        $ctx = $this->contexto($request, 'ads');
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $meses = $this->meses('ads', $ctx['cliente_id']);
        $periodo = PeriodoReporte::desdeRequest($request, $meses);
        $datos = $this->container->get(GoogleReporteService::class)
            ->datosCampaniaAds($ctx['cliente_id'], (int) ($request->attributes['cid'] ?? 0), $periodo->desde, $periodo->hasta);
        if ($datos === null) {
            return Response::redirect($ctx['vista']['base']);
        }

        return Response::html($this->container->get(View::class)->render('google/ads_campania', $ctx['vista'] + $datos + [
            'titulo' => (string) $datos['campania']['campania'] . ' · Google Ads',
            'periodo' => $periodo,
            'meses_disponibles' => $meses,
        ]));
    }

    public function analyticsDashboard(Request $request): Response
    {
        return $this->dashboard($request, 'analytics');
    }

    public function analyticsPrevia(Request $request): Response
    {
        return $this->previa($request, 'analytics');
    }

    public function analyticsPdf(Request $request): Response
    {
        return $this->pdf($request, 'analytics');
    }

    public function redesDashboard(Request $request): Response
    {
        return $this->dashboard($request, 'redes');
    }

    public function redesPrevia(Request $request): Response
    {
        return $this->previa($request, 'redes');
    }

    public function redesPdf(Request $request): Response
    {
        return $this->pdf($request, 'redes');
    }

    public function tiktokDashboard(Request $request): Response
    {
        return $this->dashboard($request, 'tiktok');
    }

    public function tiktokPrevia(Request $request): Response
    {
        return $this->previa($request, 'tiktok');
    }

    public function tiktokPdf(Request $request): Response
    {
        return $this->pdf($request, 'tiktok');
    }

    /** Detalle de una campaña de TikTok Ads asignada: grupos de anuncios y anuncios. */
    public function tiktokCampania(Request $request): Response
    {
        $ctx = $this->contexto($request, 'tiktok');
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $service = $this->container->get(TiktokReporteService::class);
        $meses = $service->meses($ctx['cliente_id']);
        $periodo = PeriodoReporte::desdeRequest($request, $meses);
        $datos = $service->datosCampania($ctx['cliente_id'], (int) ($request->attributes['cid'] ?? 0), $periodo);
        if ($datos === null) {
            return Response::redirect($ctx['vista']['base']);
        }

        return Response::html($this->container->get(View::class)->render('tiktok/campania_detalle', $ctx['vista'] + $datos + [
            'titulo' => (string) $datos['campania']['campania'] . ' · TikTok Ads',
            'periodo' => $periodo,
            'meses_disponibles' => $meses,
        ]));
    }

    private function dashboard(Request $request, string $fuente): Response
    {
        $ctx = $this->contexto($request, $fuente);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $meses = $this->meses($fuente, $ctx['cliente_id']);
        $periodo = PeriodoReporte::desdeRequest($request, $meses);
        [$seleccion, $opciones] = $this->seleccion($request, $fuente, $ctx['cliente_id']);
        $google = $this->container->get(GoogleReporteService::class);
        $datos = match ($fuente) {
            'ads' => $google->datosAds($ctx['cliente_id'], $periodo->desde, $periodo->hasta, $seleccion->filtro()),
            'analytics' => $this->datosAnaliticaWeb($request, $ctx['cliente_id'], $periodo),
            'redes' => $this->container->get(RedesReporteService::class)->datos($ctx['cliente_id'], $periodo->desde, $periodo->hasta),
            'tiktok' => $this->container->get(TiktokReporteService::class)->datos($ctx['cliente_id'], $periodo, $seleccion->filtro()),
        };

        return Response::html($this->container->get(View::class)->render(self::FUENTES[$fuente]['template'], $ctx['vista'] + $datos + [
            'titulo' => self::FUENTES[$fuente]['nombre'],
            'periodo' => $periodo,
            'meses_disponibles' => $meses,
            'seleccion' => $seleccion,
            'campanias_opciones' => $opciones,
        ]));
    }

    private function previa(Request $request, string $fuente): Response
    {
        $ctx = $this->contexto($request, $fuente);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $meses = $this->meses($fuente, $ctx['cliente_id']);
        [$seleccion, $opciones] = $this->seleccion($request, $fuente, $ctx['cliente_id']);

        return Response::html($this->container->get(View::class)->render('google/reporte_previa', $ctx['vista'] + [
            // Analytics: la propiedad y el sitio elegidos en el informe van al PDF.
            'parametros_extra' => $fuente === 'analytics'
                ? array_filter(['propiedad' => (int) $request->input('propiedad', 0), 'sitio' => (int) $request->input('sitio', 0)])
                : [],
            'seleccion' => $seleccion,
            'campanias_opciones' => $opciones,
            'titulo' => 'Generar reporte · ' . self::FUENTES[$fuente]['nombre'],
            'nombre_fuente' => self::FUENTES[$fuente]['nombre'],
            'seccion' => self::seccion($fuente),
            'periodo' => PeriodoReporte::desdeRequest($request, $meses),
            'meses_disponibles' => $meses,
        ]));
    }

    private function pdf(Request $request, string $fuente): Response
    {
        $ctx = $this->contexto($request, $fuente);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $clienteId = $ctx['cliente_id'];
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];

        $periodo = PeriodoReporte::desdeRequest($request, $this->meses($fuente, $clienteId));
        $comentarios = trim((string) $request->input('comentarios', ''));
        $comentarios = $comentarios !== '' ? $comentarios : null;
        $marcaDeAgua = filter_var($request->input('marca_de_agua', false), FILTER_VALIDATE_BOOLEAN);
        [$seleccion] = $this->seleccion($request, $fuente, $clienteId);

        $pdfService = $this->container->get(ReportePdfService::class);
        $pdf = match ($fuente) {
            'ads' => $pdfService->generarGoogleAds($clienteId, $periodo->desde, $periodo->hasta, $usuario->id, $comentarios, $marcaDeAgua, $seleccion->filtro()),
            'analytics' => $pdfService->generarAnalytics($clienteId, $this->datosAnaliticaWeb($request, $clienteId, $periodo) + ['periodo' => $periodo],
                $periodo->desde, $periodo->hasta, $usuario->id, $comentarios, $marcaDeAgua),
            'redes' => $pdfService->generarRedes($clienteId, $periodo->desde, $periodo->hasta, $usuario->id, $comentarios, $marcaDeAgua),
            'tiktok' => $pdfService->generarTiktok($clienteId, $periodo, $usuario->id, $comentarios, $marcaDeAgua, $seleccion->filtro()),
        };

        $this->container->get(AuditService::class)->registrar(
            'pdf.generado', $usuario, $request->ip, $request->userAgent,
            [
                'ads' => 'reporte_pdf_google_ads', 'analytics' => 'reporte_pdf_google_analytics',
                'redes' => 'reporte_pdf_redes', 'tiktok' => 'reporte_pdf_tiktok_ads',
            ][$fuente], $pdf['nombre'],
            ['cliente_id' => $clienteId, 'rango' => "{$periodo->desde} a {$periodo->hasta}", 'tamanio' => $pdf['tamanio'], 'campanias' => $seleccion->filtro()]
        );

        return Response::pdf($pdf);
    }

    /**
     * Cliente del request (el propio si es cliente, el de la ruta si es admin)
     * con los datos comunes de la vista. El cliente sin asignaciones de esta
     * fuente (cliente o admin) vuelve al inicio del dashboard.
     *
     * @return array{cliente_id:int, vista:array<string,mixed>}|Response
     */
    private function contexto(Request $request, string $fuente): array|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];
        $esAdmin = $usuario->esAdmin();
        $clienteId = $esAdmin ? (int) ($request->attributes['id'] ?? 0) : (int) $usuario->clienteId;

        $cliente = $this->container->get(ClienteRepository::class)->buscarPorId($clienteId);
        if ($cliente === null) {
            return Response::html('<h1>404 — Cliente no encontrado.</h1>', 404);
        }

        $google = $this->container->get(GoogleReporteService::class);
        $asignado = match ($fuente) {
            'ads' => $google->tieneGoogleAds($clienteId),
            'analytics' => $this->container->get(AnaliticaWebService::class)->tieneDatos($clienteId),
            'redes' => $this->container->get(RedesReporteService::class)->tieneRedes($clienteId),
            'tiktok' => $this->container->get(TiktokReporteService::class)->tieneTiktok($clienteId),
        };
        if (!$asignado) {
            // Sin datos de esta fuente no hay sección: al inicio del dashboard, que lleva a la primera con datos.
            return Response::redirect($esAdmin ? '/admin/clientes/' . $clienteId . '/dashboard' : '/cliente');
        }

        return [
            'cliente_id' => $clienteId,
            'vista' => [
                'usuario' => $usuario,
                'cliente' => $cliente,
                'es_admin' => $esAdmin,
                'base' => ($esAdmin ? '/admin/clientes/' . $clienteId : '/cliente') . '/' . self::FUENTES[$fuente]['ruta'],
                'fuentes' => $this->container->get(ClienteRepository::class)->fuentesAsignadas($clienteId),
            ],
        ];
    }

    /** @return list<string> */
    private function meses(string $fuente, int $clienteId): array
    {
        $google = $this->container->get(GoogleReporteService::class);

        return match ($fuente) {
            'ads' => $google->mesesAds($clienteId),
            'analytics' => AnaliticaWebService::meses(),
            'redes' => $this->container->get(RedesReporteService::class)->meses($clienteId),
            'tiktok' => $this->container->get(TiktokReporteService::class)->meses($clienteId),
        };
    }

    /**
     * Campañas elegidas en el dashboard (solo fuentes con campañas: Google Ads y
     * TikTok Ads) y las opciones del selector. Analytics y redes no filtran.
     *
     * @return array{0: SeleccionCampanias, 1: list<array{id:int, nombre:string, detalle:string}>}
     */
    private function seleccion(Request $request, string $fuente, int $clienteId): array
    {
        $campanias = match ($fuente) {
            'ads' => $this->container->get(GoogleReporteService::class)->campaniasAds($clienteId),
            'tiktok' => $this->container->get(TiktokReporteService::class)->campanias($clienteId),
            default => null,
        };
        if ($campanias === null) {
            return [SeleccionCampanias::todas(), []];
        }

        return [
            SeleccionCampanias::desdeRequest($request, array_map('intval', array_column($campanias, 'id'))),
            SeleccionCampanias::opciones($campanias),
        ];
    }

    /**
     * "Actualizar datos" del informe web: vacía el caché de la propiedad y el
     * sitio elegidos para que se vuelvan a consultar a Google.
     */
    public function analyticsActualizar(Request $request): Response
    {
        $ctx = $this->contexto($request, 'analytics');
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $propiedad = (int) $request->input('propiedad', 0);
        $sitio = (int) $request->input('sitio', 0);
        $ga = $this->container->get(\MisterCo\Reports\Repositories\GoogleAnalyticsRepository::class)->idsAsignadas($ctx['cliente_id']);
        $sc = $this->container->get(\MisterCo\Reports\Repositories\SearchConsoleRepository::class)->idsAsignados($ctx['cliente_id']);
        $this->container->get(AnaliticaWebService::class)->olvidar(
            in_array($propiedad, $ga, true) ? $propiedad : null,
            in_array($sitio, $sc, true) ? $sitio : null,
        );
        $query = http_build_query(array_filter([
            'propiedad' => $propiedad ?: null, 'sitio' => $sitio ?: null,
            'mes' => $request->input('mes'), 'desde' => $request->input('desde'), 'hasta' => $request->input('hasta'),
        ]));

        return Response::redirect($ctx['vista']['base'] . ($query !== '' ? '?' . $query : ''));
    }

    // --- Funcionamiento técnico: revisión del sitio por tramos (JSON) ---------

    /** Crea la revisión del sitio elegido; el navegador después pide cada tramo. */
    public function revisionIniciar(Request $request): Response
    {
        $ctx = $this->contexto($request, 'analytics');
        if ($ctx instanceof Response) {
            return Response::json(['error' => 'Sin acceso al informe web de este cliente.'], 403);
        }
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];
        $propiedad = (int) $request->input('propiedad', 0);
        $sitio = (int) $request->input('sitio', 0);
        try {
            $r = $this->container->get(RevisionTecnicaService::class)->iniciar(
                $ctx['cliente_id'], $usuario->id, $usuario->esAdmin(), $propiedad > 0 ? $propiedad : null, $sitio > 0 ? $sitio : null
            );
        } catch (RevisionTecnicaException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        $this->container->get(AuditService::class)->registrar('revision_tecnica.iniciada', $usuario, $request->ip, $request->userAgent,
            'revision_tecnica', (string) $r['revision_id'], ['cliente_id' => $ctx['cliente_id'], 'sitio' => $r['sitio']]);

        return Response::json($r);
    }

    /** Mide la velocidad (PageSpeed, celular) de una de las páginas clave. */
    public function revisionVelocidad(Request $request): Response
    {
        return $this->tramoRevision($request, fn (RevisionTecnicaService $s, array $rev) => $s->medirVelocidad($rev, (int) $request->input('indice', 0)));
    }

    /** Comprueba un lote de páginas y enlaces del sitio. */
    public function revisionEnlaces(Request $request): Response
    {
        return $this->tramoRevision($request, fn (RevisionTecnicaService $s, array $rev) => $s->revisarLote($rev));
    }

    public function revisionFinalizar(Request $request): Response
    {
        return $this->tramoRevision($request, function (RevisionTecnicaService $s, array $rev): array {
            $s->finalizar($rev);

            return ['ok' => true];
        });
    }

    /**
     * Un tramo de una revisión en curso del propio cliente.
     *
     * @param callable(RevisionTecnicaService, array<string, mixed>): array<string, mixed> $tramo
     */
    private function tramoRevision(Request $request, callable $tramo): Response
    {
        $ctx = $this->contexto($request, 'analytics');
        if ($ctx instanceof Response) {
            return Response::json(['error' => 'Sin acceso al informe web de este cliente.'], 403);
        }
        $revision = $this->container->get(RevisionTecnicaRepository::class)->buscar((int) ($request->attributes['rid'] ?? 0));
        if ($revision === null || (int) $revision['cliente_id'] !== $ctx['cliente_id']) {
            return Response::json(['error' => 'Revisión no encontrada.'], 404);
        }
        if ($revision['estado'] !== 'en_curso') {
            return Response::json(['error' => 'La revisión ya terminó.'], 409);
        }
        try {
            return Response::json($tramo($this->container->get(RevisionTecnicaService::class), $revision));
        } catch (RevisionTecnicaException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    /**
     * Informe web (GA4 + Search Console) con la propiedad y el sitio elegidos.
     *
     * @return array<string, mixed>
     */
    private function datosAnaliticaWeb(Request $request, int $clienteId, PeriodoReporte $periodo): array
    {
        $propiedad = (int) $request->input('propiedad', 0);
        $sitio = (int) $request->input('sitio', 0);

        return $this->container->get(AnaliticaWebService::class)
            ->datos($clienteId, $periodo, $propiedad > 0 ? $propiedad : null, $sitio > 0 ? $sitio : null);
    }

    /** Clave de la fuente en el riel del cliente y en las pestañas del admin. */
    private static function seccion(string $fuente): string
    {
        return $fuente === 'ads' ? 'google_ads' : $fuente;
    }
}
