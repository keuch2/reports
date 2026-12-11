<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Meta;

use MisterCo\Reports\Repositories\ConexionRepository;
use MisterCo\Reports\Repositories\ConfiguracionRepository;

/**
 * Conexiones con Meta (varias: cada usuario de Facebook conectado por OAuth o
 * cada token de System User es una fila de `conexiones`, con su token cifrado)
 * y el MetaApiClient de cada una. Cada cuenta publicitaria y página de Facebook
 * se accede con la conexión que la sincronizó.
 */
final class MetaTokenService
{
    public const PLATAFORMA = 'meta';

    /** Token único de antes de las conexiones múltiples (se migra solo). */
    private const LEGADO_TOKEN = 'meta.system_user_token';
    private const LEGADO_VENCIMIENTO = 'meta.token_expira_en';

    public function __construct(
        private readonly ConexionRepository $conexiones,
        private readonly ConfiguracionRepository $config,
        private readonly string $apiVersion,
    ) {
    }

    public function tieneToken(): bool
    {
        return $this->conexiones() !== [];
    }

    /** @return list<array<string, mixed>> Conexiones con Meta (sin el token). */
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
     * Guarda (o renueva, si ese usuario ya estaba conectado) la conexión de un
     * token y devuelve su id. El usuario se identifica con /me.
     *
     * @throws MetaApiException si el token no es válido
     */
    public function guardarConexion(string $token, int $usuarioId, ?\DateTimeImmutable $expiraEn = null): int
    {
        $me = $this->clienteCon($token)->get('me', ['fields' => 'id,name']);
        $id = (string) ($me['id'] ?? '');
        if ($id === '') {
            throw new MetaApiException('Meta no devolvió el usuario del token.');
        }

        return $this->conexiones->guardar(
            self::PLATAFORMA, $id, (string) ($me['name'] ?? 'Usuario de Meta'), $token, $usuarioId, null, $expiraEn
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
     * Cliente de la conexión con la que se accede a una cuenta o página.
     *
     * @param string|null $apiVersion Versión de Graph API; null = la configurada (META_API_VERSION).
     * @throws MetaApiException
     */
    public function clienteDeConexion(?int $conexionId, string $queSeImporta = 'Esta cuenta', ?string $apiVersion = null): MetaApiClient
    {
        $this->migrarLegado();
        $token = $conexionId !== null ? $this->conexiones->credencial(self::PLATAFORMA, $conexionId) : null;
        if ($token === null) {
            throw new MetaApiException(
                "{$queSeImporta} ya no tiene una conexión de Meta con acceso. "
                . 'Conectá un usuario de Facebook que tenga acceso y volvé a sincronizar.'
            );
        }

        return $this->clienteCon($token, $apiVersion);
    }

    /**
     * Construye un cliente con un token arbitrario (para validar antes de
     * guardar, o con el token de una página).
     */
    public function clienteCon(string $token, ?string $apiVersion = null): MetaApiClient
    {
        return new MetaApiClient($token, $apiVersion ?? $this->apiVersion);
    }

    /**
     * Pasa el token único de antes (configuracion) a la tabla de conexiones, sin
     * reconectar: las cuentas publicitarias y páginas existentes quedan con esa
     * conexión. Si Meta no responde (token vencido) se guarda igual, con un
     * nombre genérico, para que se vea y se pueda reconectar o desconectar.
     */
    private function migrarLegado(): void
    {
        $token = $this->config->get(self::LEGADO_TOKEN);
        if ($token === null) {
            return;
        }
        $vence = $this->config->get(self::LEGADO_VENCIMIENTO);
        $expiraEn = $vence !== null ? (\DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $vence) ?: null) : null;

        try {
            $me = $this->clienteCon($token)->get('me', ['fields' => 'id,name']);
        } catch (MetaApiException) {
            $me = [];
        }
        $id = $this->conexiones->guardar(
            self::PLATAFORMA,
            (string) ($me['id'] ?? 'conexion-original'),
            (string) ($me['name'] ?? 'Conexión de Meta'),
            $token,
            null,
            null,
            $expiraEn,
        );
        $this->conexiones->adoptarSinConexion($id, 'cuentas_publicitarias');
        $this->conexiones->adoptarSinConexion($id, 'meta_paginas');
        $this->config->delete(self::LEGADO_TOKEN);
        $this->config->delete(self::LEGADO_VENCIMIENTO);
    }
}
