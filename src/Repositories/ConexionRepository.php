<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;
use MisterCo\Reports\Core\Encryptor;

/**
 * Cuentas conectadas a cada plataforma (Google, Meta y TikTok): una
 * fila por cuenta, con su credencial cifrada (Core\Encryptor). Reemplaza al
 * token único por plataforma que vivía en `configuracion`.
 */
final class ConexionRepository
{
    public function __construct(
        private readonly Database $db,
        private readonly Encryptor $encryptor,
    ) {
    }

    /** @return list<array<string, mixed>> Sin la credencial. */
    public function listar(string $plataforma): array
    {
        return $this->db->select(
            'SELECT id, plataforma, cuenta_externa, nombre, alcances, expira_en, creado_en, ultima_sincronizacion_en
               FROM conexiones WHERE plataforma = :p ORDER BY nombre',
            ['p' => $plataforma]
        );
    }

    /** @return array<string, mixed>|null Sin la credencial. */
    public function buscar(string $plataforma, int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT id, plataforma, cuenta_externa, nombre, alcances, expira_en, creado_en, ultima_sincronizacion_en
               FROM conexiones WHERE plataforma = :p AND id = :id',
            ['p' => $plataforma, 'id' => $id]
        );
    }

    /**
     * Guarda la conexión de una cuenta: si ya estaba conectada (misma cuenta
     * externa), le actualiza la credencial. Devuelve su id.
     */
    public function guardar(
        string $plataforma,
        string $cuentaExterna,
        string $nombre,
        string $credencial,
        ?int $usuarioId,
        ?string $alcances = null,
        ?\DateTimeImmutable $expiraEn = null,
    ): int {
        $this->db->execute(
            'INSERT INTO conexiones (plataforma, cuenta_externa, nombre, credencial_cifrada, alcances, expira_en, creado_por_usuario_id)
                  VALUES (:p, :c, :n, :cr, :a, :x, :u)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), credencial_cifrada = VALUES(credencial_cifrada),
                                          alcances = VALUES(alcances), expira_en = VALUES(expira_en)',
            [
                'p' => $plataforma, 'c' => $cuentaExterna, 'n' => $nombre, 'cr' => $this->encryptor->encrypt($credencial),
                'a' => $alcances, 'x' => $expiraEn?->format('Y-m-d H:i:s'), 'u' => $usuarioId,
            ]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM conexiones WHERE plataforma = :p AND cuenta_externa = :c',
            ['p' => $plataforma, 'c' => $cuentaExterna]
        );

        return (int) ($row['id'] ?? 0);
    }

    public function credencial(string $plataforma, int $id): ?string
    {
        $row = $this->db->selectOne(
            'SELECT credencial_cifrada FROM conexiones WHERE plataforma = :p AND id = :id',
            ['p' => $plataforma, 'id' => $id]
        );

        return $row === null ? null : $this->encryptor->decrypt((string) $row['credencial_cifrada']);
    }

    public function marcarSincronizada(int $id): void
    {
        $this->db->execute('UPDATE conexiones SET ultima_sincronizacion_en = NOW() WHERE id = :id', ['id' => $id]);
    }

    /**
     * Asocia a una conexión las cuentas/páginas que no tienen ninguna (las que
     * existían antes de las conexiones múltiples).
     */
    public function adoptarSinConexion(int $conexionId, string $tabla): void
    {
        $tablas = ['cuentas_publicitarias', 'meta_paginas', 'tiktok_cuentas', 'ga4_propiedades', 'google_ads_cuentas'];
        if (!in_array($tabla, $tablas, true)) {
            throw new \InvalidArgumentException("Tabla {$tabla} sin conexión.");
        }
        $this->db->execute("UPDATE {$tabla} SET conexion_id = :id WHERE conexion_id IS NULL", ['id' => $conexionId]);
    }

    /**
     * Días que faltan para que venza el acceso de una conexión; null si no vence.
     * Negativo = vencido.
     *
     * @param array<string, mixed> $conexion
     */
    public static function diasHastaVencimiento(array $conexion): ?int
    {
        if (empty($conexion['expira_en'])) {
            return null;
        }

        return (int) floor((strtotime((string) $conexion['expira_en']) - time()) / 86400);
    }

    /** Las propiedades y cuentas de esa conexión quedan sin conexión (FK ON DELETE SET NULL). */
    public function eliminar(string $plataforma, int $id): void
    {
        $this->db->execute('DELETE FROM conexiones WHERE plataforma = :p AND id = :id', ['p' => $plataforma, 'id' => $id]);
    }

    /**
     * Pasa la conexión Google única de antes (configuracion: google.refresh_token
     * y google.cuenta_email) a esta tabla, sin reconectar: la credencial ya está
     * cifrada con la misma APP_KEY y se copia tal cual. Las propiedades GA4 y
     * cuentas de Google Ads existentes quedan asociadas a ella. Idempotente.
     */
    public function importarLegadoGoogle(): void
    {
        $token = $this->db->selectOne("SELECT valor_cifrado FROM configuracion WHERE clave = 'google.refresh_token'");
        if ($token === null) {
            return;
        }
        $emailFila = $this->db->selectOne("SELECT valor_cifrado FROM configuracion WHERE clave = 'google.cuenta_email'");
        $email = $emailFila !== null ? $this->encryptor->decrypt((string) $emailFila['valor_cifrado']) : '';

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "INSERT INTO conexiones (plataforma, cuenta_externa, nombre, credencial_cifrada)
                      VALUES ('google', :c, :n, :cr)
                      ON DUPLICATE KEY UPDATE credencial_cifrada = VALUES(credencial_cifrada)",
                ['c' => $email !== '' ? $email : 'cuenta-original', 'n' => $email !== '' ? $email : 'Cuenta de Google', 'cr' => (string) $token['valor_cifrado']]
            );
            $id = (int) ($this->db->selectOne(
                "SELECT id FROM conexiones WHERE plataforma = 'google' AND cuenta_externa = :c",
                ['c' => $email !== '' ? $email : 'cuenta-original']
            )['id'] ?? 0);
            $this->db->execute('UPDATE ga4_propiedades SET conexion_id = :id WHERE conexion_id IS NULL', ['id' => $id]);
            $this->db->execute('UPDATE google_ads_cuentas SET conexion_id = :id WHERE conexion_id IS NULL', ['id' => $id]);
            $this->db->execute("DELETE FROM configuracion WHERE clave IN ('google.refresh_token', 'google.cuenta_email')");
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
