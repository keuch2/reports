<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Tiktok;

use MisterCo\Reports\Repositories\ImportacionTiktokRepository;
use MisterCo\Reports\Repositories\TiktokAdsRepository;
use MisterCo\Reports\Services\ImagenesLocales;
use RuntimeException;
use Throwable;

/**
 * Sincronización de cuentas de TikTok Ads e importación on-demand por tramos:
 *
 *  1. iniciar(): estructura completa de la cuenta (campañas → grupos →
 *     anuncios, incluidas las eliminadas para no perder su historial) y copia
 *     local de las portadas. Devuelve los tramos de fechas.
 *  2. tramo(): métricas diarias por anuncio de hasta 30 días (límite de TikTok
 *     con dimensión diaria), reemplazando las del rango.
 *  3. finalizar(): cierra la importación.
 */
final class TiktokImportacionService
{
    private const DIAS_POR_TRAMO = 30;

    /** Métrica de TikTok => columna de tiktok_metricas_diarias. */
    private const METRICAS = [
        'spend' => 'gasto',
        'impressions' => 'impresiones',
        'clicks' => 'clicks',
        'reach' => 'alcance',
        'conversion' => 'conversiones',
        'video_play_actions' => 'reproducciones',
        'video_watched_2s' => 'vistas_2s',
        'video_watched_6s' => 'vistas_6s',
        'video_views_p100' => 'vistas_completas',
        'likes' => 'me_gusta',
        'comments' => 'comentarios',
        'shares' => 'compartidos',
        'follows' => 'seguidores',
        'profile_visits' => 'visitas_perfil',
    ];

    public function __construct(
        private readonly TiktokTokenService $tokenService,
        private readonly TiktokAdsRepository $repo,
        private readonly ImportacionTiktokRepository $importaciones,
        private readonly ImagenesLocales $imagenes,
    ) {
    }

    /**
     * Descubre las cuentas publicitarias autorizadas y actualiza nombre, moneda y zona horaria.
     *
     * @return array{cuentas: int}
     * @throws TiktokApiException
     */
    public function sincronizar(): array
    {
        $api = $this->tokenService->cliente();
        $ids = $this->tokenService->anunciantesAutorizados();
        if ($ids === []) {
            $oauth = $this->tokenService->oauth();
            $ids = array_column($api->anunciantes($oauth->appId(), $oauth->appSecret()), 'advertiser_id');
        }

        $cuentas = 0;
        foreach ($api->infoAnunciantes(array_values(array_filter($ids))) as $a) {
            $id = (string) ($a['advertiser_id'] ?? '');
            if ($id === '') {
                continue;
            }
            $this->repo->upsertCuenta(
                $id,
                (string) ($a['name'] ?? $id),
                isset($a['currency']) ? (string) $a['currency'] : null,
                isset($a['display_timezone']) ? (string) $a['display_timezone'] : (isset($a['timezone']) ? (string) $a['timezone'] : null),
            );
            $cuentas++;
        }

        return ['cuentas' => $cuentas];
    }

