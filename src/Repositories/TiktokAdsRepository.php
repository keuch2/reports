<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

/**
 * Cuentas, campañas, grupos de anuncios, anuncios y métricas diarias de TikTok
 * Ads, más la asignación de campañas a clientes, los anuncios ocultos y las
 * consultas agregadas del dashboard/PDF.
 *
 * Toda consulta de cara al cliente pasa por fromCliente(): solo campañas
 * asignadas y sin los anuncios que el admin ocultó.
 */
final class TiktokAdsRepository
{
    /** Columnas sumables de tiktok_metricas_diarias. */
    private const SUMABLES = [
        'gasto', 'impresiones', 'clicks', 'alcance', 'conversiones', 'reproducciones', 'vistas_2s',
        'vistas_6s', 'vistas_completas', 'me_gusta', 'comentarios', 'compartidos', 'seguidores', 'visitas_perfil',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    // --- Cuentas -------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function listarCuentas(): array
    {
        return $this->db->select(
            'SELECT t.id, t.advertiser_id, t.nombre, t.moneda, t.zona_horaria, t.ultima_sincronizacion_en,
                    t.conexion_id, cx.nombre AS conexion_nombre
               FROM tiktok_cuentas t
          LEFT JOIN conexiones cx ON cx.id = t.conexion_id
           ORDER BY t.nombre'
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarCuenta(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT id, advertiser_id, nombre, moneda, zona_horaria, conexion_id FROM tiktok_cuentas WHERE id = :id',
            ['id' => $id]
        );
    }

    public function upsertCuenta(string $advertiserId, string $nombre, ?string $moneda, ?string $zonaHoraria, ?int $conexionId = null): void
    {
        $this->db->execute(
            'INSERT INTO tiktok_cuentas (advertiser_id, nombre, moneda, zona_horaria, conexion_id)
                  VALUES (:a, :n, :m, :tz, :cx)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), moneda = VALUES(moneda), zona_horaria = VALUES(zona_horaria),
                                          conexion_id = COALESCE(VALUES(conexion_id), conexion_id)',
            ['a' => $advertiserId, 'n' => $nombre, 'm' => $moneda, 'tz' => $zonaHoraria, 'cx' => $conexionId]
        );
    }

    public function marcarSincronizada(int $cuentaId): void
    {
        $this->db->execute('UPDATE tiktok_cuentas SET ultima_sincronizacion_en = NOW() WHERE id = :id', ['id' => $cuentaId]);
    }

    // --- Estructura ----------------------------------------------------------

    public function upsertCampania(int $cuentaId, string $tiktokId, string $nombre, ?string $objetivo, ?string $estado, ?float $presupuesto, ?string $modoPresupuesto): int
    {
        $this->db->execute(
            'INSERT INTO tiktok_campanias (cuenta_id, tiktok_campaign_id, nombre, objetivo, estado, presupuesto, modo_presupuesto)
                  VALUES (:cu, :t, :n, :o, :e, :p, :mp)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), objetivo = VALUES(objetivo), estado = VALUES(estado),
                                          presupuesto = VALUES(presupuesto), modo_presupuesto = VALUES(modo_presupuesto)',
            ['cu' => $cuentaId, 't' => $tiktokId, 'n' => $nombre, 'o' => $objetivo, 'e' => $estado, 'p' => $presupuesto, 'mp' => $modoPresupuesto]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM tiktok_campanias WHERE cuenta_id = :cu AND tiktok_campaign_id = :t',
            ['cu' => $cuentaId, 't' => $tiktokId]
        );

        return (int) ($row['id'] ?? 0);
    }

    public function upsertGrupo(int $campaniaId, string $tiktokId, string $nombre, ?string $estado, ?string $objetivoOptimizacion): int
    {
        $this->db->execute(
            'INSERT INTO tiktok_grupos_anuncios (campania_id, tiktok_adgroup_id, nombre, estado, objetivo_optimizacion)
                  VALUES (:c, :t, :n, :e, :o)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), estado = VALUES(estado),
                                          objetivo_optimizacion = VALUES(objetivo_optimizacion)',
            ['c' => $campaniaId, 't' => $tiktokId, 'n' => $nombre, 'e' => $estado, 'o' => $objetivoOptimizacion]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM tiktok_grupos_anuncios WHERE campania_id = :c AND tiktok_adgroup_id = :t',
            ['c' => $campaniaId, 't' => $tiktokId]
        );

