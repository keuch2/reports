<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Tiktok;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

/**
 * Cliente HTTP de la TikTok Marketing API (v1.3).
 *
 * - TikTok responde HTTP 200 incluso con errores: el resultado real está en
 *   `code` (0 = OK) y `message`.
 * - Reintentos con backoff exponencial para 5xx, límite de frecuencia (40100)
 *   y errores internos de TikTok (5xxxx).
 * - Paginación por `page` / `page_size` (máximo 1000) con `page_info.total_page`.
 */
final class TiktokApiClient
{
    private const BASE_URI = 'https://business-api.tiktok.com/open_api/v1.3/';
    private const MAX_REINTENTOS = 4;
    private const POR_PAGINA = 1000;
    /** Límite de frecuencia (QPS) de TikTok: se reintenta. */
    private const CODIGO_LIMITE = 40100;

    private Client $http;

    public function __construct(private readonly string $accessToken)
    {
        $this->http = new Client(['timeout' => 60, 'http_errors' => false]);
    }

    /**
     * Anunciantes autorizados para la app.
     *
     * @return list<array{advertiser_id: string, advertiser_name: string}>
     */
    public function anunciantes(string $appId, string $secret): array
    {
        $data = $this->get('oauth2/advertiser/get/', ['app_id' => $appId, 'secret' => $secret]);

        return array_values(array_map(static fn ($a) => [
            'advertiser_id' => (string) ($a['advertiser_id'] ?? ''),
            'advertiser_name' => (string) ($a['advertiser_name'] ?? ''),
        ], (array) ($data['list'] ?? [])));
    }

    /**
     * Nombre, moneda y zona horaria de los anunciantes (hasta 100 por llamada).
     *
     * @param list<string> $advertiserIds
     * @return list<array<string, mixed>>
     */
    public function infoAnunciantes(array $advertiserIds): array
    {
        $info = [];
        foreach (array_chunk($advertiserIds, 100) as $lote) {
            $data = $this->get('advertiser/info/', [
                'advertiser_ids' => $lote,
                'fields' => ['advertiser_id', 'name', 'currency', 'timezone', 'display_timezone'],
            ]);
            foreach ((array) ($data['list'] ?? []) as $a) {
                $info[] = $a;
            }
        }

        return $info;
    }

    /**
     * Recorre todas las páginas de un endpoint de listado (campaign/get, adgroup/get, ad/get…).
     *
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function paginar(string $endpoint, array $query): \Generator
    {
        $pagina = 1;
        do {
            $data = $this->get($endpoint, $query + ['page' => $pagina, 'page_size' => self::POR_PAGINA]);
            foreach ((array) ($data['list'] ?? []) as $fila) {
                yield $fila;
            }
            $totalPaginas = (int) ($data['page_info']['total_page'] ?? 1);
            $pagina++;
        } while ($pagina <= $totalPaginas);
    }

    /**
     * Reporte sincrónico (report/integrated/get) con paginación.
     *
     * @param list<string> $dimensiones
     * @param list<string> $metricas
     * @return \Generator<int, array{dimensions: array<string, mixed>, metrics: array<string, mixed>}>
     */
    public function reporte(string $advertiserId, string $nivel, array $dimensiones, array $metricas, string $desde, string $hasta): \Generator
    {
        return $this->paginar('report/integrated/get/', [
            'advertiser_id' => $advertiserId,
            'report_type' => 'BASIC',
            'data_level' => $nivel,
            'dimensions' => $dimensiones,
            'metrics' => $metricas,
            'start_date' => $desde,
            'end_date' => $hasta,
        ]);
    }

    /**
     * Portadas de los videos de anuncios (hasta 60 por llamada).
     *
     * @param list<string> $videoIds
     * @return array<string, string> video_id => URL de la portada
     */
    public function portadasVideo(string $advertiserId, array $videoIds): array
    {
        $portadas = [];
        foreach (array_chunk(array_values(array_unique($videoIds)), 60) as $lote) {
            $data = $this->get('file/video/ad/info/', ['advertiser_id' => $advertiserId, 'video_ids' => $lote]);
            foreach ((array) ($data['list'] ?? []) as $v) {
                $url = (string) ($v['video_cover_url'] ?? $v['poster_url'] ?? '');
                if ($url !== '' && isset($v['video_id'])) {
                    $portadas[(string) $v['video_id']] = $url;
                }
            }
        }

        return $portadas;
    }

    /**
     * URLs de imágenes de anuncios (hasta 100 por llamada).
     *
     * @param list<string> $imageIds
     * @return array<string, string> image_id => URL
     */
    public function urlsImagenes(string $advertiserId, array $imageIds): array
    {
        $urls = [];
        foreach (array_chunk(array_values(array_unique($imageIds)), 100) as $lote) {
            $data = $this->get('file/image/ad/info/', ['advertiser_id' => $advertiserId, 'image_ids' => $lote]);
            foreach ((array) ($data['list'] ?? []) as $i) {
                if (isset($i['image_id'], $i['image_url'])) {
                    $urls[(string) $i['image_id']] = (string) $i['image_url'];
                }
            }
        }

        return $urls;
    }

    /**
     * GET con los arrays (listas y objetos como `filtering`) codificados en JSON,
     * como los espera TikTok, y reintentos.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed> El `data` de la respuesta.
     */
    private function get(string $endpoint, array $query): array
    {
        $query = array_map(static fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $query);
        $opciones = ['headers' => ['Access-Token' => $this->accessToken], 'query' => $query];

        $ultimoError = null;
        for ($intento = 1; $intento <= self::MAX_REINTENTOS; $intento++) {
            try {
                $resp = $this->http->request('GET', self::BASE_URI . $endpoint, $opciones);
            } catch (ConnectException | RequestException $e) {
                $ultimoError = $e;
                $this->dormir($intento);
                continue;
            }

            $status = $resp->getStatusCode();
            $payload = json_decode((string) $resp->getBody(), true);
            $payload = is_array($payload) ? $payload : [];
            $code = isset($payload['code']) ? (int) $payload['code'] : null;

            if ($status >= 200 && $status < 300 && $code === 0) {
                return is_array($payload['data'] ?? null) ? $payload['data'] : [];
            }

            $reintentable = $status >= 500 || $status === 429 || $code === self::CODIGO_LIMITE || ($code !== null && $code >= 50000);
            if ($reintentable && $intento < self::MAX_REINTENTOS) {
                $this->dormir($intento);
                continue;
            }

            throw new TiktokApiException(
                'TikTok API ' . ($code ?? $status) . ': ' . (string) ($payload['message'] ?? 'Error desconocido'),
                httpStatus: $status,
                tiktokCode: $code,
            );
        }

        throw new TiktokApiException(
            'Fallaron todos los reintentos: ' . ($ultimoError?->getMessage() ?? 'desconocido'),
            previous: $ultimoError,
        );
    }

    private function dormir(int $intento): void
    {
        usleep((int) (((2 ** ($intento - 1)) + random_int(0, 500) / 1000) * 1_000_000));
    }
}
