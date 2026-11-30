<?php

declare(strict_types=1);

/**
 * Descarga la copia local de las imágenes de anuncios (Meta y TikTok) y publicaciones
 * que todavía no la tienen. Si la URL guardada ya venció, le pide a Meta una nueva.
 * Se puede correr las veces que haga falta: lo ya copiado no se vuelve a bajar.
 *
 * Uso: php bin/recuperar-imagenes.php
 */

use MisterCo\Reports\Core\Application;
use MisterCo\Reports\Services\Meta\ImportacionService;
use MisterCo\Reports\Repositories\TiktokAdsRepository;
use MisterCo\Reports\Services\Meta\RedesSocialesService;
use MisterCo\Reports\Services\Tiktok\TiktokImportacionService;
use MisterCo\Reports\Services\Tiktok\TiktokTokenService;

$basePath = dirname(__DIR__);
require_once $basePath . '/vendor/autoload.php';

$app = Application::bootstrap($basePath);

$pasos = [
    'Anuncios' => static fn () => $app->container->get(ImportacionService::class)->recuperarImagenesAnuncios(),
    'Publicaciones' => static fn () => $app->container->get(RedesSocialesService::class)->recuperarImagenes(),
];
// TikTok Ads: vistas previas de anuncios (portada del video, imagen o publicación del Spark Ad).
if ($app->container->get(TiktokTokenService::class)->tieneToken()) {
    foreach ($app->container->get(TiktokAdsRepository::class)->listarCuentas() as $cuenta) {
        $pasos['TikTok · ' . $cuenta['nombre']] = static fn () => $app->container->get(TiktokImportacionService::class)
            ->recuperarPortadas((int) $cuenta['id']);
    }
}
$fallo = false;
foreach ($pasos as $nombre => $paso) {
    try {
        $r = $paso();
        echo "[*] {$nombre}: {$r['recuperadas']} imágenes copiadas, {$r['fallidas']} sin imagen disponible.\n";
        foreach (array_slice($r['sin_vista_previa'] ?? [], 0, 20) as $anuncio) {
            echo "      sin vista previa: {$anuncio}\n";
        }
    } catch (Throwable $e) {
        $fallo = true;
        fwrite(STDERR, "[!] {$nombre}: " . $e->getMessage() . "\n");
    }
}
exit($fallo ? 1 : 0);