        return (int) ($row['id'] ?? 0);
    }

    public function upsertAnuncio(int $grupoId, string $tiktokId, string $nombre, ?string $estado, ?string $texto, ?string $videoId, ?string $imagenUrl, ?string $urlDestino): int
    {
        $this->db->execute(
            'INSERT INTO tiktok_anuncios (grupo_id, tiktok_ad_id, nombre, estado, texto, video_id, imagen_url, url_destino)
                  VALUES (:g, :t, :n, :e, :tx, :v, :i, :u)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), estado = VALUES(estado), texto = VALUES(texto),
                                          video_id = VALUES(video_id), url_destino = VALUES(url_destino),
                                          imagen_url = COALESCE(VALUES(imagen_url), imagen_url)',
            ['g' => $grupoId, 't' => $tiktokId, 'n' => $nombre, 'e' => $estado, 'tx' => $texto, 'v' => $videoId, 'i' => $imagenUrl, 'u' => $urlDestino]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM tiktok_anuncios WHERE grupo_id = :g AND tiktok_ad_id = :t',
            ['g' => $grupoId, 't' => $tiktokId]
        );

        return (int) ($row['id'] ?? 0);
    }

    public function upsertImagenUrl(int $anuncioId, string $url): void
    {
        $this->db->execute('UPDATE tiktok_anuncios SET imagen_url = :u WHERE id = :id', ['u' => $url, 'id' => $anuncioId]);
    }

    /**
     * Anuncios de la cuenta que ya tienen copia local de su vista previa.
     *
     * @return array<int, true> id interno => true
     */
    public function anunciosConImagenLocal(int $cuentaId): array
    {
        $rows = $this->db->select(
            'SELECT a.id
               FROM tiktok_anuncios a
               JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
               JOIN tiktok_campanias c ON c.id = g.campania_id
              WHERE c.cuenta_id = :cu AND a.imagen_local IS NOT NULL',
            ['cu' => $cuentaId]
        );

        return array_fill_keys(array_map(static fn ($r) => (int) $r['id'], $rows), true);
    }

    public function guardarImagenLocal(int $anuncioId, string $archivo): void
    {
        $this->db->execute('UPDATE tiktok_anuncios SET imagen_local = :a WHERE id = :id', ['a' => $archivo, 'id' => $anuncioId]);
    }

    /**
     * Anuncios de la cuenta: tiktok_ad_id => id interno (para mapear el reporte).
     *
     * @return array<string, int>
     */
    public function mapaAnuncios(int $cuentaId): array
    {
        $rows = $this->db->select(
            'SELECT a.id, a.tiktok_ad_id
               FROM tiktok_anuncios a
               JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
               JOIN tiktok_campanias c ON c.id = g.campania_id
              WHERE c.cuenta_id = :cu',
            ['cu' => $cuentaId]
        );
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(string) $r['tiktok_ad_id']] = (int) $r['id'];
        }

        return $mapa;
    }

    /**
     * Reemplaza las métricas de la cuenta en el rango: TikTok no devuelve los
     * días sin actividad, así que borrar antes evita que queden valores viejos.
     * Re-importar el mismo rango no duplica filas.
     *
     * @param list<array<string, int|float|string>> $filas anuncio_id, fecha y las columnas de SUMABLES.
     */
    public function reemplazarMetricas(int $cuentaId, string $desde, string $hasta, array $filas): void
    {
        $columnas = implode(', ', self::SUMABLES);
        $marcadores = implode(', ', array_map(static fn (string $c) => ':' . $c, self::SUMABLES));

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                'DELETE m FROM tiktok_metricas_diarias m
                   JOIN tiktok_anuncios a ON a.id = m.anuncio_id
                   JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
                   JOIN tiktok_campanias c ON c.id = g.campania_id
                  WHERE c.cuenta_id = :cu AND m.fecha BETWEEN :d AND :h',
                ['cu' => $cuentaId, 'd' => $desde, 'h' => $hasta]
            );
            foreach ($filas as $f) {
                $params = ['anuncio_id' => $f['anuncio_id'], 'fecha' => $f['fecha']];
                foreach (self::SUMABLES as $c) {
                    $params[$c] = $f[$c] ?? 0;
                }
                $this->db->execute(
                    "INSERT INTO tiktok_metricas_diarias (anuncio_id, fecha, {$columnas})
                     VALUES (:anuncio_id, :fecha, {$marcadores})",
                    $params
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // --- Asignación (admin) ----------------------------------------------------

    /**
     * Gasto y conversiones importados por campaña en un rango, solo las que
     * generaron gasto. Sirve para filtrar la asignación de campañas por fecha.
     *
     * @return array<int, array{gasto: float, resultados: float}>
     */
    public function actividadCampanias(string $desde, string $hasta): array
    {
        $rows = $this->db->select(
            'SELECT g.campania_id, SUM(m.gasto) AS gasto, SUM(m.conversiones) AS resultados
               FROM tiktok_metricas_diarias m
               JOIN tiktok_anuncios a ON a.id = m.anuncio_id
               JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
              WHERE m.fecha BETWEEN :d AND :h
           GROUP BY g.campania_id
             HAVING SUM(m.gasto) > 0',
            ['d' => $desde, 'h' => $hasta]
        );
        $actividad = [];
        foreach ($rows as $r) {
            $actividad[(int) $r['campania_id']] = ['gasto' => (float) $r['gasto'], 'resultados' => (float) $r['resultados']];
        }

        return $actividad;
    }

    /** @return list<array<string, mixed>> Campañas de una cuenta (para asignar a clientes). */
    public function campaniasDeCuenta(int $cuentaId): array
    {
        return $this->db->select(
            'SELECT id, tiktok_campaign_id, nombre, objetivo, estado
               FROM tiktok_campanias WHERE cuenta_id = :cu ORDER BY nombre',
            ['cu' => $cuentaId]
        );
    }

    /** @return list<int> */
    public function idsAsignadas(int $clienteId): array
    {
        $rows = $this->db->select(
            'SELECT campania_id FROM permisos_cliente_tiktok_campania WHERE cliente_id = :c',
            ['c' => $clienteId]
        );

        return array_map(static fn ($r) => (int) $r['campania_id'], $rows);
    }

    /** @param list<int> $campaniasIds */
    public function reemplazarAsignadas(int $clienteId, array $campaniasIds): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->execute('DELETE FROM permisos_cliente_tiktok_campania WHERE cliente_id = :c', ['c' => $clienteId]);
            foreach ($campaniasIds as $id) {
                $this->db->execute(
                    'INSERT INTO permisos_cliente_tiktok_campania (cliente_id, campania_id) VALUES (:c, :ca)',
                    ['c' => $clienteId, 'ca' => $id]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> Campañas asignadas al cliente. */
    public function campaniasDelCliente(int $clienteId): array
    {
        return $this->db->select(
            'SELECT c.id, c.nombre AS campania, c.objetivo, c.estado,
                    cu.id AS cuenta_id, cu.nombre AS cuenta_nombre, cu.moneda
               FROM permisos_cliente_tiktok_campania p
               JOIN tiktok_campanias c ON c.id = p.campania_id
               JOIN tiktok_cuentas cu ON cu.id = c.cuenta_id
              WHERE p.cliente_id = :c
           ORDER BY cu.nombre, c.nombre',
            ['c' => $clienteId]
        );
    }

    /** @return array<string, mixed>|null Campaña asignada al cliente (null si no lo está). */
    public function campaniaDelCliente(int $clienteId, int $campaniaId): ?array
    {
        return $this->db->selectOne(
            'SELECT c.id, c.nombre AS campania, c.objetivo, c.estado, c.presupuesto, c.modo_presupuesto,
                    cu.nombre AS cuenta_nombre, cu.moneda
               FROM permisos_cliente_tiktok_campania p
               JOIN tiktok_campanias c ON c.id = p.campania_id
               JOIN tiktok_cuentas cu ON cu.id = c.cuenta_id
              WHERE p.cliente_id = :c AND c.id = :ca',
            ['c' => $clienteId, 'ca' => $campaniaId]
        );
    }

    /** @return list<array<string, mixed>> Todos los anuncios de una campaña (para ocultar en permisos). */
    public function anunciosDeCampania(int $campaniaId): array
    {
        return $this->db->select(
            'SELECT a.id, a.nombre, a.estado, a.video_id, g.nombre AS grupo_nombre
               FROM tiktok_anuncios a
               JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
              WHERE g.campania_id = :c
           ORDER BY g.nombre, a.nombre',
            ['c' => $campaniaId]
        );
    }

    /** @return list<int> Anuncios ocultos al cliente dentro de una campaña. */
    public function anunciosOcultos(int $clienteId, int $campaniaId): array
    {
        $rows = $this->db->select(
            'SELECT o.anuncio_id
               FROM permisos_cliente_tiktok_anuncio o
               JOIN tiktok_anuncios a ON a.id = o.anuncio_id
               JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
              WHERE o.cliente_id = :c AND g.campania_id = :ca',
            ['c' => $clienteId, 'ca' => $campaniaId]
        );

        return array_map(static fn ($r) => (int) $r['anuncio_id'], $rows);
    }

    /**
     * Reemplaza los anuncios ocultos de una campaña. Solo acepta anuncios que
     * pertenecen a esa campaña.
     *
     * @param list<int> $anunciosIds
     */
    public function reemplazarAnunciosOcultos(int $clienteId, int $campaniaId, array $anunciosIds): int
    {
        $validos = array_flip(array_map(static fn ($a) => (int) $a['id'], $this->anunciosDeCampania($campaniaId)));
        $anunciosIds = array_values(array_filter($anunciosIds, static fn (int $id) => isset($validos[$id])));

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                'DELETE o FROM permisos_cliente_tiktok_anuncio o
                   JOIN tiktok_anuncios a ON a.id = o.anuncio_id
                   JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
                  WHERE o.cliente_id = :c AND g.campania_id = :ca',
                ['c' => $clienteId, 'ca' => $campaniaId]
            );
            foreach ($anunciosIds as $id) {
                $this->db->execute(
                    'INSERT INTO permisos_cliente_tiktok_anuncio (cliente_id, anuncio_id) VALUES (:c, :a)',
                    ['c' => $clienteId, 'a' => $id]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return count($anunciosIds);
    }

    // --- Reportes (cliente) -----------------------------------------------------

    /** @return list<string> YYYY-MM con datos, más reciente primero. */
    public function mesesConDatos(int $clienteId): array
    {
        $rows = $this->db->select(
            "SELECT DISTINCT DATE_FORMAT(m.fecha, '%Y-%m') AS mes " . self::fromCliente() . '
           ORDER BY mes DESC',
            self::params($clienteId)
        );

        return array_map(static fn ($r) => (string) $r['mes'], $rows);
    }

    /**
     * @param list<int>|null $soloCampanias Campañas elegidas en el dashboard (SeleccionCampanias); null = todas.
     * @return array<string, mixed>
     */
    public function totales(int $clienteId, string $desde, string $hasta, ?int $campaniaId = null, ?array $soloCampanias = null): array
    {
        [$filtro, $params] = self::filtroCampania($campaniaId, $soloCampanias);
        $row = $this->db->selectOne(
            'SELECT ' . self::sumas() . self::fromCliente() . ' AND m.fecha BETWEEN :d AND :h' . $filtro,
            self::params($clienteId, $desde, $hasta) + $params
        ) ?? [];

        return self::conDerivadas($row);
    }

    /**
     * @param list<int>|null $soloCampanias
     * @return list<array<string, mixed>> Métricas por campaña con actividad en el rango.
     */
    public function porCampania(int $clienteId, string $desde, string $hasta, ?array $soloCampanias = null): array
    {
        [$filtro, $params] = self::filtroCampania(null, $soloCampanias);
        $rows = $this->db->select(
            'SELECT c.id AS campania_id, c.nombre AS campania, c.objetivo, c.estado,
                    cu.nombre AS cuenta_nombre, cu.moneda, ' . self::sumas()
            . self::fromCliente() . ' AND m.fecha BETWEEN :d AND :h' . $filtro . '
           GROUP BY c.id, c.nombre, c.objetivo, c.estado, cu.nombre, cu.moneda
           ORDER BY gasto DESC',
            self::params($clienteId, $desde, $hasta) + $params
        );

        return array_map(self::conDerivadas(...), $rows);
    }

    /** @return list<array<string, mixed>> Métricas por grupo de anuncios de una campaña. */
    public function porGrupo(int $clienteId, int $campaniaId, string $desde, string $hasta): array
    {
        $rows = $this->db->select(
            'SELECT g.id AS grupo_id, g.nombre AS grupo, g.estado, g.objetivo_optimizacion, ' . self::sumas()
            . self::fromCliente() . ' AND m.fecha BETWEEN :d AND :h AND c.id = :ca
           GROUP BY g.id, g.nombre, g.estado, g.objetivo_optimizacion
           ORDER BY gasto DESC',
            self::params($clienteId, $desde, $hasta) + ['ca' => $campaniaId]
        );

        return array_map(self::conDerivadas(...), $rows);
    }

    /**
     * Métricas por anuncio (con su creativo). Sin campaña: los de mayor gasto de
     * todo el cliente; con campaña: todos los de esa campaña.
     *
     * @return list<array<string, mixed>>
     */
    public function porAnuncio(int $clienteId, string $desde, string $hasta, ?int $campaniaId = null, ?int $limite = null, ?array $soloCampanias = null): array
    {
        [$filtro, $params] = self::filtroCampania($campaniaId, $soloCampanias);
        $rows = $this->db->select(
            'SELECT a.id AS anuncio_id, a.nombre, a.estado, a.texto, a.video_id, a.imagen_url, a.imagen_local, a.url_destino,
                    g.id AS grupo_id, g.nombre AS grupo, c.nombre AS campania, c.objetivo, ' . self::sumas()
            . self::fromCliente() . ' AND m.fecha BETWEEN :d AND :h' . $filtro . '
           GROUP BY a.id, a.nombre, a.estado, a.texto, a.video_id, a.imagen_url, a.imagen_local, a.url_destino,
                    g.id, g.nombre, c.nombre, c.objetivo
             HAVING SUM(m.impresiones) > 0
           ORDER BY gasto DESC' . ($limite !== null ? ' LIMIT ' . (int) $limite : ''),
            self::params($clienteId, $desde, $hasta) + $params
        );

        return array_map(self::conDerivadas(...), $rows);
    }

    /** @return list<array<string, mixed>> Serie diaria (todo el cliente o una campaña). */
    public function evolucionDiaria(int $clienteId, string $desde, string $hasta, ?int $campaniaId = null, ?array $soloCampanias = null): array
    {
        [$filtro, $params] = self::filtroCampania($campaniaId, $soloCampanias);

        return $this->db->select(
            'SELECT m.fecha, SUM(m.gasto) AS gasto, SUM(m.impresiones) AS impresiones, SUM(m.clicks) AS clicks,
                    SUM(m.conversiones) AS conversiones, SUM(m.reproducciones) AS reproducciones,
                    SUM(m.alcance) AS alcance, SUM(m.seguidores) AS seguidores,
                    SUM(m.me_gusta + m.comentarios + m.compartidos + m.seguidores) AS interacciones'
            . self::fromCliente() . ' AND m.fecha BETWEEN :d AND :h' . $filtro . '
           GROUP BY m.fecha
           ORDER BY m.fecha',
            self::params($clienteId, $desde, $hasta) + $params
        );
    }

    /**
     * FROM común de las consultas del cliente: métricas de anuncios de campañas
     * asignadas, excluyendo los anuncios ocultos. Termina en un WHERE abierto.
     */
    private static function fromCliente(): string
    {
        return '
               FROM tiktok_metricas_diarias m
               JOIN tiktok_anuncios a ON a.id = m.anuncio_id
               JOIN tiktok_grupos_anuncios g ON g.id = a.grupo_id
               JOIN tiktok_campanias c ON c.id = g.campania_id
               JOIN tiktok_cuentas cu ON cu.id = c.cuenta_id
               JOIN permisos_cliente_tiktok_campania p ON p.campania_id = c.id AND p.cliente_id = :cliente
          LEFT JOIN permisos_cliente_tiktok_anuncio o ON o.anuncio_id = a.id AND o.cliente_id = :cliente_oculto
              WHERE o.id IS NULL';
    }

    /** @return array<string, int|string> */
    private static function params(int $clienteId, ?string $desde = null, ?string $hasta = null): array
    {
        $params = ['cliente' => $clienteId, 'cliente_oculto' => $clienteId];
        if ($desde !== null && $hasta !== null) {
            $params += ['d' => $desde, 'h' => $hasta];
        }

        return $params;
    }

    /**
     * Filtro por una campaña y/o por las campañas elegidas en el dashboard.
     * Va además del JOIN con los permisos: nunca amplía lo asignado.
     *
     * @param list<int>|null $soloCampanias null = sin filtro.
     * @return array{0: string, 1: array<string, int>}
     */
    private static function filtroCampania(?int $campaniaId, ?array $soloCampanias = null): array
    {
        $sql = '';
        $params = [];
        if ($campaniaId !== null) {
            $sql .= ' AND c.id = :campania';
            $params['campania'] = $campaniaId;
        }
        if ($soloCampanias !== null) {
            if ($soloCampanias === []) {
                return [$sql . ' AND 1 = 0', $params];
            }
            $marcadores = [];
            foreach (array_values($soloCampanias) as $i => $id) {
                $params['sel' . $i] = (int) $id;
                $marcadores[] = ':sel' . $i;
            }
            $sql .= ' AND c.id IN (' . implode(', ', $marcadores) . ')';
        }

        return [$sql, $params];
    }

    private static function sumas(): string
    {
        return implode(', ', array_map(
            static fn (string $c) => "COALESCE(SUM(m.{$c}), 0) AS {$c}",
            self::SUMABLES
        ));
    }

    /**
     * Derivadas calculadas sobre los totales (no se promedian promedios diarios).
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function conDerivadas(array $f): array
    {
        foreach (self::SUMABLES as $c) {
            $f[$c] = in_array($c, ['gasto', 'conversiones'], true) ? (float) ($f[$c] ?? 0) : (int) ($f[$c] ?? 0);
        }
        $gasto = $f['gasto'];
        $impresiones = $f['impresiones'];
        $clicks = $f['clicks'];
        $interacciones = $f['me_gusta'] + $f['comentarios'] + $f['compartidos'] + $f['seguidores'];

        return array_merge($f, [
            'interacciones' => $interacciones,
            'ctr' => $impresiones > 0 ? $clicks / $impresiones * 100 : null,
            'cpc' => $clicks > 0 ? $gasto / $clicks : null,
            'cpm' => $impresiones > 0 ? $gasto / $impresiones * 1000 : null,
            'frecuencia' => $f['alcance'] > 0 ? $impresiones / $f['alcance'] : null,
            'costo_por_conversion' => $f['conversiones'] > 0 ? $gasto / $f['conversiones'] : null,
            'costo_por_reproduccion' => $f['reproducciones'] > 0 ? $gasto / $f['reproducciones'] : null,
            'tasa_finalizacion' => $f['reproducciones'] > 0 ? $f['vistas_completas'] / $f['reproducciones'] * 100 : null,
            'tasa_interaccion' => $impresiones > 0 ? $interacciones / $impresiones * 100 : null,
        ]);
    }
}
