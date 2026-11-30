<?php

declare(strict_types=1);

/**
 * Inserta datos de demo de TikTok Ads para validar dashboard, detalle de
 * campaña, PDF y comparativo sin una app de TikTok aprobada:
 * 1 cuenta, 3 campañas (video, tráfico, leads), 6 grupos, 12 anuncios y 60
 * días de métricas diarias. Asigna las campañas al cliente demo.
 *
 * Uso: php bin/seed-demo-tiktok.php [cliente_id]
 */

use Dotenv\Dotenv;
use MisterCo\Reports\Core\Database;
use MisterCo\Reports\Repositories\TiktokAdsRepository;

$basePath = dirname(__DIR__);
require_once $basePath . '/vendor/autoload.php';
Dotenv::createImmutable($basePath)->safeLoad();

$db = new Database(require $basePath . '/config/database.php');
$repo = new TiktokAdsRepository($db);

echo "[*] Limpiando datos demo previos de TikTok...\n";
$db->execute("DELETE FROM tiktok_cuentas WHERE advertiser_id = 'demo_tt_001'");

echo "[*] Creando cuenta, campañas, grupos y anuncios...\n";
$repo->upsertCuenta('demo_tt_001', 'TikTok Demo Cliente Piloto', 'PYG', 'America/Asuncion');
$cuentaId = (int) $db->selectOne("SELECT id FROM tiktok_cuentas WHERE advertiser_id = 'demo_tt_001'")['id'];

$estructura = [
    ['demo_ttc_1', 'Verano 2027 · Awareness video', 'VIDEO_VIEWS', 'CAMPAIGN_STATUS_ENABLE'],
    ['demo_ttc_2', 'Tráfico a la web · Promo', 'TRAFFIC', 'CAMPAIGN_STATUS_ENABLE'],
    ['demo_ttc_3', 'Leads formulario instantáneo', 'LEAD_GENERATION', 'CAMPAIGN_STATUS_DISABLE'],
];
$anuncios = [];
foreach ($estructura as $ci => [$tid, $nombre, $objetivo, $estado]) {
    $campaniaId = $repo->upsertCampania($cuentaId, $tid, $nombre, $objetivo, $estado, 100000.0 + $ci * 50000, 'BUDGET_MODE_DAY');
    foreach (['Jóvenes 18-24', 'Adultos 25-34'] as $gi => $grupo) {
        $grupoId = $repo->upsertGrupo($campaniaId, "{$tid}_g{$gi}", $grupo, 'ADGROUP_STATUS_DELIVERY_OK', 'CLICK');
        foreach (['A', 'B'] as $variante) {
            $anuncios[] = [
                'id' => $repo->upsertAnuncio($grupoId, "{$tid}_g{$gi}_{$variante}", "{$nombre} · {$grupo} · Creativo {$variante}",
                    'AD_STATUS_DELIVERY_OK', "¡Descubrí la promo de verano! Creativo {$variante} para {$grupo}. #verano #promo",
                    "demo_video_{$ci}{$gi}{$variante}", null, 'https://example.com/promo'),
                'objetivo' => $objetivo,
            ];
        }
    }
}

echo "[*] Generando 60 días de métricas...\n";
mt_srand(2027);
$desde = date('Y-m-d', strtotime('-60 days'));
$hasta = date('Y-m-d', strtotime('-1 day'));
$filas = [];
for ($d = $desde; $d <= $hasta; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
    foreach ($anuncios as $a) {
        $impresiones = mt_rand(2000, 15000);
        $reproducciones = (int) ($impresiones * mt_rand(40, 80) / 100);
        $filas[] = [
            'anuncio_id' => $a['id'],
            'fecha' => $d,
            'gasto' => round($impresiones * mt_rand(8, 20) / 1000 * 1000, 2), // CPM ~ 8.000–20.000 PYG
            'impresiones' => $impresiones,
            'clicks' => (int) ($impresiones * mt_rand(5, 25) / 1000),
            'alcance' => (int) ($impresiones * mt_rand(60, 85) / 100),
            'conversiones' => $a['objetivo'] === 'LEAD_GENERATION' ? mt_rand(0, 6) : mt_rand(0, 1),
            'reproducciones' => $reproducciones,
            'vistas_2s' => (int) ($reproducciones * 0.7),
            'vistas_6s' => (int) ($reproducciones * 0.4),
            'vistas_completas' => (int) ($reproducciones * mt_rand(8, 20) / 100),
            'me_gusta' => mt_rand(10, 200),
            'comentarios' => mt_rand(0, 20),
            'compartidos' => mt_rand(0, 15),
            'seguidores' => mt_rand(0, 10),
            'visitas_perfil' => mt_rand(5, 60),
        ];
    }
}
$repo->reemplazarMetricas($cuentaId, $desde, $hasta, $filas);
$repo->marcarSincronizada($cuentaId);
echo '[✓] ' . count($filas) . " filas diarias.\n";

$clienteId = (int) ($argv[1] ?? 0);
if ($clienteId <= 0) {
    $cli = $db->selectOne("SELECT id FROM clientes WHERE nombre_comercial = 'Cliente Piloto S.A.'")
        ?? $db->selectOne('SELECT id FROM clientes ORDER BY id LIMIT 1');
    $clienteId = (int) ($cli['id'] ?? 0);
}
if ($clienteId > 0) {
    $repo->reemplazarAsignadas($clienteId, array_map(static fn ($c) => (int) $c['id'], $repo->campaniasDeCuenta($cuentaId)));
    echo "[✓] Campañas de TikTok asignadas al cliente {$clienteId}.\n";
} else {
    echo "[!] No hay clientes: asigná las campañas desde la ficha del cliente.\n";
}
