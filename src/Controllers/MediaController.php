<?php

declare(strict_types=1);

namespace MisterCo\Reports\Controllers;

use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Services\ImagenesLocales;

/**
 * Sirve las copias locales de imágenes de Meta (storage/media/). Solo con sesión:
 * son creatives y publicaciones de clientes. El nombre es un hash inmutable, así
 * que el navegador puede guardarlas en caché por mucho tiempo.
 */
final class MediaController
{
    private const TIPOS = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];

    public function __construct(private readonly Container $container)
    {
    }

    public function mostrar(Request $request): Response
    {
        $archivo = (string) ($request->attributes['archivo'] ?? '');
        $ruta = $this->container->get(ImagenesLocales::class)->ruta($archivo);
        if ($ruta === null) {
            return Response::html('<h1>404</h1>', 404);
        }

        $contenido = file_get_contents($ruta);
        if ($contenido === false) {
            return Response::html('<h1>404</h1>', 404);
        }

        return new Response($contenido, 200, [
            'Content-Type' => self::TIPOS[pathinfo($archivo, PATHINFO_EXTENSION)],
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
