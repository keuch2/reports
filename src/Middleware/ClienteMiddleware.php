<?php

declare(strict_types=1);

namespace MisterCo\Reports\Middleware;

use Closure;
use MisterCo\Reports\Controllers\Admin\SoporteController;
use MisterCo\Reports\Repositories\ConfiguracionRepository;
use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Core\View;
use MisterCo\Reports\Repositories\ClienteRepository;
use MisterCo\Reports\Services\AuthService;
use MisterCo\Reports\Services\DashboardService;

final class ClienteMiddleware
{
    public function __construct(private readonly Container $container)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $auth = $this->container->get(AuthService::class);
        $usuario = $auth->usuarioActual();

        if ($usuario === null) {
            return Response::redirect('/login');
        }

        if (!$usuario->esCliente()) {
            return Response::html('<h1>403 — Acceso denegado</h1>', 403);
        }

        $request->attributes['usuario'] = $usuario;
        $view = $this->container->get(View::class);
        // El riel del cliente muestra solo las fuentes que tiene asignadas, y el
        // panel lateral de Meta Ads lista sus campañas.
        $view->compartir(
            'fuentes_cliente',
            $this->container->get(ClienteRepository::class)->fuentesAsignadas((int) $usuario->clienteId)
        );
        // Botón flotante de soporte por WhatsApp (Admin → Soporte); sin número, no se muestra.
        $config = $this->container->get(ConfiguracionRepository::class);
        $numero = (string) $config->get(SoporteController::CLAVE_NUMERO);
        $cliente = $this->container->get(ClienteRepository::class)->buscarPorId((int) $usuario->clienteId);
        $view->compartir('soporte_whatsapp', $numero === '' ? null : [
            'numero' => $numero,
            'mensaje' => (string) $config->get(SoporteController::CLAVE_MENSAJE),
            'cliente' => (string) ($cliente['nombre_comercial'] ?? ''),
        ]);
        $view->compartir(
            'campanias_menu',
            $this->container->get(DashboardService::class)->campaniasDelCliente((int) $usuario->clienteId)
        );

        return $next($request);
    }
}
