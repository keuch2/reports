<?php

declare(strict_types=1);

namespace MisterCo\Reports\Controllers;

use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Core\View;
use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Domain\Usuario;
use MisterCo\Reports\Repositories\ClienteRepository;
use MisterCo\Reports\Repositories\PlantillaPdfRepository;
use MisterCo\Reports\Repositories\ReporteCombinadoRepository;
use MisterCo\Reports\Services\AuditService;
use MisterCo\Reports\Services\ReporteCombinadoService;
use MisterCo\Reports\Services\ReportePdfService;

/**
 * "Armar reporte": el cliente elige campañas de Meta, Google Ads y TikTok,
 * propiedades de Analytics y páginas/cuentas de Facebook e Instagram, un
 * rango y una plantilla; ve el reporte combinado (como un dashboard, con
 * grupos de anuncios y anuncios) y lo exporta en PDF. Sirve al cliente
 * (/cliente/armar-reporte) y a la vista previa del admin
 * (/admin/clientes/{id}/armar-reporte), como ReporteFuenteController.
 *
 * La plantilla (Plantillas PDF) define las secciones, en pantalla y en el PDF.
 * Cada reporte armado queda en el historial del cliente (ReporteCombinadoRepository).
 * La selección viaja en la URL (`meta=1,2&tiktok=5&desde=…&hasta=…&plantilla=3`).
 */
final class ReporteCombinadoController
{
    /** Valor del selector de plantilla para "todas las secciones". */
    private const COMPLETO = 'completo';

    public function __construct(private readonly Container $container)
    {
    }

