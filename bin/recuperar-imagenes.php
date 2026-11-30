<?php

declare(strict_types=1);

/**
 * Descarga la copia local de las imágenes de anuncios y publicaciones que todavía
 * no la tienen. Si la URL guardada ya venció, le pide a Meta una nueva.
 * Se puede correr las veces que haga falta: lo ya copiado no se vuelve a bajar.
 *
 * Uso: php bin/recuperar-imagenes.php
 */

use MisterCo\Reports\Core\Application;
use MisterCo\Reports\Services\Meta\ImportacionService;
use MisterCo\Reports\Services\Meta\RedesSocialesService;

$basePath = dirname(__DIR__);
require_once $basePath . '/vendor/autoload.php';

$app = Application::bootstrap($basePath);

$pasos = [
    'Anuncios' => static fn () => $app->container->get(ImportacionService::class)->recuperarImagenesAnuncios(),
    'Publicaciones' => static fn () => $app->container->get(RedesSocialesService::class)->recuperarImagenes(),
];
$fallo = false;
foreach ($pasos as $nombre => $paso) {
    try {
        $r = $paso();
        echo "[*] {$nombre}: {$r['recuperadas']} imágenes copiadas, {$r['fallidas']} sin imagen disponible.\n";
    } catch (Throwable $e) {
        $fallo = true;
        fwrite(STDERR, "[!] {$nombre}: " . $e->getMessage() . "\n");
    }
}
exit($fallo ? 1 : 0);