    /**
     * Abre la importación: trae la estructura de la cuenta y devuelve los tramos.
     *
     * @return array{importacion_id:int, tramos:list<array{0:string,1:string}>, campanias:int, grupos:int, anuncios:int}
     */
    public function iniciar(int $cuentaId, string $desde, string $hasta, int $usuarioId): array
    {
        $cuenta = $this->repo->buscarCuenta($cuentaId) ?? throw new RuntimeException("Cuenta de TikTok {$cuentaId} no existe.");
        $importacionId = $this->importaciones->crear($cuentaId, $usuarioId, $desde, $hasta);

        return $this->conRegistroDeFallo($importacionId, function () use ($cuenta, $cuentaId, $importacionId, $desde, $hasta): array {
            $api = $this->tokenService->cliente();
            $advertiserId = (string) $cuenta['advertiser_id'];
            $avisos = [];

            $campanias = [];
            foreach ($api->paginar('campaign/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => ['campaign_id', 'campaign_name', 'objective_type', 'operation_status', 'secondary_status', 'budget', 'budget_mode'],
                'filtering' => ['secondary_status' => 'CAMPAIGN_STATUS_ALL'],
            ]) as $c) {
                $campanias[(string) $c['campaign_id']] = $this->repo->upsertCampania(
                    $cuentaId,
                    (string) $c['campaign_id'],
                    (string) ($c['campaign_name'] ?? $c['campaign_id']),
                    isset($c['objective_type']) ? (string) $c['objective_type'] : null,
                    self::estado($c),
                    isset($c['budget']) && (float) $c['budget'] > 0 ? (float) $c['budget'] : null,
                    isset($c['budget_mode']) ? (string) $c['budget_mode'] : null,
                );
            }

            $grupos = [];
            foreach ($api->paginar('adgroup/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => ['adgroup_id', 'campaign_id', 'adgroup_name', 'operation_status', 'secondary_status', 'optimization_goal'],
                'filtering' => ['secondary_status' => 'ADGROUP_STATUS_ALL'],
            ]) as $g) {
                $campaniaId = $campanias[(string) ($g['campaign_id'] ?? '')] ?? null;
                if ($campaniaId === null) {
                    continue;
                }
                $grupos[(string) $g['adgroup_id']] = $this->repo->upsertGrupo(
                    $campaniaId,
                    (string) $g['adgroup_id'],
                    (string) ($g['adgroup_name'] ?? $g['adgroup_id']),
                    self::estado($g),
                    isset($g['optimization_goal']) ? (string) $g['optimization_goal'] : null,
                );
            }

            $anuncios = [];
            foreach ($api->paginar('ad/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => ['ad_id', 'adgroup_id', 'ad_name', 'ad_text', 'video_id', 'image_ids', 'landing_page_url', 'operation_status', 'secondary_status'],
                'filtering' => ['secondary_status' => 'AD_STATUS_ALL'],
            ]) as $a) {
                $grupoId = $grupos[(string) ($a['adgroup_id'] ?? '')] ?? null;
                if ($grupoId === null) {
                    continue;
                }
                $id = $this->repo->upsertAnuncio(
                    $grupoId,
                    (string) $a['ad_id'],
                    (string) ($a['ad_name'] ?? $a['ad_id']),
                    self::estado($a),
                    isset($a['ad_text']) && $a['ad_text'] !== '' ? (string) $a['ad_text'] : null,
                    isset($a['video_id']) && $a['video_id'] !== '' ? (string) $a['video_id'] : null,
                    null,
                    isset($a['landing_page_url']) && $a['landing_page_url'] !== '' ? (string) $a['landing_page_url'] : null,
                );
                $anuncios[] = [
                    'id' => $id,
                    'tiktok_ad_id' => (string) $a['ad_id'],
                    'video_id' => (string) ($a['video_id'] ?? ''),
                    'image_id' => (string) (((array) ($a['image_ids'] ?? []))[0] ?? ''),
                ];
            }

            try {
                $this->guardarPortadas($api, $advertiserId, $anuncios);
            } catch (TiktokApiException $e) {
                // Sin portadas el reporte sigue siendo útil: se avisa y se sigue.
                $avisos[] = 'No se pudieron descargar las portadas de los anuncios: ' . $e->getMessage();
            }

            $this->importaciones->registrarEstructura($importacionId, count($campanias) + count($grupos) + count($anuncios));
            $this->importaciones->sumarTramo($importacionId, 0, $avisos);