    public function mostrar(Request $request): Response
    {
        $ctx = $this->contexto($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $service = $this->container->get(ReporteCombinadoService::class);
        $clienteId = $ctx['cliente_id'];
        $opciones = $service->opciones($clienteId);
        $meses = $service->meses($clienteId);
        $periodo = PeriodoReporte::desdeRequest($request, $meses);
        $seleccion = ReporteCombinadoService::seleccion($request, $opciones);
        $pedido = (string) $request->input('ver', '') !== '';
        [$plantilla, $secciones, $plantillas] = $this->plantilla($request, $clienteId);

        $reporte = null;
        $reporteId = null;
        if ($seleccion !== []) {
            $reporte = $service->datos($clienteId, $periodo, $seleccion, in_array('grupos_y_anuncios', $secciones, true));
            // Cada reporte que se arma queda en el historial (volver a armarlo lo actualiza).
            if ($pedido) {
                $reporteId = $this->guardarEnHistorial($request, $clienteId, $periodo, $seleccion, $plantilla, $reporte, $opciones);
            }
        }

        return Response::html($this->container->get(View::class)->render('reportes/armar', $ctx['vista'] + [
            'titulo' => 'Armar reporte',
            'opciones' => $opciones,
            'seleccion' => $seleccion,
            'periodo' => $periodo,
            'meses_disponibles' => $meses,
            'plantillas' => $plantillas,
            'plantilla' => $plantilla,
            'secciones_plantilla' => $secciones,
            'nombre' => trim((string) $request->input('nombre', '')),
            'reporte' => $reporte,
            'reporte_id' => $reporteId,
            'historial' => $this->container->get(ReporteCombinadoRepository::class)->recientes($clienteId),
            'error' => $pedido && $seleccion === [] ? 'Elegí al menos una campaña, una propiedad de Analytics o una página o cuenta de redes.' : null,
        ]));
    }

    public function pdf(Request $request): Response
    {
        $ctx = $this->contexto($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $service = $this->container->get(ReporteCombinadoService::class);
        $clienteId = $ctx['cliente_id'];
        $opciones = $service->opciones($clienteId);
        $seleccion = ReporteCombinadoService::seleccion($request, $opciones);
        if ($seleccion === []) {
            return Response::redirect($ctx['vista']['base']);
        }
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];
        $periodo = PeriodoReporte::desdeRequest($request, $service->meses($clienteId));
        [$plantilla, $secciones] = $this->plantilla($request, $clienteId);
        $comentarios = trim((string) $request->input('comentarios', ''));
        $marcaDeAgua = filter_var($request->input('marca_de_agua', false), FILTER_VALIDATE_BOOLEAN);

        $datos = $service->datos($clienteId, $periodo, $seleccion, in_array('grupos_y_anuncios', $secciones, true));
        $reporteId = $this->guardarEnHistorial($request, $clienteId, $periodo, $seleccion, $plantilla, $datos, $opciones);

        $pdf = $this->container->get(ReportePdfService::class)->generarCombinado(
            $clienteId,
            $datos + ['periodo' => $periodo, 'secciones_reporte' => $secciones, 'nombre_reporte' => $this->nombre($request, $periodo, $seleccion, $opciones)],
            $periodo->desde,
            $periodo->hasta,
            $usuario->id,
            $comentarios !== '' ? $comentarios : null,
            $marcaDeAgua,
            'combinado_' . $reporteId,
        );
        $this->container->get(ReporteCombinadoRepository::class)->registrarPdf($reporteId, $pdf['ruta'], $pdf['tamanio']);

        $this->container->get(AuditService::class)->registrar(
            'pdf.generado', $usuario, $request->ip, $request->userAgent, 'reporte_pdf_combinado', $pdf['nombre'],
            ['cliente_id' => $clienteId, 'reporte_id' => $reporteId, 'rango' => "{$periodo->desde} a {$periodo->hasta}",
                'seleccion' => $seleccion, 'plantilla_id' => $plantilla['id'] ?? null, 'tamanio' => $pdf['tamanio']]
        );

        return Response::pdf($pdf);
    }

    /** Descarga el último PDF exportado de un reporte del historial. */
    public function historialPdf(Request $request): Response
    {
        $ctx = $this->contexto($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $reporte = $this->container->get(ReporteCombinadoRepository::class)
            ->buscar($ctx['cliente_id'], (int) ($request->attributes['rid'] ?? 0));
        $ruta = (string) ($reporte['pdf_ruta'] ?? '');
        if ($reporte === null || $ruta === '' || !is_file($ruta)) {
            return Response::redirect($ctx['vista']['base']);
        }

        return Response::pdf(['ruta' => $ruta, 'nombre' => basename($ruta), 'tamanio' => (int) filesize($ruta)]);
    }

    /**
     * Plantilla elegida (o la del cliente por defecto) y sus secciones.
     * Sin plantilla, o con "Completo", van todas las secciones.
     *
     * @return array{0: ?array<string,mixed>, 1: list<string>, 2: list<array<string,mixed>>}
     */
    private function plantilla(Request $request, int $clienteId): array
    {
        $repo = $this->container->get(PlantillaPdfRepository::class);
        $plantillas = $repo->disponiblesParaCliente($clienteId);
        $pedida = (string) $request->input('plantilla', '');

        $plantilla = match (true) {
            $pedida === self::COMPLETO => null,
            $pedida !== '' => current(array_filter($plantillas, static fn ($p) => (string) $p['id'] === $pedida)) ?: null,
            default => $plantillas[0] ?? null,
        };
        $secciones = $plantilla !== null ? PlantillaPdfRepository::seccionesDe($plantilla) : array_keys(PlantillaPdfRepository::SECCIONES_DISPONIBLES);

        return [$plantilla, $secciones, $plantillas];
    }

    /**
     * @param array<string, list<int>> $seleccion
     * @param array<string,mixed>|null $plantilla
     * @param array<string,mixed> $datos
     * @param array<string, list<array<string,mixed>>> $opciones
     */
    private function guardarEnHistorial(Request $request, int $clienteId, PeriodoReporte $periodo, array $seleccion, ?array $plantilla, array $datos, array $opciones): int
    {
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];

        return $this->container->get(ReporteCombinadoRepository::class)->guardar(
            $clienteId,
            $usuario->id,
            $this->nombre($request, $periodo, $seleccion, $opciones),
            $periodo->desde,
            $periodo->hasta,
            $seleccion,
            $plantilla !== null ? (int) $plantilla['id'] : null,
            ReporteCombinadoService::resumenParaHistorial($datos['resumen']),
        );
    }

    /**
     * Nombre del reporte: el que se escribió o uno automático con las fuentes
     * y el período ("Meta Ads + TikTok Ads · Noviembre 2026").
     *
     * @param array<string, list<int>> $seleccion
     * @param array<string, list<array<string,mixed>>> $opciones
     */
    private function nombre(Request $request, PeriodoReporte $periodo, array $seleccion, array $opciones): string
    {
        $nombre = trim((string) $request->input('nombre', ''));
        if ($nombre !== '') {
            return $nombre;
        }
        // Una sola campaña: su nombre dice más que el de la fuente.
        if (array_sum(array_map('count', $seleccion)) === 1) {
            $fuente = (string) array_key_first($seleccion);
            $elegida = current(array_filter($opciones[$fuente], static fn ($o) => $o['id'] === $seleccion[$fuente][0]));
            $nombre = $elegida !== false ? (string) $elegida['nombre'] : ReporteCombinadoService::FUENTES[$fuente];
        } else {
            $nombre = implode(' + ', array_map(static fn ($f) => ReporteCombinadoService::FUENTES[$f], array_keys($seleccion)));
        }

        return $nombre . ' · ' . $periodo->etiqueta();
    }

    /**
     * Cliente del request (el propio si es cliente, el de la ruta si es admin)
     * con los datos comunes de la vista.
     *
     * @return array{cliente_id:int, vista:array<string,mixed>}|Response
     */
    private function contexto(Request $request): array|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];
        $esAdmin = $usuario->esAdmin();
        $clienteId = $esAdmin ? (int) ($request->attributes['id'] ?? 0) : (int) $usuario->clienteId;

        $repo = $this->container->get(ClienteRepository::class);
        $cliente = $repo->buscarPorId($clienteId);
        if ($cliente === null) {
            return Response::html('<h1>404 — Cliente no encontrado.</h1>', 404);
        }

        return [
            'cliente_id' => $clienteId,
            'vista' => [
                'usuario' => $usuario,
                'cliente' => $cliente,
                'es_admin' => $esAdmin,
                'base' => ($esAdmin ? '/admin/clientes/' . $clienteId : '/cliente') . '/armar-reporte',
                'fuentes' => $repo->fuentesAsignadas($clienteId),
            ],
        ];
    }
}
