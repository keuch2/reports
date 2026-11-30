<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

final class ImportacionTiktokRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function crear(int $cuentaId, int $usuarioId, string $rangoInicio, string $rangoFin): int
    {
        $this->db->execute(
            'INSERT INTO importaciones_tiktok (cuenta_id, usuario_id, rango_inicio, rango_fin)
                  VALUES (:c, :u, :ri, :rf)',
            ['c' => $cuentaId, 'u' => $usuarioId, 'ri' => $rangoInicio, 'rf' => $rangoFin]
        );

        return $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null Con `avisos` decodificado. */
    public function buscar(int $id): ?array
    {
        $row = $this->db->selectOne(
            'SELECT id, cuenta_id, usuario_id, rango_inicio, rango_fin, estado,
                    entidades_afectadas, filas_afectadas, avisos
               FROM importaciones_tiktok WHERE id = :id',
            ['id' => $id]
        );
        if ($row === null) {
            return null;
        }
        $avisos = json_decode((string) ($row['avisos'] ?? ''), true);
        $row['avisos'] = is_array($avisos) ? array_values(array_map('strval', $avisos)) : [];

        return $row;
    }

    public function registrarEstructura(int $id, int $entidades): void
    {
        $this->db->execute(
            'UPDATE importaciones_tiktok SET entidades_afectadas = :e WHERE id = :id',
            ['e' => $entidades, 'id' => $id]
        );
    }

    /** @param list<string> $avisos */
    public function sumarTramo(int $id, int $filas, array $avisos): void
    {
        $this->db->execute(
            'UPDATE importaciones_tiktok SET filas_afectadas = filas_afectadas + :f, avisos = :a WHERE id = :id',
            ['f' => $filas, 'a' => $avisos === [] ? null : json_encode(array_values($avisos), JSON_UNESCAPED_UNICODE), 'id' => $id]
        );
    }

    public function marcarCompletada(int $id): void
    {
        $this->db->execute(
            'UPDATE importaciones_tiktok SET estado = \'completada\', finalizado_en = NOW() WHERE id = :id',
            ['id' => $id]
        );
    }

    public function marcarFallida(int $id, string $error): void
    {
        $this->db->execute(
            'UPDATE importaciones_tiktok SET estado = \'fallida\', finalizado_en = NOW(), error_mensaje = :e WHERE id = :id',
            ['e' => mb_substr($error, 0, 5000), 'id' => $id]
        );
    }

    /** @return list<array<string, mixed>> */
    public function recientes(int $limit = 15): array
    {
        return $this->db->select(
            'SELECT i.id, i.rango_inicio, i.rango_fin, i.estado, i.iniciado_en,
                    i.entidades_afectadas, i.filas_afectadas, i.error_mensaje, i.avisos,
                    c.nombre AS cuenta_nombre
               FROM importaciones_tiktok i
               JOIN tiktok_cuentas c ON c.id = i.cuenta_id
           ORDER BY i.iniciado_en DESC, i.id DESC
              LIMIT ' . (int) $limit
        );
    }
}
