<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Tiktok;

use GuzzleHttp\Client;

/**
 * Flujo OAuth "Conectar con TikTok" (TikTok for Business / Marketing API).
 *
 * Requiere una app de desarrollador aprobada en business-api.tiktok.com con
 * permisos de lectura de anuncios y reportes, y el redirect URI registrado.
 * El `auth_code` del callback se canjea por un access token de larga duración
 * (no vence mientras el anunciante no revoque el acceso).
 */
final class TiktokOAuthService
{
    private const AUTH_URI = 'https://business-api.tiktok.com/portal/auth';
    private const TOKEN_URI = 'https://business-api.tiktok.com/open_api/v1.3/oauth2/access_token/';

    public function __construct(
        private readonly string $appId,
        private readonly string $appSecret,
        private readonly string $appUrl,
    ) {
    }

    public function configurado(): bool
    {
        return $this->appId !== '' && $this->appSecret !== '';
    }

    public function appId(): string
    {
        return $this->appId;
    }

    public function appSecret(): string
    {
        return $this->appSecret;
    }

    /** URI de retorno; debe coincidir EXACTO con el registrado en la app de TikTok. */
    public function redirectUri(): string
    {
        return rtrim($this->appUrl, '/') . '/admin/tiktok/oauth/callback';
    }

    public function urlAutorizacion(string $state): string
    {
        return self::AUTH_URI . '?' . http_build_query([
            'app_id' => $this->appId,
            'state' => $state,
            'redirect_uri' => $this->redirectUri(),
        ]);
    }

    /**
     * Canjea el `auth_code` del callback por el access token y los anunciantes autorizados.
     *
     * @return array{access_token: string, advertiser_ids: list<string>}
     * @throws TiktokApiException
     */
    public function intercambiarCodigo(string $authCode): array
    {
        $http = new Client(['timeout' => 30, 'http_errors' => false]);
        $resp = $http->post(self::TOKEN_URI, ['json' => [
            'app_id' => $this->appId,
            'secret' => $this->appSecret,
            'auth_code' => $authCode,
        ]]);
        $json = json_decode((string) $resp->getBody(), true);
        $json = is_array($json) ? $json : [];
        $token = $json['data']['access_token'] ?? null;

        if ((int) ($json['code'] ?? -1) !== 0 || !is_string($token) || $token === '') {
            throw new TiktokApiException(
                (string) ($json['message'] ?? 'Respuesta inesperada de TikTok al pedir el token.'),
                httpStatus: $resp->getStatusCode(),
                tiktokCode: isset($json['code']) ? (int) $json['code'] : null,
            );
        }

        return [
            'access_token' => $token,
            'advertiser_ids' => array_values(array_map('strval', (array) ($json['data']['advertiser_ids'] ?? []))),
        ];
    }
}