            return [
                'importacion_id' => $importacionId,
                'tramos' => self::tramos($desde, $hasta),
                'campanias' => count($campanias),
                'grupos' => count($grupos),
                'anuncios' => count($anuncios),
            ];
        });
    }

    /**
     * Métricas diarias por anuncio de un tramo.
     *
     * @return array{filas:int}
     */
    public function tramo(int $importacionId, string $desde, string $hasta): array
    {
        $imp = $this->importacionEnCurso($importacionId);
        if ($desde < $imp['rango_inicio'] || $hasta > $imp['rango_fin'] || $desde > $hasta) {
            throw new RuntimeException('El tramo está fuera del rango de la importación.');
        }

        return $this->conRegistroDeFallo($importacionId, function () use ($imp, $importacionId, $desde, $hasta): array {
            $cuentaId = (int) $imp['cuenta_id'];
            $cuenta = $this->repo->buscarCuenta($cuentaId) ?? throw new RuntimeException('La cuenta de TikTok ya no existe.');
            $mapa = $this->repo->mapaAnuncios($cuentaId);
            $avisos = $imp['avisos'];

            $filas = [];
            $sinAnuncio = 0;
            $reporte = $this->tokenService->cliente()->reporte(
                (string) $cuenta['advertiser_id'], 'AUCTION_AD', ['ad_id', 'stat_time_day'], array_keys(self::METRICAS), $desde, $hasta
            );
            foreach ($reporte as $r) {
                $dim = (array) ($r['dimensions'] ?? []);
                $met = (array) ($r['metrics'] ?? []);
                if ((float) ($met['impressions'] ?? 0) <= 0 && (float) ($met['spend'] ?? 0) <= 0) {
                    continue;
                }
                $anuncioId = $mapa[(string) ($dim['ad_id'] ?? '')] ?? null;
                if ($anuncioId === null) {
                    $sinAnuncio++;
                    continue;
                }
                $fila = ['anuncio_id' => $anuncioId, 'fecha' => substr((string) ($dim['stat_time_day'] ?? ''), 0, 10)];
                foreach (self::METRICAS as $metrica => $columna) {
                    $valor = $met[$metrica] ?? 0;
                    $fila[$columna] = in_array($columna, ['gasto', 'conversiones'], true) ? round((float) $valor, 2) : (int) round((float) $valor);
                }
                $filas[] = $fila;
            }

            $this->repo->reemplazarMetricas($cuentaId, $desde, $hasta, $filas);
            if ($sinAnuncio > 0) {
                $avisos[] = "{$sinAnuncio} filas del {$desde} al {$hasta} son de anuncios que TikTok ya no lista y no se importaron.";
            }
            $this->importaciones->sumarTramo($importacionId, count($filas), $avisos);

            return ['filas' => count($filas)];
        });
    }

    /**
     * @return array{importacion_id:int, entidades:int, filas:int, avisos:list<string>}
     */
    public function finalizar(int $importacionId): array
    {
        $imp = $this->importacionEnCurso($importacionId);
        $this->importaciones->marcarCompletada($importacionId);
        $this->repo->marcarSincronizada((int) $imp['cuenta_id']);

        return [
            'importacion_id' => $importacionId,
            'entidades' => (int) $imp['entidades_afectadas'],
            'filas' => (int) $imp['filas_afectadas'],
            'avisos' => $imp['avisos'],
        ];
    }

    /**
     * Copia local de la portada (video) o la primera imagen de cada anuncio que
     * todavía no la tiene. Las URLs de TikTok vencen.
     *
     * @param list<array{id:int, tiktok_ad_id:string, video_id:string, image_id:string}> $anuncios
     */
    private function guardarPortadas(TiktokApiClient $api, string $advertiserId, array $anuncios): void
    {
        $videos = array_values(array_filter(array_column($anuncios, 'video_id')));
        $imagenes = array_values(array_filter(array_column($anuncios, 'image_id')));
        $portadas = $videos !== [] ? $api->portadasVideo($advertiserId, $videos) : [];
        $urlsImagenes = $imagenes !== [] ? $api->urlsImagenes($advertiserId, $imagenes) : [];

        foreach ($anuncios as $a) {
            $url = $portadas[$a['video_id']] ?? $urlsImagenes[$a['image_id']] ?? null;
            if ($url === null) {
                continue;
            }
            $this->repo->upsertImagenUrl($a['id'], $url);
            $archivo = $this->imagenes->guardar($url, 'tiktok:' . $a['tiktok_ad_id']);
            if ($archivo !== null) {
                $this->repo->guardarImagenLocal($a['id'], $archivo);
            }
        }
    }

    /** Estado efectivo: `secondary_status` es más preciso (incluye eliminados y rechazados). */
    private static function estado(array $entidad): ?string
    {
        $estado = $entidad['secondary_status'] ?? $entidad['operation_status'] ?? null;

        return $estado !== null && $estado !== '' ? (string) $estado : null;
    }

    /** @return array<string, mixed> */
    private function importacionEnCurso(int $importacionId): array
    {
        $imp = $this->importaciones->buscar($importacionId) ?? throw new RuntimeException("Importación {$importacionId} no existe.");
        if ($imp['estado'] !== 'en_curso') {
            throw new RuntimeException("La importación {$importacionId} ya no está en curso.");
        }

        return $imp;
    }

    /**
     * @template T
     * @param callable(): T $paso
     * @return T
     */
    private function conRegistroDeFallo(int $importacionId, callable $paso): mixed
    {
        try {
            return $paso();
        } catch (Throwable $e) {
            $this->importaciones->marcarFallida($importacionId, $e->getMessage());
            throw $e;
        }
    }

    /** @return list<array{0:string, 1:string}> */
    private static function tramos(string $desde, string $hasta): array
    {
        $tramos = [];
        for ($inicio = $desde; $inicio <= $hasta; $inicio = date('Y-m-d', strtotime($fin . ' +1 day'))) {
            $fin = min($hasta, date('Y-m-d', strtotime($inicio . ' +' . (self::DIAS_POR_TRAMO - 1) . ' days')));
            $tramos[] = [$inicio, $fin];
        }

        return $tramos;
    }
}
