<?php

declare(strict_types=1);

/**
 * Inserta datos de demo de Google Ads para validar el dashboard, el detalle
 * de campaña (grupos de anuncios y anuncios), el PDF y el comparativo sin una
 * cuenta de Google conectada: 1 cuenta, 3 campañas (Búsqueda, Display y
 * Performance Max, esta última sin grupos), 4 grupos, 9 anuncios y 45 días.
 *
 * Uso: php bin/seed-demo-google.php [cliente_id]
 */

use Dotenv\Dotenv;
use MisterCo\Reports\Core\Database;
use MisterCo\Reports\Repositories\GoogleAdsRepository;

$basePath = dirname(__DIR__);
require_once $basePath . '/vendor/autoload.php';
Dotenv::createImmutable($basePath)->safeLoad();

$db = new Database(require $basePath . '/config/database.php');
$repo = new GoogleAdsRepository($db);

echo "[*] Limpiando datos demo previos de Google Ads...\n";
$db->execute("DELETE FROM google_ads_cuentas WHERE customer_id = 'demo_gads_001'");

$repo->upsertCuenta('demo_gads_001', 'Google Ads Demo Cliente Piloto', 'PYG', 'America/Asuncion', null);
$cuentaId = (int) $db->selectOne("SELECT id FROM google_ads_cuentas WHERE customer_id = 'demo_gads_001'")['id'];

// [google id, nombre, tipo, grupos => [nombre => tipo de grupo]]
$estructura = [
    ['demo_gc_1', 'Búsqueda · Marca', 'SEARCH', ['Marca exacta' => 'SEARCH_STANDARD', 'Competidores' => 'SEARCH_STANDARD']],
    ['demo_gc_2', 'Display · Remarketing', 'DISPLAY', ['Visitantes 30 días' => 'DISPLAY_STANDARD', 'Carrito abandonado' => 'DISPLAY_STANDARD']],
    ['demo_gc_3', 'Performance Max · Ventas', 'PERFORMANCE_MAX', []],
];

mt_srand(2026);
$desde = date('Y-m-d', strtotime('-45 days'));
$hasta = date('Y-m-d', strtotime('-1 day'));
$filasCampania = [];
$filasGrupo = [];
$filasAnuncio = [];
$metricas = static function (int $impresiones): array {
    $clicks = (int) ($impresiones * mt_rand(15, 70) / 1000);

    return [
        'gasto' => round($clicks * mt_rand(900, 2500), 2),
        'impresiones' => $impresiones,
        'clicks' => $clicks,
        'conversiones' => round($clicks * mt_rand(2, 8) / 100, 2),
        'valor_conversiones' => 0.0,
    ];
};

foreach ($estructura as [$gid, $nombre, $tipo, $grupos]) {
    $campaniaId = $repo->upsertCampania($cuentaId, $gid, $nombre, 'ENABLED', $tipo, 120000.0);
    $anunciosPorGrupo = [];
    foreach (array_keys($grupos) as $gi => $grupo) {
        $grupoId = $repo->upsertGrupo($campaniaId, "{$gid}_g{$gi}", $grupo, 'ENABLED', $grupos[$grupo]);
        $esBusqueda = $tipo === 'SEARCH';
        foreach (range(1, $esBusqueda ? 3 : 2) as $n) {
            $anunciosPorGrupo[$grupoId][] = $repo->upsertAnuncio(
                $grupoId, "{$gid}_g{$gi}_a{$n}", null,
                $esBusqueda ? 'RESPONSIVE_SEARCH_AD' : 'RESPONSIVE_DISPLAY_AD',
                $n === 3 ? 'PAUSED' : 'ENABLED',
                ["{$grupo}: oferta {$n}", 'Envío gratis en Asunción', 'Comprá online hoy'],
                ["Variante {$n} del anuncio para {$grupo}. Cuotas sin intereses con todas las tarjetas."],
                'https://example.com/promo',
            );
        }
    }

    for ($d = $desde; $d <= $hasta; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $total = ['gasto' => 0.0, 'impresiones' => 0, 'clicks' => 0, 'conversiones' => 0.0, 'valor_conversiones' => 0.0];
        if ($anunciosPorGrupo === []) {
            $total = $metricas(mt_rand(3000, 9000)); // Performance Max: solo totales de campaña.
        }
        foreach ($anunciosPorGrupo as $grupoId => $ids) {
            $grupoTotal = ['gasto' => 0.0, 'impresiones' => 0, 'clicks' => 0, 'conversiones' => 0.0, 'valor_conversiones' => 0.0];
            foreach ($ids as $anuncioId) {
                $m = $metricas(mt_rand(300, 2500));
                $filasAnuncio[] = ['id' => $anuncioId, 'fecha' => $d] + $m;
                foreach ($m as $k => $v) {
                    $grupoTotal[$k] += $v;
                }
            }
            $filasGrupo[] = ['id' => $grupoId, 'fecha' => $d] + $grupoTotal;
            foreach ($grupoTotal as $k => $v) {
                $total[$k] += $v;
            }
        }
        $filasCampania[] = ['campania_id' => $campaniaId, 'fecha' => $d] + $total;
    }
}

$repo->reemplazarMetricas($cuentaId, $desde, $hasta, $filasCampania);
$repo->reemplazarMetricasDetalle('grupo', $cuentaId, $desde, $hasta, $filasGrupo);
$repo->reemplazarMetricasDetalle('anuncio', $cuentaId, $desde, $hasta, $filasAnuncio);
$repo->marcarSincronizada($cuentaId);
printf("[✓] %d filas de campaña, %d de grupo y %d de anuncio.\n", count($filasCampania), count($filasGrupo), count($filasAnuncio));

$clienteId = (int) ($argv[1] ?? 0);
if ($clienteId <= 0) {
    $cli = $db->selectOne("SELECT id FROM clientes WHERE nombre_comercial = 'Cliente Piloto S.A.'")
        ?? $db->selectOne('SELECT id FROM clientes ORDER BY id LIMIT 1');
    $clienteId = (int) ($cli['id'] ?? 0);
}
if ($clienteId > 0) {
    $repo->reemplazarAsignadas($clienteId, array_map(static fn ($c) => (int) $c['id'], $repo->campaniasDeCuenta($cuentaId)));
    echo "[✓] Campañas de Google Ads asignadas al cliente {$clienteId}.\n";
}
