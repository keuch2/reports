<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Tiktok;

use MisterCo\Reports\Repositories\ConfiguracionRepository;

/**
 * Guarda el access token de TikTok (cifrado en `configuracion`) y construye el
 * TiktokApiClient. A diferencia de Google, TikTok entrega un token de larga
 * duración: no hay refresh.
 */
final class TiktokTokenService
{
    private const CLAVE_TOKEN = 'tiktok.access_token';
    private const CLAVE_ANUNCIANTES = 'tiktok.advertiser_ids';

    public function __construct(
        private readonly ConfiguracionRepository $config,
        private readonly TiktokOAuthService $oauth,
    ) {
    }

    public function tieneToken(): bool
    {
        return $this->config->get(self::CLAVE_TOKEN) !== null;
    }

    /** @return list<string> Anunciantes autorizados en la última conexión. */
    public function anunciantesAutorizados(): array
    {
        $json = json_decode((string) $this->config->get(self::CLAVE_ANUNCIANTES), true);

        return is_array($json) ? array_values(array_map('strval', $json)) : [];
    }

    /** @param list<string> $advertiserIds */
    public function guardarToken(string $accessToken, array $advertiserIds, int $usuarioId): void
    {
        $this->config->set(self::CLAVE_TOKEN, $accessToken, $usuarioId);
        $this->config->set(self::CLAVE_ANUNCIANTES, (string) json_encode(array_values($advertiserIds)), $usuarioId);
    }

    public function borrarToken(): void
    {
        $this->config->delete(self::CLAVE_TOKEN);
        $this->config->delete(self::CLAVE_ANUNCIANTES);
    }

    /** @throws TiktokApiException */
    public function cliente(): TiktokApiClient
    {
        $token = $this->config->get(self::CLAVE_TOKEN);
        if ($token === null) {
            throw new TiktokApiException('No hay una cuenta de TikTok conectada. Conectala primero.');
        }

        return new TiktokApiClient($token);
    }

    public function oauth(): TiktokOAuthService
    {
        return $this->oauth;
    }
}
