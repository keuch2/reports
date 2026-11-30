<?php

declare(strict_types=1);

namespace MisterCo\Reports\Controllers\Admin;

use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Core\Session;
use MisterCo\Reports\Core\View;
use MisterCo\Reports\Repositories\ConfiguracionRepository;
use MisterCo\Reports\Services\AuditService;

/**
 * Número de WhatsApp de soporte: los clientes ven un botón flotante que abre
 * un chat con este número (ver partials/whatsapp_soporte). Sin número, no hay botón.
 */
final class SoporteController
{
    public const CLAVE_NUMERO = 'soporte.whatsapp_numero';
    public const CLAVE_MENSAJE = 'soporte.whatsapp_mensaje';

    public function __construct(private readonly Container $container)
    {
    }

    public function mostrar(Request $request): Response
    {
        $config = $this->container->get(ConfiguracionRepository::class);
        $session = $this->container->get(Session::class);

        return Response::html($this->container->get(View::class)->render('admin/soporte', [
            'usuario' => $request->attributes['usuario'],
            'titulo' => 'Soporte',
            'numero' => (string) $config->get(self::CLAVE_NUMERO),
            'mensaje' => (string) $config->get(self::CLAVE_MENSAJE),
            'success' => $session->getFlash('success'),
            'error' => $session->getFlash('error'),
        ]));
    }

    public function guardar(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        $config = $this->container->get(ConfiguracionRepository::class);
        // Formato internacional sin "+", espacios ni guiones (wa.me lo exige así).
        $numero = (string) preg_replace('/\D+/', '', (string) $request->input('numero', ''));
        $mensaje = trim((string) $request->input('mensaje', ''));

        if ($numero !== '' && (strlen($numero) < 8 || strlen($numero) > 15)) {
            $session->flash('error', 'El número debe tener entre 8 y 15 dígitos, con código de país (ej. 595981123456).');

            return Response::redirect('/admin/soporte');
        }

        $usuario = $request->attributes['usuario'];
        if ($numero === '') {
            $config->delete(self::CLAVE_NUMERO);
        } else {
            $config->set(self::CLAVE_NUMERO, $numero, $usuario->id);
        }
        if ($mensaje === '') {
            $config->delete(self::CLAVE_MENSAJE);
        } else {
            $config->set(self::CLAVE_MENSAJE, mb_substr($mensaje, 0, 300), $usuario->id);
        }
        $this->container->get(AuditService::class)->registrar(
            'soporte.whatsapp_actualizado', $usuario, $request->ip, $request->userAgent, 'configuracion', self::CLAVE_NUMERO,
            ['configurado' => $numero !== '']
        );
        $session->flash('success', $numero === ''
            ? 'Botón de WhatsApp desactivado: los clientes ya no lo ven.'
            : 'Número de soporte guardado: los clientes ya ven el botón de WhatsApp.');

        return Response::redirect('/admin/soporte');
    }
}
