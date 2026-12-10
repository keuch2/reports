<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

/**
 * Caché de respuestas de APIs externas (GA4, Search Console) para no repetir
 * las mismas consultas en cada carga del informe ni en su PDF.
 */
final class CacheApiRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Devuelve lo guardado para la consulta o la ejecuta y lo guarda.
     *
     * @template T
     * @param array<string, mixed> $consulta Todo lo que define la respuesta (fuente, id, rango, cuerpo).
     * @param callable(): T $obtener
     * @return T
     */
    public function recordar(string $fuente, array $consulta, int $segundos, callable $obtener): mixed
    {
        $clave = self::clave($fuente, $consulta);
        $fila = $this->db->selectOne(
            'SELECT datos FROM cache_api WHERE clave = :c AND expira_en > NOW()',
            ['c' => $clave]
        );
        if ($fila !== null) {
            return json_decode((string) $fila['datos'], true);
        }

        $datos = $obtener();
        $this->db->execute(
            'INSERT INTO cache_api (clave, fuente, datos, expira_en)
                  VALUES (:c, :f, :d, DATE_ADD(NOW(), INTERVAL :s SECOND))
                  ON DUPLICATE KEY UPDATE datos = VALUES(datos), creado_en = NOW(), expira_en = VALUES(expira_en)',
            ['c' => $clave, 'f' => $fuente, 'd' => json_encode($datos, JSON_UNESCAPED_UNICODE), 's' => $segundos]
        );
        // De paso se limpia lo vencido, para que la tabla no crezca sin fin.
        if (random_int(1, 50) === 1) {
            $this->db->execute('DELETE FROM cache_api WHERE expira_en < NOW()');
        }

        return $datos;
    }

    public function tiene(string $fuente, array $consulta): bool
    {
        return $this->db->selectOne(
            'SELECT 1 AS si FROM cache_api WHERE clave = :c AND expira_en > NOW()',
            ['c' => self::clave($fuente, $consulta)]
        ) !== null;
    }

    public function guardar(string $fuente, array $consulta, int $segundos, mixed $datos): void
    {
        $this->db->execute(
            'INSERT INTO cache_api (clave, fuente, datos, expira_en)
                  VALUES (:c, :f, :d, DATE_ADD(NOW(), INTERVAL :s SECOND))
                  ON DUPLICATE KEY UPDATE datos = VALUES(datos), creado_en = NOW(), expira_en = VALUES(expira_en)',
            ['c' => self::clave($fuente, $consulta), 'f' => $fuente, 'd' => json_encode($datos, JSON_UNESCAPED_UNICODE), 's' => $segundos]
        );
    }

    private static function clave(string $fuente, array $consulta): string
    {
        return sha1($fuente . '|' . json_encode($consulta));
    }

    /** Borra el caché de una fuente y un id (botón "Actualizar datos"). */
    public function olvidarPrefijo(string $fuente): void
    {
        $this->db->execute('DELETE FROM cache_api WHERE fuente = :f', ['f' => $fuente]);
    }
}
