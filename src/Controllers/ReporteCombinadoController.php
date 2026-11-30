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
use MisterCo\Reports\Services\AuditService;
use MisterCo\Reports\Services\ReporteCombinadoService;
use MisterCo\Reports\Services\ReportePdfService;

/**
 * "Armar reporte": el cliente elige campañas de Meta, Google Ads y TikTok,
 * propiedades de Analytics y páginas/cuentas de Facebook e Instagram, y un rango; ve el reporte combinado y lo exporta
 * en PDF. Sirve al cliente (/cliente/armar-reporte) y a la vista previa del
 * admin (/admin/clientes/{id}/armar-reporte), como ReporteFuenteController.
 *
 * La selección viaja en la URL (`meta=1,2&tiktok=5&desde=…&hasta=…`), así un
 * reporte armado se puede volver a abrir o compartir con el mismo resultado.
 */
final class ReporteCombinadoController
{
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

        return Response::html($this->container->get(View::class)->render('reportes/armar', $ctx['vista'] + [
            'titulo' => 'Armar reporte',
            'opciones' => $opciones,
            'seleccion' => $seleccion,
            'periodo' => $periodo,
            'meses_disponibles' => $meses,
            'reporte' => $seleccion !== [] ? $service->datos($clienteId, $periodo, $seleccion) : null,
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
        $seleccion = ReporteCombinadoService::seleccion($request, $service->opciones($clienteId));
        if ($seleccion === []) {
            return Response::redirect($ctx['vista']['base']);
        }
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];
        $periodo = PeriodoReporte::desdeRequest($request, $service->meses($clienteId));
        $comentarios = trim((string) $request->input('comentarios', ''));
        $marcaDeAgua = filter_var($request->input('marca_de_agua', false), FILTER_VALIDATE_BOOLEAN);

        $pdf = $this->container->get(ReportePdfService::class)->generarCombinado(
            $clienteId,
            $service->datos($clienteId, $periodo, $seleccion) + ['periodo' => $periodo],
            $periodo->desde,
            $periodo->hasta,
            $usuario->id,
            $comentarios !== '' ? $comentarios : null,
            $marcaDeAgua,
        );

        $this->container->get(AuditService::class)->registrar(
            'pdf.generado', $usuario, $request->ip, $request->userAgent, 'reporte_pdf_combinado', $pdf['nombre'],
            ['cliente_id' => $clienteId, 'rango' => "{$periodo->desde} a {$periodo->hasta}", 'seleccion' => $seleccion, 'tamanio' => $pdf['tamanio']]
        );

        return Response::pdf($pdf);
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
