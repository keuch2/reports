<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

/**
 * Historial de reportes combinados ("Armar reporte"). Un registro por
 * combinación cliente + período + selección (huella): volver a armarlo
 * actualiza la fecha, quién lo generó y el resumen, sin duplicar.
 */
final class ReporteCombinadoRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Huella de la combinación: la selección se normaliza (fuentes e ids ordenados). */
    public static function huella(string $desde, string $hasta, array $seleccion, ?int $plantillaId = null): string
    {
        ksort($seleccion);
        $seleccion = array_map(static function (array $ids): array {
            sort($ids);

            return $ids;
        }, $seleccion);

        return sha1($desde . '|' . $hasta . '|' . json_encode($seleccion) . '|' . (int) $plantillaId);
    }

    /**
     * Guarda (o actualiza) el reporte y devuelve su id.
     *
     * @param array<string, list<int>> $seleccion
     * @param list<array<string, mixed>> $resumen
     */
    public function guardar(int $clienteId, int $usuarioId, string $nombre, string $desde, string $hasta, array $seleccion, ?int $plantillaId, array $resumen): int
    {
        $huella = self::huella($desde, $hasta, $seleccion, $plantillaId);
        $this->db->execute(
            'INSERT INTO reportes_combinados
                (cliente_id, huella, nombre, rango_inicio, rango_fin, seleccion, plantilla_id, resumen, creado_por_usuario_id, actualizado_por_usuario_id)
             VALUES (:c, :h, :n, :d, :ha, :s, :p, :r, :u, :u2)
             ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), resumen = VALUES(resumen),
                                     actualizado_por_usuario_id = VALUES(actualizado_por_usuario_id),
                                     actualizado_en = NOW(), veces = veces + 1',
            [
                'c' => $clienteId, 'h' => $huella, 'n' => mb_substr($nombre, 0, 200), 'd' => $desde, 'ha' => $hasta,
                's' => json_encode($seleccion), 'p' => $plantillaId, 'r' => json_encode($resumen, JSON_UNESCAPED_UNICODE), 'u' => $usuarioId, 'u2' => $usuarioId,
            ]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM reportes_combinados WHERE cliente_id = :c AND huella = :h',
            ['c' => $clienteId, 'h' => $huella]
        );

        return (int) ($row['id'] ?? 0);
    }

    public function registrarPdf(int $id, string $ruta, int $tamanio): void
    {
        $this->db->execute(
            'UPDATE reportes_combinados SET pdf_ruta = :r, pdf_tamanio = :t, pdf_generado_en = NOW() WHERE id = :id',
            ['r' => $ruta, 't' => $tamanio, 'id' => $id]
        );
    }

    /** @return array<string, mixed>|null Solo si es del cliente. */
    public function buscar(int $clienteId, int $id): ?array
    {
        $row = $this->db->selectOne(
            'SELECT * FROM reportes_combinados WHERE id = :id AND cliente_id = :c',
            ['id' => $id, 'c' => $clienteId]
        );

        return $row === null ? null : self::decodificar($row);
    }

    /** @return list<array<string, mixed>> Más reciente primero, con el nombre de quién lo generó. */
    public function recientes(int $clienteId, int $limite = 30): array
    {
        $rows = $this->db->select(
            'SELECT r.*, u.nombre_completo AS actualizado_por, pl.nombre AS plantilla_nombre
               FROM reportes_combinados r
               JOIN usuarios u ON u.id = r.actualizado_por_usuario_id
          LEFT JOIN reportes_pdf_plantillas pl ON pl.id = r.plantilla_id
              WHERE r.cliente_id = :c
           ORDER BY r.actualizado_en DESC, r.id DESC
              LIMIT ' . (int) $limite,
            ['c' => $clienteId]
        );

        return array_map(self::decodificar(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decodificar(array $row): array
    {
        foreach (['seleccion', 'resumen'] as $campo) {
            $valor = json_decode((string) ($row[$campo] ?? ''), true);
            $row[$campo] = is_array($valor) ? $valor : [];
        }

        return $row;
    }
}
