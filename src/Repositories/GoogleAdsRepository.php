<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

/**
 * Cuentas, campañas, grupos de anuncios, anuncios y métricas diarias de
 * Google Ads, más la asignación de campañas a clientes y las consultas
 * agregadas del dashboard/PDF.
 *
 * Los totales de campaña salen de google_ads_metricas_diarias; los grupos y
 * anuncios tienen sus propias tablas de métricas (Performance Max no tiene
 * grupos de anuncios, por eso no se derivan unos de otros).
 */
final class GoogleAdsRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listarCuentas(): array
    {
        return $this->db->select(
            'SELECT ca.id, ca.customer_id, ca.nombre, ca.moneda, ca.zona_horaria, ca.login_customer_id, ca.ultima_sincronizacion_en,
                    ca.conexion_id, cx.nombre AS conexion_nombre
               FROM google_ads_cuentas ca
          LEFT JOIN conexiones cx ON cx.id = ca.conexion_id
           ORDER BY ca.nombre'
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarCuenta(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT id, customer_id, nombre, moneda, zona_horaria, login_customer_id, conexion_id
               FROM google_ads_cuentas WHERE id = :id',
            ['id' => $id]
        );
    }

    /** La conexión que la sincroniza pasa a ser la que se usa para importarla. */
    public function upsertCuenta(string $customerId, string $nombre, ?string $moneda, ?string $zonaHoraria, ?string $loginCustomerId, ?int $conexionId = null): void
    {
        $this->db->execute(
            'INSERT INTO google_ads_cuentas (customer_id, nombre, moneda, zona_horaria, login_customer_id, conexion_id)
                  VALUES (:cid, :n, :m, :tz, :login, :cx)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), moneda = VALUES(moneda),
                                          zona_horaria = VALUES(zona_horaria),
                                          login_customer_id = VALUES(login_customer_id),
                                          conexion_id = COALESCE(VALUES(conexion_id), conexion_id)',
            ['cid' => $customerId, 'n' => $nombre, 'm' => $moneda, 'tz' => $zonaHoraria, 'login' => $loginCustomerId, 'cx' => $conexionId]
        );
    }

    public function marcarSincronizada(int $cuentaId): void
    {
        $this->db->execute('UPDATE google_ads_cuentas SET ultima_sincronizacion_en = NOW() WHERE id = :id', ['id' => $cuentaId]);
    }

    public function upsertCampania(int $cuentaId, string $googleCampaignId, string $nombre, ?string $estado, ?string $tipoCanal, ?float $presupuestoDiario): int
    {
        $this->db->execute(
            'INSERT INTO google_ads_campanias (cuenta_id, google_campaign_id, nombre, estado, tipo_canal, presupuesto_diario)
                  VALUES (:cu, :g, :n, :e, :t, :p)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), estado = VALUES(estado),
                                          tipo_canal = VALUES(tipo_canal),
                                          presupuesto_diario = COALESCE(VALUES(presupuesto_diario), presupuesto_diario)',
            ['cu' => $cuentaId, 'g' => $googleCampaignId, 'n' => $nombre, 'e' => $estado, 't' => $tipoCanal, 'p' => $presupuestoDiario]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM google_ads_campanias WHERE cuenta_id = :cu AND google_campaign_id = :g',
            ['cu' => $cuentaId, 'g' => $googleCampaignId]
        );

        return (int) ($row['id'] ?? 0);
    }

    /**
     * Reemplaza las métricas de la cuenta en el rango: Google no devuelve los días
     * sin actividad, así que borrar antes evita que queden valores viejos.
     *
     * @param list<array{campania_id:int, fecha:string, gasto:float, impresiones:int, clicks:int, conversiones:float, valor_conversiones:float}> $filas
     */
    public function reemplazarMetricas(int $cuentaId, string $desde, string $hasta, array $filas): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->execute(
                'DELETE m FROM google_ads_metricas_diarias m
                   JOIN google_ads_campanias c ON c.id = m.campania_id
                  WHERE c.cuenta_id = :cu AND m.fecha BETWEEN :d AND :h',
                ['cu' => $cuentaId, 'd' => $desde, 'h' => $hasta]
            );
            foreach ($filas as $f) {
                $this->db->execute(
                    'INSERT INTO google_ads_metricas_diarias
                        (campania_id, fecha, gasto, impresiones, clicks, conversiones, valor_conversiones)
                     VALUES (:c, :f, :g, :i, :cl, :co, :v)',
                    [
                        'c' => $f['campania_id'], 'f' => $f['fecha'], 'g' => $f['gasto'], 'i' => $f['impresiones'],
                        'cl' => $f['clicks'], 'co' => $f['conversiones'], 'v' => $f['valor_conversiones'],
                    ]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Gasto y conversiones importados por campaña en un rango, solo las que
     * generaron gasto. Sirve para filtrar la asignación de campañas por fecha.
     *
     * @return array<int, array{gasto: float, resultados: float}>
     */
    public function actividadCampanias(string $desde, string $hasta): array
    {
        $rows = $this->db->select(
            'SELECT campania_id, SUM(gasto) AS gasto, SUM(conversiones) AS resultados
               FROM google_ads_metricas_diarias
              WHERE fecha BETWEEN :d AND :h
           GROUP BY campania_id
             HAVING SUM(gasto) > 0',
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
            'SELECT id, google_campaign_id, nombre, estado, tipo_canal
               FROM google_ads_campanias WHERE cuenta_id = :cu ORDER BY nombre',
            ['cu' => $cuentaId]
        );
    }

    /** @return list<int> */
    public function idsAsignadas(int $clienteId): array
    {
        $rows = $this->db->select(
            'SELECT campania_id FROM permisos_cliente_google_ads_campania WHERE cliente_id = :c',
            ['c' => $clienteId]
        );

        return array_map(static fn ($r) => (int) $r['campania_id'], $rows);
    }

    /** @param list<int> $campaniasIds */
    public function reemplazarAsignadas(int $clienteId, array $campaniasIds): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->execute('DELETE FROM permisos_cliente_google_ads_campania WHERE cliente_id = :c', ['c' => $clienteId]);
            foreach ($campaniasIds as $id) {
                $this->db->execute(
                    'INSERT INTO permisos_cliente_google_ads_campania (cliente_id, campania_id) VALUES (:c, :ca)',
                    ['c' => $clienteId, 'ca' => $id]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> */
    public function campaniasDelCliente(int $clienteId): array
    {
        return $this->db->select(
            'SELECT c.id, c.nombre AS campania, c.estado, c.tipo_canal,
                    cu.id AS cuenta_id, cu.nombre AS cuenta_nombre, cu.moneda
               FROM permisos_cliente_google_ads_campania p
               JOIN google_ads_campanias c ON c.id = p.campania_id
               JOIN google_ads_cuentas cu ON cu.id = c.cuenta_id
              WHERE p.cliente_id = :c
           ORDER BY cu.nombre, c.nombre',
            ['c' => $clienteId]
        );
    }

    /** @return list<string> YYYY-MM con datos, más reciente primero. */
    public function mesesConDatos(int $clienteId): array
    {
        $rows = $this->db->select(
            "SELECT DISTINCT DATE_FORMAT(m.fecha, '%Y-%m') AS mes
               FROM google_ads_metricas_diarias m
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = m.campania_id
              WHERE p.cliente_id = :c
           ORDER BY mes DESC",
            ['c' => $clienteId]
        );

        return array_map(static fn ($r) => (string) $r['mes'], $rows);
    }

    /**
     * @param list<int>|null $soloCampanias Campañas elegidas en el dashboard (SeleccionCampanias); null = todas.
     * @return array<string, mixed>
     */
    public function totales(int $clienteId, string $desde, string $hasta, ?array $soloCampanias = null): array
    {
        [$filtro, $filtroParams] = self::filtroCampanias($soloCampanias, 'm.campania_id');
        $row = $this->db->selectOne(
            'SELECT COALESCE(SUM(m.gasto), 0) AS gasto,
                    COALESCE(SUM(m.impresiones), 0) AS impresiones,
                    COALESCE(SUM(m.clicks), 0) AS clicks,
                    COALESCE(SUM(m.conversiones), 0) AS conversiones,
                    COALESCE(SUM(m.valor_conversiones), 0) AS valor_conversiones
               FROM google_ads_metricas_diarias m
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = m.campania_id
              WHERE p.cliente_id = :c AND m.fecha BETWEEN :d AND :h' . $filtro,
            ['c' => $clienteId, 'd' => $desde, 'h' => $hasta] + $filtroParams
        ) ?? [];

        return self::conDerivadas($row);
    }

    /**
     * @param list<int>|null $soloCampanias
     * @return list<array<string, mixed>> Métricas por campaña con actividad en el rango.
     */
    public function porCampania(int $clienteId, string $desde, string $hasta, ?array $soloCampanias = null): array
    {
        [$filtro, $filtroParams] = self::filtroCampanias($soloCampanias, 'm.campania_id');
        $rows = $this->db->select(
            'SELECT c.id AS campania_id, c.nombre AS campania, c.estado, c.tipo_canal,
                    cu.nombre AS cuenta_nombre, cu.moneda,
                    SUM(m.gasto) AS gasto, SUM(m.impresiones) AS impresiones, SUM(m.clicks) AS clicks,
                    SUM(m.conversiones) AS conversiones, SUM(m.valor_conversiones) AS valor_conversiones
               FROM google_ads_metricas_diarias m
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = m.campania_id
               JOIN google_ads_campanias c ON c.id = m.campania_id
               JOIN google_ads_cuentas cu ON cu.id = c.cuenta_id
              WHERE p.cliente_id = :c AND m.fecha BETWEEN :d AND :h' . $filtro . '
           GROUP BY c.id, c.nombre, c.estado, c.tipo_canal, cu.nombre, cu.moneda
           ORDER BY gasto DESC',
            ['c' => $clienteId, 'd' => $desde, 'h' => $hasta] + $filtroParams
        );

        return array_map(self::conDerivadas(...), $rows);
    }

    /**
     * @param list<int>|null $soloCampanias
     * @return list<array<string, mixed>>
     */
    public function evolucionDiaria(int $clienteId, string $desde, string $hasta, ?array $soloCampanias = null): array
    {
        [$filtro, $filtroParams] = self::filtroCampanias($soloCampanias, 'm.campania_id');

        return $this->db->select(
            'SELECT m.fecha, SUM(m.gasto) AS gasto, SUM(m.impresiones) AS impresiones,
                    SUM(m.clicks) AS clicks, SUM(m.conversiones) AS conversiones
               FROM google_ads_metricas_diarias m
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = m.campania_id
              WHERE p.cliente_id = :c AND m.fecha BETWEEN :d AND :h' . $filtro . '
           GROUP BY m.fecha
           ORDER BY m.fecha',
            ['c' => $clienteId, 'd' => $desde, 'h' => $hasta] + $filtroParams
        );
    }

    /** @return array<string, mixed> Totales de una campaña asignada al cliente. */
    public function totalesCampania(int $clienteId, int $campaniaId, string $desde, string $hasta): array
    {
        $row = $this->db->selectOne(
            'SELECT COALESCE(SUM(m.gasto), 0) AS gasto,
                    COALESCE(SUM(m.impresiones), 0) AS impresiones,
                    COALESCE(SUM(m.clicks), 0) AS clicks,
                    COALESCE(SUM(m.conversiones), 0) AS conversiones,
                    COALESCE(SUM(m.valor_conversiones), 0) AS valor_conversiones
               FROM google_ads_metricas_diarias m
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = m.campania_id
              WHERE p.cliente_id = :c AND m.campania_id = :ca AND m.fecha BETWEEN :d AND :h',
            ['c' => $clienteId, 'ca' => $campaniaId, 'd' => $desde, 'h' => $hasta]
        ) ?? [];

        return self::conDerivadas($row);
    }

    /** @return list<array<string, mixed>> Serie diaria de una campaña asignada al cliente. */
    public function evolucionCampania(int $clienteId, int $campaniaId, string $desde, string $hasta): array
    {
        return $this->db->select(
            'SELECT m.fecha, m.gasto, m.impresiones, m.clicks, m.conversiones
               FROM google_ads_metricas_diarias m
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = m.campania_id
              WHERE p.cliente_id = :c AND m.campania_id = :ca AND m.fecha BETWEEN :d AND :h
           ORDER BY m.fecha',
            ['c' => $clienteId, 'ca' => $campaniaId, 'd' => $desde, 'h' => $hasta]
        );
    }

    // --- Grupos de anuncios y anuncios ------------------------------------------

    public function upsertGrupo(int $campaniaId, string $googleId, string $nombre, ?string $estado, ?string $tipo): int
    {
        $this->db->execute(
            'INSERT INTO google_ads_grupos (campania_id, google_ad_group_id, nombre, estado, tipo)
                  VALUES (:c, :g, :n, :e, :t)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), estado = VALUES(estado), tipo = VALUES(tipo)',
            ['c' => $campaniaId, 'g' => $googleId, 'n' => $nombre, 'e' => $estado, 't' => $tipo]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM google_ads_grupos WHERE campania_id = :c AND google_ad_group_id = :g',
            ['c' => $campaniaId, 'g' => $googleId]
        );

        return (int) ($row['id'] ?? 0);
    }

    /**
     * @param list<string> $titulos
     * @param list<string> $descripciones
     */
    public function upsertAnuncio(int $grupoId, string $googleId, ?string $nombre, ?string $tipo, ?string $estado, array $titulos, array $descripciones, ?string $urlFinal): int
    {
        $json = static fn (array $l): ?string => $l === [] ? null : json_encode(array_values($l), JSON_UNESCAPED_UNICODE);
        $this->db->execute(
            'INSERT INTO google_ads_anuncios (grupo_id, google_ad_id, nombre, tipo, estado, titulos, descripciones, url_final)
                  VALUES (:g, :a, :n, :t, :e, :ti, :de, :u)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), tipo = VALUES(tipo), estado = VALUES(estado),
                                          titulos = VALUES(titulos), descripciones = VALUES(descripciones),
                                          url_final = VALUES(url_final)',
            ['g' => $grupoId, 'a' => $googleId, 'n' => $nombre, 't' => $tipo, 'e' => $estado,
             'ti' => $json($titulos), 'de' => $json($descripciones), 'u' => $urlFinal]
        );
        $row = $this->db->selectOne(
            'SELECT id FROM google_ads_anuncios WHERE grupo_id = :g AND google_ad_id = :a',
            ['g' => $grupoId, 'a' => $googleId]
        );

        return (int) ($row['id'] ?? 0);
    }

    /**
     * Reemplaza las métricas diarias de grupos (`$nivel` = 'grupo') o anuncios
     * ('anuncio') de la cuenta en el rango, igual que reemplazarMetricas().
     *
     * @param 'grupo'|'anuncio' $nivel
     * @param list<array{id:int, fecha:string, gasto:float, impresiones:int, clicks:int, conversiones:float, valor_conversiones:float}> $filas
     */
    public function reemplazarMetricasDetalle(string $nivel, int $cuentaId, string $desde, string $hasta, array $filas): void
    {
        [$tabla, $columna, $join] = $nivel === 'grupo'
            ? ['google_ads_metricas_grupo_diarias', 'grupo_id', 'JOIN google_ads_grupos g ON g.id = m.grupo_id']
            : ['google_ads_metricas_anuncio_diarias', 'anuncio_id', 'JOIN google_ads_anuncios a ON a.id = m.anuncio_id JOIN google_ads_grupos g ON g.id = a.grupo_id'];

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "DELETE m FROM {$tabla} m {$join}
                   JOIN google_ads_campanias c ON c.id = g.campania_id
                  WHERE c.cuenta_id = :cu AND m.fecha BETWEEN :d AND :h",
                ['cu' => $cuentaId, 'd' => $desde, 'h' => $hasta]
            );
            foreach ($filas as $f) {
                $this->db->execute(
                    "INSERT INTO {$tabla} ({$columna}, fecha, gasto, impresiones, clicks, conversiones, valor_conversiones)
                     VALUES (:id, :f, :g, :i, :cl, :co, :v)",
                    [
                        'id' => $f['id'], 'f' => $f['fecha'], 'g' => $f['gasto'], 'i' => $f['impresiones'],
                        'cl' => $f['clicks'], 'co' => $f['conversiones'], 'v' => $f['valor_conversiones'],
                    ]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return array<string, mixed>|null Campaña asignada al cliente (null si no lo está). */
    public function campaniaDelCliente(int $clienteId, int $campaniaId): ?array
    {
        return $this->db->selectOne(
            'SELECT c.id, c.nombre AS campania, c.estado, c.tipo_canal, c.presupuesto_diario,
                    cu.nombre AS cuenta_nombre, cu.moneda
               FROM permisos_cliente_google_ads_campania p
               JOIN google_ads_campanias c ON c.id = p.campania_id
               JOIN google_ads_cuentas cu ON cu.id = c.cuenta_id
              WHERE p.cliente_id = :c AND c.id = :ca',
            ['c' => $clienteId, 'ca' => $campaniaId]
        );
    }

    /**
     * Métricas por grupo de anuncios de las campañas asignadas (todas o una).
     *
     * @return list<array<string, mixed>>
     */
    public function porGrupo(int $clienteId, string $desde, string $hasta, ?int $campaniaId = null, ?array $soloCampanias = null): array
    {
        [$filtro, $filtroParams] = self::filtroCampanias($soloCampanias, 'c.id');
        $rows = $this->db->select(
            'SELECT g.id AS grupo_id, g.nombre AS grupo, g.estado, g.tipo, g.campania_id, c.nombre AS campania,
                    SUM(m.gasto) AS gasto, SUM(m.impresiones) AS impresiones, SUM(m.clicks) AS clicks,
                    SUM(m.conversiones) AS conversiones, SUM(m.valor_conversiones) AS valor_conversiones
               FROM google_ads_metricas_grupo_diarias m
               JOIN google_ads_grupos g ON g.id = m.grupo_id
               JOIN google_ads_campanias c ON c.id = g.campania_id
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = c.id AND p.cliente_id = :c
              WHERE m.fecha BETWEEN :d AND :h' . ($campaniaId !== null ? ' AND c.id = :ca' : '') . $filtro . '
           GROUP BY g.id, g.nombre, g.estado, g.tipo, g.campania_id, c.nombre
           ORDER BY c.nombre, gasto DESC',
            ['c' => $clienteId, 'd' => $desde, 'h' => $hasta] + ($campaniaId !== null ? ['ca' => $campaniaId] : []) + $filtroParams
        );

        return array_map(self::conDerivadas(...), $rows);
    }

    /**
     * Métricas por anuncio de las campañas asignadas (todas o una), con sus
     * títulos y descripciones decodificados.
     *
     * @return list<array<string, mixed>>
     */
    public function porAnuncio(int $clienteId, string $desde, string $hasta, ?int $campaniaId = null, ?array $soloCampanias = null): array
    {
        [$filtro, $filtroParams] = self::filtroCampanias($soloCampanias, 'g.campania_id');
        $rows = $this->db->select(
            'SELECT a.id AS anuncio_id, a.nombre, a.tipo, a.estado, a.titulos, a.descripciones, a.url_final,
                    g.id AS grupo_id, g.campania_id,
                    SUM(m.gasto) AS gasto, SUM(m.impresiones) AS impresiones, SUM(m.clicks) AS clicks,
                    SUM(m.conversiones) AS conversiones, SUM(m.valor_conversiones) AS valor_conversiones
               FROM google_ads_metricas_anuncio_diarias m
               JOIN google_ads_anuncios a ON a.id = m.anuncio_id
               JOIN google_ads_grupos g ON g.id = a.grupo_id
               JOIN permisos_cliente_google_ads_campania p ON p.campania_id = g.campania_id AND p.cliente_id = :c
              WHERE m.fecha BETWEEN :d AND :h' . ($campaniaId !== null ? ' AND g.campania_id = :ca' : '') . $filtro . '
           GROUP BY a.id, a.nombre, a.tipo, a.estado, a.titulos, a.descripciones, a.url_final, g.id, g.campania_id
           ORDER BY gasto DESC',
            ['c' => $clienteId, 'd' => $desde, 'h' => $hasta] + ($campaniaId !== null ? ['ca' => $campaniaId] : []) + $filtroParams
        );

        return array_map(static function (array $r): array {
            foreach (['titulos', 'descripciones'] as $campo) {
                $lista = json_decode((string) ($r[$campo] ?? ''), true);
                $r[$campo] = is_array($lista) ? array_values(array_map('strval', $lista)) : [];
            }

            return self::conDerivadas($r);
        }, $rows);
    }

    /**
     * Fragmento " AND {columna} IN (...)" para limitar a las campañas elegidas.
     * Va además del JOIN con los permisos: nunca amplía lo asignado.
     *
     * @param list<int>|null $ids null = sin filtro.
     * @return array{0: string, 1: array<string, int>}
     */
    private static function filtroCampanias(?array $ids, string $columna): array
    {
        if ($ids === null) {
            return ['', []];
        }
        if ($ids === []) {
            return [' AND 1 = 0', []];
        }
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $params['sel' . $i] = (int) $id;
        }

        return [' AND ' . $columna . ' IN (:' . implode(', :', array_keys($params)) . ')', $params];
    }

    /**
     * CTR, CPC, CPM y costo por conversión calculados sobre los totales (no se
     * promedian promedios diarios).
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function conDerivadas(array $f): array
    {
        $gasto = (float) ($f['gasto'] ?? 0);
        $impresiones = (int) ($f['impresiones'] ?? 0);
        $clicks = (int) ($f['clicks'] ?? 0);
        $conversiones = (float) ($f['conversiones'] ?? 0);

        return array_merge($f, [
            'gasto' => $gasto,
            'impresiones' => $impresiones,
            'clicks' => $clicks,
            'conversiones' => $conversiones,
            'valor_conversiones' => (float) ($f['valor_conversiones'] ?? 0),
            'ctr' => $impresiones > 0 ? $clicks / $impresiones * 100 : null,
            'cpc' => $clicks > 0 ? $gasto / $clicks : null,
            'cpm' => $impresiones > 0 ? $gasto / $impresiones * 1000 : null,
            'costo_por_conversion' => $conversiones > 0 ? $gasto / $conversiones : null,
        ]);
    }
}
