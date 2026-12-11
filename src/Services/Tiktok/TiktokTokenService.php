<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Tiktok;

use MisterCo\Reports\Repositories\ConexionRepository;
use MisterCo\Reports\Repositories\ConfiguracionRepository;

/**
 * Conexiones con TikTok for Business (varias: cada usuario que autorizó la app
 * es una fila de `conexiones`) y el TiktokApiClient de cada una. La credencial
 * guarda el access token y los anunciantes que autorizó, en JSON cifrado.
 * TikTok entrega tokens de larga duración: no hay refresh.
 */
final class TiktokTokenService
{
    public const PLATAFORMA = 'tiktok';

    /** Token único de antes de las conexiones múltiples (se migra solo). */
    private const LEGADO_TOKEN = 'tiktok.access_token';
    private const LEGADO_ANUNCIANTES = 'tiktok.advertiser_ids';

    public function __construct(
        private readonly ConexionRepository $conexiones,
        private readonly ConfiguracionRepository $config,
        private readonly TiktokOAuthService $oauth,
    ) {
    }

    public function tieneToken(): bool
    {
        return $this->conexiones() !== [];
    }

    /** @return list<array<string, mixed>> Conexiones con TikTok (sin el token). */
    public function conexiones(): array
    {
        $this->migrarLegado();

        return $this->conexiones->listar(self::PLATAFORMA);
    }

    /** @return array<string, mixed>|null */
    public function conexion(int $id): ?array
    {
        return $this->conexiones->buscar(self::PLATAFORMA, $id);
    }

    /**
     * Guarda (o renueva, si ese usuario ya estaba conectado) una conexión y
     * devuelve su id.
     *
     * @param list<string> $advertiserIds Anunciantes autorizados en esta conexión.
     */
    public function guardarConexion(string $accessToken, array $advertiserIds, ?int $usuarioId): int
    {
        [$cuenta, $nombre] = $this->identificar($accessToken, $advertiserIds);

        return $this->conexiones->guardar(
            self::PLATAFORMA, $cuenta, $nombre,
            (string) json_encode(['token' => $accessToken, 'anunciantes' => array_values($advertiserIds)]),
            $usuarioId,
        );
    }

    public function borrarConexion(int $id): void
    {
        $this->conexiones->eliminar(self::PLATAFORMA, $id);
    }

    public function marcarSincronizada(int $id): void
    {
        $this->conexiones->marcarSincronizada($id);
    }

    /**
     * Cliente de la conexión con la que se accede a una cuenta.
     *
     * @throws TiktokApiException
     */
    public function clienteDeConexion(?int $conexionId, string $queSeImporta = 'Esta cuenta'): TiktokApiClient
    {
        $credencial = $this->credencial($conexionId, $queSeImporta);

        return new TiktokApiClient($credencial['token']);
    }

    /**
     * Anunciantes autorizados en una conexión. Si no se guardaron, se le
     * preguntan a TikTok.
     *
     * @return list<string>
     * @throws TiktokApiException
     */
    public function anunciantesAutorizados(int $conexionId): array
    {
        $credencial = $this->credencial($conexionId, 'Esta conexión');
        if ($credencial['anunciantes'] !== []) {
            return $credencial['anunciantes'];
        }
        $api = new TiktokApiClient($credencial['token']);

        return array_values(array_filter(array_column($api->anunciantes($this->oauth->appId(), $this->oauth->appSecret()), 'advertiser_id')));
    }

    public function oauth(): TiktokOAuthService
    {
        return $this->oauth;
    }

    /**
     * @return array{token: string, anunciantes: list<string>}
     * @throws TiktokApiException
     */
    private function credencial(?int $conexionId, string $queSeImporta): array
    {
        $this->migrarLegado();
        $json = $conexionId !== null ? $this->conexiones->credencial(self::PLATAFORMA, $conexionId) : null;
        $datos = $json !== null ? json_decode($json, true) : null;
        if (!is_array($datos) || !is_string($datos['token'] ?? null) || $datos['token'] === '') {
            throw new TiktokApiException(
                "{$queSeImporta} ya no tiene una conexión de TikTok con acceso. "
                . 'Conectá un usuario de TikTok for Business que tenga acceso y volvé a sincronizar.'
            );
        }

        return [
            'token' => $datos['token'],
            'anunciantes' => array_values(array_map('strval', (array) ($datos['anunciantes'] ?? []))),
        ];
    }

    /**
     * Identifica al usuario de TikTok for Business del token (para no duplicar la
     * conexión si se vuelve a autorizar). Si TikTok no lo informa, se usa el
     * conjunto de anunciantes autorizados.
     *
     * @param list<string> $advertiserIds
     * @return array{0: string, 1: string} [cuenta externa, nombre]
     */
    private function identificar(string $accessToken, array $advertiserIds): array
    {
        try {
            $u = (new TiktokApiClient($accessToken))->usuario();
            $id = (string) ($u['core_user_id'] ?? '');
            if ($id !== '') {
                $nombre = (string) ($u['display_name'] ?? '');
                $email = (string) ($u['email'] ?? '');

                return [$id, $nombre !== '' ? $nombre . ($email !== '' ? " ({$email})" : '') : ($email !== '' ? $email : 'Usuario de TikTok')];
            }
        } catch (TiktokApiException) {
            // Sin permiso de lectura del usuario: se identifica por sus anunciantes.
        }
        $ids = $advertiserIds;
        sort($ids);
        $n = count($ids);

        return [
            'anunciantes-' . substr(sha1(implode(',', $ids)), 0, 16),
            'Conexión de TikTok (' . $n . ' cuenta' . ($n === 1 ? '' : 's') . ')',
        ];
    }

    /**
     * Pasa el token único de antes (configuracion) a la tabla de conexiones, sin
     * reconectar: las cuentas de TikTok Ads existentes quedan con esa conexión.
     */
    private function migrarLegado(): void
    {
        $token = $this->config->get(self::LEGADO_TOKEN);
        if ($token === null) {
            return;
        }
        $ids = json_decode((string) $this->config->get(self::LEGADO_ANUNCIANTES), true);
        $ids = is_array($ids) ? array_values(array_map('strval', $ids)) : [];

        $id = $this->guardarConexion($token, $ids, null);
        $this->conexiones->adoptarSinConexion($id, 'tiktok_cuentas');
        $this->config->delete(self::LEGADO_TOKEN);
        $this->config->delete(self::LEGADO_ANUNCIANTES);
    }
}
