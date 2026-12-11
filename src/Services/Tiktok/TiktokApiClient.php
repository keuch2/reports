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
    /** Sin permiso sobre algún recurso pedido (p. ej. imágenes de otra cuenta). */
    private const CODIGO_SIN_PERMISO = 40001;

    private Client $http;

    public function __construct(private readonly string $accessToken)
    {
        $this->http = new Client(['timeout' => 60, 'http_errors' => false]);
    }

    /**
     * Usuario de TikTok for Business dueño del token (core_user_id, display_name, email).
     *
     * @return array<string, mixed>
     */
    public function usuario(): array
    {
        return $this->get('user/info/', []);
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
     * Portadas de los videos de anuncios (hasta 60 por llamada). Los videos a
     * los que TikTok no da acceso se saltean (ver porLotesConPermiso).
     *
     * @param list<string> $videoIds
     * @return array{0: array<string, string>, 1: list<string>} [video_id => URL de la portada, ids sin permiso]
     */
    public function portadasVideo(string $advertiserId, array $videoIds): array
    {
        return $this->porLotesConPermiso('file/video/ad/info/', $advertiserId, 'video_ids', $videoIds, 60,
            static function (array $v): ?array {
                $url = (string) ($v['video_cover_url'] ?? $v['poster_url'] ?? '');

                return $url !== '' && isset($v['video_id']) ? [(string) $v['video_id'], $url] : null;
            });
    }

    /**
     * URLs de imágenes de anuncios (hasta 100 por llamada). Las imágenes a las
     * que TikTok no da acceso se saltean (ver porLotesConPermiso).
     *
     * @param list<string> $imageIds
     * @return array{0: array<string, string>, 1: list<string>} [image_id => URL, ids sin permiso]
     */
    public function urlsImagenes(string $advertiserId, array $imageIds): array
    {
        return $this->porLotesConPermiso('file/image/ad/info/', $advertiserId, 'image_ids', $imageIds, 100,
            static fn (array $i): ?array => isset($i['image_id'], $i['image_url']) ? [(string) $i['image_id'], (string) $i['image_url']] : null);
    }

    /**
     * Business Centers a los que accede la conexión (para leer publicaciones de
     * identidades BC_AUTH_TT, que TikTok solo entrega con el BC dueño).
     *
     * @return list<string>
     */
    public function businessCenters(): array
    {
        try {
            $data = $this->get('bc/get/', ['page' => 1, 'page_size' => 50]);
        } catch (TiktokApiException $e) {
            if ($e->esTokenInvalido()) {
                throw $e;
            }

            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($b) => (string) ($b['bc_info']['bc_id'] ?? ''),
            (array) ($data['list'] ?? [])
        )));
    }

    /**
     * Portada de la publicación de TikTok que promociona un Spark Ad, leída
     * desde la identidad del anuncio (identity/video/info). null si TikTok no
     * la da: no corta la importación. La respuesta se recorre buscando la
     * primera URL de portada/miniatura, sin depender de un nombre de campo.
     */
    public function portadaPublicacion(string $advertiserId, string $itemId, string $identityType, string $identityId, ?string $bcId): ?string
    {
        if ($itemId === '' || $identityType === '' || $identityId === '') {
            return null;
        }
        $query = ['advertiser_id' => $advertiserId, 'item_id' => $itemId, 'identity_type' => $identityType, 'identity_id' => $identityId];
        if ($bcId !== null && $bcId !== '') {
            $query['identity_authorized_bc_id'] = $bcId;
        }
        try {
            $data = $this->get('identity/video/info/', $query);
        } catch (TiktokApiException $e) {
            if ($e->esTokenInvalido()) {
                throw $e;
            }

            return null;
        }

        return self::buscarUrlPortada($data);
    }

    /** Primera URL https bajo una clave de portada/miniatura (cover, poster, thumbnail). */
    private static function buscarUrlPortada(array $datos): ?string
    {
        foreach ($datos as $clave => $valor) {
            if (is_string($valor) && preg_match('/cover|poster|thumbnail/i', (string) $clave) && str_starts_with($valor, 'https://')) {
                return $valor;
            }
        }
        foreach ($datos as $valor) {
            if (is_array($valor) && ($url = self::buscarUrlPortada($valor)) !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Consulta archivos por lotes. TikTok rechaza el lote ENTERO (40001
     * "Insufficient permissions for some images: [id id …]") si alguno no es
     * accesible para la cuenta, p. ej. imágenes de otra cuenta o de la
     * biblioteca del Business Center. Se reintenta sin los ids que nombra el
     * error; si no los nombra, de a uno. Así se obtienen todos los accesibles.
     *
     * @param list<string> $ids
     * @param callable(array<string, mixed>): ?array{0: string, 1: string} $extraer
     * @return array{0: array<string, string>, 1: list<string>}
     */
    private function porLotesConPermiso(string $endpoint, string $advertiserId, string $campo, array $ids, int $tamanio, callable $extraer): array
    {
        $resultado = [];
        $sinPermiso = [];
        $pendientes = array_chunk(array_values(array_unique(array_filter($ids))), $tamanio);
        while (($lote = array_shift($pendientes)) !== null) {
            if ($lote === []) {
                continue;
            }
            try {
                $data = $this->get($endpoint, ['advertiser_id' => $advertiserId, $campo => $lote]);
            } catch (TiktokApiException $e) {
                if ($e->tiktokCode !== self::CODIGO_SIN_PERMISO) {
                    throw $e;
                }
                $rechazados = array_values(array_intersect($lote, self::idsDelError($e->getMessage())));
                if ($rechazados !== []) {
                    array_push($sinPermiso, ...$rechazados);
                    array_unshift($pendientes, array_values(array_diff($lote, $rechazados)));
                } elseif (count($lote) > 1) {
                    foreach (array_reverse($lote) as $id) {
                        array_unshift($pendientes, [$id]);
                    }
                } else {
                    $sinPermiso[] = $lote[0];
                }
                continue;
            }
            foreach ((array) ($data['list'] ?? []) as $fila) {
                $par = $extraer((array) $fila);
                if ($par !== null) {
                    $resultado[$par[0]] = $par[1];
                }
            }
        }

        return [$resultado, $sinPermiso];
    }

    /** @return list<string> Ids entre corchetes del mensaje de error de TikTok. */
    private static function idsDelError(string $mensaje): array
    {
        if (!preg_match('/\[([^\]]*)\]/', $mensaje, $m)) {
            return [];
        }

        return array_values(array_filter(preg_split('/[\s,]+/', trim($m[1])) ?: []));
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
