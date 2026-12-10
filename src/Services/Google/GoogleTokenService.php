<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Google;

use MisterCo\Reports\Repositories\ConexionRepository;

/**
 * Cuentas de Google conectadas (varias: cada una con su refresh token cifrado
 * en `conexiones`) y el GoogleApiClient de cada una, con un access token
 * fresco bajo demanda. Analytics y Google Ads comparten la misma conexión.
 */
final class GoogleTokenService
{
    public const PLATAFORMA = 'google';

    public function __construct(
        private readonly ConexionRepository $conexiones,
        private readonly GoogleOAuthService $oauth,
        private readonly string $developerToken,
        private readonly string $adsApiVersion,
    ) {
    }

    public function tieneToken(): bool
    {
        return $this->conexiones() !== [];
    }

    /** @return list<array<string, mixed>> Cuentas de Google conectadas. */
    public function conexiones(): array
    {
        // La conexión única de antes pasa sola a la tabla de conexiones.
        $this->conexiones->importarLegadoGoogle();

        return $this->conexiones->listar(self::PLATAFORMA);
    }

    /** @return array<string, mixed>|null */
    public function conexion(int $id): ?array
    {
        return $this->conexiones->buscar(self::PLATAFORMA, $id);
    }

    /** Google Ads exige además un developer token aprobado (GOOGLE_ADS_DEVELOPER_TOKEN). */
    public function adsDisponible(): bool
    {
        return $this->developerToken !== '';
    }

    /** Guarda (o renueva, si ya estaba) la conexión de una cuenta de Google y devuelve su id. */
    public function guardarConexion(string $refreshToken, ?string $email, int $usuarioId, ?string $alcances = null): int
    {
        // Sin email (no debería pasar: pedimos el scope email) se distingue por el token.
        $cuenta = $email ?? 'sin-email-' . substr(sha1($refreshToken), 0, 12);

        return $this->conexiones->guardar(self::PLATAFORMA, $cuenta, $email ?? 'Cuenta de Google', $refreshToken, $usuarioId, $alcances);
    }

    /**
     * ¿La conexión otorgó acceso a Search Console? Las conectadas antes de
     * pedir ese permiso (alcances vacío) tienen que reconectarse.
     *
     * @param array<string, mixed> $conexion
     */
    public static function tieneSearchConsole(array $conexion): bool
    {
        return str_contains((string) ($conexion['alcances'] ?? ''), GoogleOAuthService::ALCANCE_SEARCH_CONSOLE);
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
     * Cliente de la conexión con la que se accede a una propiedad o cuenta.
     *
     * @throws GoogleApiException
     */
    public function clienteDeConexion(?int $conexionId, string $queSeImporta = 'Esta cuenta'): GoogleApiClient
    {
        $refresh = $conexionId !== null ? $this->conexiones->credencial(self::PLATAFORMA, $conexionId) : null;
        if ($refresh === null) {
            throw new GoogleApiException(
                "{$queSeImporta} ya no tiene una cuenta de Google conectada con acceso. "
                . 'Conectá una cuenta que tenga acceso y volvé a sincronizar.'
            );
        }

        return $this->clienteCon($refresh);
    }

    /** Cliente con un refresh token arbitrario (para validar antes de guardar). */
    public function clienteCon(string $refreshToken): GoogleApiClient
    {
        $token = $this->oauth->accessToken($refreshToken);

        return new GoogleApiClient($token['token'], $this->developerToken, $this->adsApiVersion);
    }
}
