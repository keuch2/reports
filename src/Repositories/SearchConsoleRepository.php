<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

/**
 * Sitios de Search Console (los encuentra cada cuenta de Google conectada) y
 * su asignación a clientes, como las propiedades de GA4.
 */
final class SearchConsoleRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listarSitios(): array
    {
        return $this->db->select(
            'SELECT s.id, s.site_url, s.permiso, s.conexion_id, s.terminos_marca, s.ultima_sincronizacion_en,
                    cx.nombre AS conexion_nombre
               FROM search_console_sitios s
          LEFT JOIN conexiones cx ON cx.id = s.conexion_id
           ORDER BY s.site_url'
        );
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM search_console_sitios WHERE id = :id', ['id' => $id]);
    }

    /** La conexión que lo sincroniza pasa a ser la que se usa para consultarlo. */
    public function upsertSitio(string $siteUrl, ?string $permiso, int $conexionId): void
    {
        $this->db->execute(
            'INSERT INTO search_console_sitios (site_url, permiso, conexion_id, ultima_sincronizacion_en)
                  VALUES (:u, :p, :c, NOW())
                  ON DUPLICATE KEY UPDATE permiso = VALUES(permiso), conexion_id = VALUES(conexion_id),
                                          ultima_sincronizacion_en = NOW()',
            ['u' => $siteUrl, 'p' => $permiso, 'c' => $conexionId]
        );
    }

    public function guardarTerminosMarca(int $id, string $terminos): void
    {
        $this->db->execute(
            'UPDATE search_console_sitios SET terminos_marca = :t WHERE id = :id',
            ['t' => $terminos === '' ? null : mb_substr($terminos, 0, 1000), 'id' => $id]
        );
    }

    /** @return list<int> */
    public function idsAsignados(int $clienteId): array
    {
        return array_map(static fn ($r) => (int) $r['sitio_id'], $this->db->select(
            'SELECT sitio_id FROM permisos_cliente_search_console WHERE cliente_id = :c',
            ['c' => $clienteId]
        ));
    }

    /** @param list<int> $ids */
    public function reemplazarAsignados(int $clienteId, array $ids): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->execute('DELETE FROM permisos_cliente_search_console WHERE cliente_id = :c', ['c' => $clienteId]);
            foreach ($ids as $id) {
                $this->db->execute(
                    'INSERT INTO permisos_cliente_search_console (cliente_id, sitio_id) VALUES (:c, :s)',
                    ['c' => $clienteId, 's' => $id]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> */
    public function sitiosDelCliente(int $clienteId): array
    {
        return $this->db->select(
            'SELECT s.id, s.site_url, s.conexion_id, s.terminos_marca
               FROM permisos_cliente_search_console p
               JOIN search_console_sitios s ON s.id = p.sitio_id
              WHERE p.cliente_id = :c
           ORDER BY s.site_url',
            ['c' => $clienteId]
        );
    }
}
