<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Domain\ObjetivoCampania;
use MisterCo\Reports\Core\Database;

/**
 * Upserts de campañas, conjuntos y anuncios. Idempotente: re-importar el mismo
 * rango no duplica filas; actualiza columnas mutables.
 */
final class EntidadesMetaRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function upsertCampania(
        string $metaCampaignId,
        int $cuentaPublicitariaId,
        string $nombre,
        ?string $objetivo,
        ?string $estado,
        ?string $fechaInicio,
        ?string $fechaFin,
        ?float $presupuestoDiario,
        ?float $presupuestoTotal,
    ): int {
        $this->db->execute(
            'INSERT INTO campanias (meta_campaign_id, cuenta_publicitaria_id, nombre, objetivo, estado,
                                    fecha_inicio, fecha_fin, presupuesto_diario, presupuesto_total)
                  VALUES (:mid, :cid, :n, :obj, :est, :fi, :ff, :pd, :pt)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre),
                                          objetivo = VALUES(objetivo),
                                          estado = VALUES(estado),
                                          fecha_inicio = VALUES(fecha_inicio),
                                          fecha_fin = VALUES(fecha_fin),
                                          presupuesto_diario = VALUES(presupuesto_diario),
                                          presupuesto_total = VALUES(presupuesto_total)',
            [
                'mid' => $metaCampaignId, 'cid' => $cuentaPublicitariaId, 'n' => $nombre, 'obj' => $objetivo,
                'est' => $estado, 'fi' => $fechaInicio, 'ff' => $fechaFin,
                'pd' => $presupuestoDiario, 'pt' => $presupuestoTotal,
            ]
        );
        $row = $this->db->selectOne('SELECT id FROM campanias WHERE meta_campaign_id = :id', ['id' => $metaCampaignId]);

        return (int) ($row['id'] ?? 0);
    }

    public function upsertAdset(
        string $metaAdsetId,
        int $campaniaId,
        string $nombre,
        ?string $estado,
        ?string $segmentacionJson,
        ?float $presupuestoDiario,
        ?float $presupuestoTotal,
        ?string $optimizationGoal,
    ): int {
        $this->db->execute(
            'INSERT INTO conjuntos_anuncios (meta_adset_id, campania_id, nombre, estado, segmentacion,
                                             presupuesto_diario, presupuesto_total, optimization_goal)
                  VALUES (:mid, :cid, :n, :est, :seg, :pd, :pt, :og)
                  ON DUPLICATE KEY UPDATE nombre = VALUES(nombre),
                                          estado = VALUES(estado),
                                          segmentacion = VALUES(segmentacion),
                                          presupuesto_diario = VALUES(presupuesto_diario),
                                          presupuesto_total = VALUES(presupuesto_total),
                                          optimization_goal = VALUES(optimization_goal)',
            [
                'mid' => $metaAdsetId, 'cid' => $campaniaId, 'n' => $nombre, 'est' => $estado,
                'seg' => $segmentacionJson, 'pd' => $presupuestoDiario, 'pt' => $presupuestoTotal,
                'og' => $optimizationGoal,
            ]
        );
        $row = $this->db->selectOne('SELECT id FROM conjuntos_anuncios WHERE meta_adset_id = :id', ['id' => $metaAdsetId]);

        return (int) ($row['id'] ?? 0);
    }

    public function upsertAnuncio(
        string $metaAdId,
        int $conjuntoAnunciosId,
        string $nombre,
        ?string $creativeId,
        ?string $tipo,
        ?string $thumbnailUrl,
        ?string $estado,
        ?string $cuerpo = null,
        ?string $titulo = null,
        ?string $linkUrl = null,
        ?string $imageUrl = null,
        ?string $callToAction = null,
        ?string $permalinkUrl = null,
    ): int {
        $this->db->execute(
            'INSERT INTO anuncios
                (meta_ad_id, conjunto_anuncios_id, nombre, creative_id, tipo, thumbnail_url, estado,
                 cuerpo, titulo, link_url, image_url, call_to_action, permalink_url)
              VALUES (:mid, :sid, :n, :cre, :t, :th, :est, :cu, :ti, :lu, :iu, :cta, :pu)
              ON DUPLICATE KEY UPDATE
                nombre = VALUES(nombre),
                creative_id = VALUES(creative_id),
                tipo = VALUES(tipo),
                thumbnail_url = VALUES(thumbnail_url),
                estado = VALUES(estado),
                cuerpo = VALUES(cuerpo),
                titulo = VALUES(titulo),
                link_url = VALUES(link_url),
                image_url = VALUES(image_url),
                call_to_action = VALUES(call_to_action),
                permalink_url = VALUES(permalink_url)',
            [
                'mid' => $metaAdId, 'sid' => $conjuntoAnunciosId, 'n' => $nombre,
                'cre' => $creativeId, 't' => $tipo, 'th' => $thumbnailUrl, 'est' => $estado,
                'cu' => $cuerpo, 'ti' => $titulo, 'lu' => $linkUrl, 'iu' => $imageUrl,
                'cta' => $callToAction, 'pu' => $permalinkUrl,
            ]
        );
        $row = $this->db->selectOne('SELECT id FROM anuncios WHERE meta_ad_id = :id', ['id' => $metaAdId]);

        return (int) ($row['id'] ?? 0);
    }

    public function buscarAnuncioPorMetaId(string $metaAdId): ?int
    {
        $row = $this->db->selectOne('SELECT id FROM anuncios WHERE meta_ad_id = :id', ['id' => $metaAdId]);

        return $row !== null ? (int) $row['id'] : null;
    }

    public function buscarCampaniaPorMetaId(string $metaCampaignId): ?int
    {
        $row = $this->db->selectOne('SELECT id FROM campanias WHERE meta_campaign_id = :id', ['id' => $metaCampaignId]);

        return $row !== null ? (int) $row['id'] : null;
    }

    /** @return list<array<string,mixed>> Todas las campañas de una cuenta (sin filtro de permisos) */
    public function campaniasDeCuenta(int $cuentaId): array
    {
        return $this->db->select(
            'SELECT id, meta_campaign_id, nombre, objetivo, estado, fecha_inicio, fecha_fin
               FROM campanias WHERE cuenta_publicitaria_id = :c ORDER BY nombre',
            ['c' => $cuentaId]
        );
    }

    /**
     * Campañas de una cuenta que tienen al menos un snapshot importado.
     * Sirve para la UI de asignación al cliente: no mostramos campañas huérfanas
     * que quedaron en BD por importaciones viejas borradas.
     *
     * @return list<array<string,mixed>>
     */
    public function campaniasConSnapshotsDeCuenta(int $cuentaId): array
    {
        return $this->db->select(
            'SELECT DISTINCT c.id, c.meta_campaign_id, c.nombre, c.objetivo, c.estado,
                    c.fecha_inicio, c.fecha_fin
               FROM campanias c
               JOIN conjuntos_anuncios cs ON cs.campania_id = c.id
               JOIN anuncios a ON a.conjunto_anuncios_id = cs.id
               JOIN metricas_snapshots ms ON ms.entidad_id = a.id AND ms.nivel = \'ad\'
              WHERE c.cuenta_publicitaria_id = :c
              ORDER BY c.nombre',
            ['c' => $cuentaId]
        );
    }

    /**
     * Gasto y resultados importados por campaña en un rango, solo las que
     * generaron gasto. Sirve para filtrar la asignación de campañas por fecha.
     *
     * @return array<int, array{gasto: float, resultados: int}>
     */
    public function actividadCampanias(string $desde, string $hasta): array
    {
        $rows = $this->db->select(
            "SELECT cs.campania_id, SUM(ms.gasto) AS gasto, COALESCE(SUM(ms.resultados), 0) AS resultados
               FROM metricas_snapshots ms
               JOIN anuncios a ON a.id = ms.entidad_id AND ms.nivel = 'ad'
               JOIN conjuntos_anuncios cs ON cs.id = a.conjunto_anuncios_id
              WHERE ms.fecha BETWEEN :d AND :h
           GROUP BY cs.campania_id
             HAVING SUM(ms.gasto) > 0",
            ['d' => $desde, 'h' => $hasta]
        );
        $actividad = [];
        foreach ($rows as $r) {
            $actividad[(int) $r['campania_id']] = ['gasto' => (float) $r['gasto'], 'resultados' => (int) $r['resultados']];
        }

        return $actividad;
    }

    /**
     * Lista de meses (YYYY-MM) que tienen al menos un snapshot para la campaña.
     * Ordenado del más reciente al más viejo.
     *
     * @return list<string>
     */
    public function mesesConDatosDeCampania(int $campaniaId): array
    {
        $rows = $this->db->select(
            'SELECT DISTINCT DATE_FORMAT(ms.fecha, \'%Y-%m\') AS mes
               FROM metricas_snapshots ms
               JOIN anuncios a ON a.id = ms.entidad_id AND ms.nivel = \'ad\'
               JOIN conjuntos_anuncios cs ON cs.id = a.conjunto_anuncios_id
              WHERE cs.campania_id = :c
              ORDER BY mes DESC',
            ['c' => $campaniaId]
        );
        return array_map(static fn ($r) => (string) $r['mes'], $rows);
    }

    /**
     * Optimization_goal PREDOMINANTE de una campaña: el que define la métrica
     * de "Resultados" y su etiqueta.
     *
     * La prioridad replica EXACTAMENTE la del CASE de resultados en
     * DashboardService::totalesCampania (si algún adset optimiza CONVERSATIONS
     * el número suma conversaciones; si LEAD_GENERATION, leads; si
     * POST_ENGAGEMENT/PAGE_LIKES/EVENT_RESPONSES, interacciones) — así el label
     * y el número siempre cuentan lo mismo. Los goals de entrega genéricos
     * (REACH, IMPRESSIONS, AD_RECALL_LIFT) solo definen la métrica si no hay
     * ningún goal con métrica específica; entre goals del mismo rango decide
     * el gasto real y luego la cantidad de adsets.
     *
     * Caso real: campaña de interacciones con 6 adsets REACH (87% del gasto) y
     * 2 POST_ENGAGEMENT — el número que se muestra son las interacciones, así
     * que el label debe ser "Interacciones", no "Personas alcanzadas".
     */
    public function optimizationGoalPredominante(int $campaniaId): ?string
    {
        $row = $this->db->selectOne(
            "SELECT cs.optimization_goal,
                    CASE
                        WHEN cs.optimization_goal IN ('CONVERSATIONS','REPLIES') THEN 1
                        WHEN cs.optimization_goal IN ('LEAD_GENERATION','QUALITY_LEAD','LEAD') THEN 2
                        WHEN cs.optimization_goal IN ('POST_ENGAGEMENT','PAGE_LIKES','EVENT_RESPONSES') THEN 3
                        " . ObjetivoCampania::sqlPrioridadResultadoMeta() . "
                        WHEN cs.optimization_goal IN ('REACH','IMPRESSIONS','AD_RECALL_LIFT') THEN 9
                        ELSE 5
                    END AS prioridad,
                    COALESCE(SUM(ms.gasto), 0) AS gasto,
                    COUNT(DISTINCT cs.id) AS n
               FROM conjuntos_anuncios cs
          LEFT JOIN anuncios a ON a.conjunto_anuncios_id = cs.id
          LEFT JOIN metricas_snapshots ms ON ms.entidad_id = a.id AND ms.nivel = 'ad'
              WHERE cs.campania_id = :c AND cs.optimization_goal IS NOT NULL
           GROUP BY cs.optimization_goal
           ORDER BY prioridad ASC, gasto DESC, n DESC
              LIMIT 1",
            ['c' => $campaniaId]
        );
        return $row !== null ? (string) $row['optimization_goal'] : null;
    }

    public function asignarImagenLocalAnuncio(int $anuncioId, string $archivo): void
    {
        $this->db->execute('UPDATE anuncios SET imagen_local = :a WHERE id = :id', ['a' => $archivo, 'id' => $anuncioId]);
    }

    /**
     * Anuncios sin copia local de su imagen, con lo necesario para volver a pedirla a Meta.
     *
     * @return list<array{id:int, meta_ad_id:string, creative_id:?string, image_url:?string, thumbnail_url:?string, meta_account_id:string}>
     */
    public function anunciosSinImagenLocal(): array
    {
        return $this->db->select(
            "SELECT a.id, a.meta_ad_id, a.creative_id, a.image_url, a.thumbnail_url, cp.meta_account_id, cp.conexion_id
               FROM anuncios a
               JOIN conjuntos_anuncios cs ON cs.id = a.conjunto_anuncios_id
               JOIN campanias c ON c.id = cs.campania_id
               JOIN cuentas_publicitarias cp ON cp.id = c.cuenta_publicitaria_id
              WHERE a.imagen_local IS NULL
                AND (a.image_url IS NOT NULL OR a.thumbnail_url IS NOT NULL OR a.creative_id IS NOT NULL)
           ORDER BY a.id"
        );
    }

    public function actualizarImagenesRemotasAnuncio(int $anuncioId, ?string $imageUrl, ?string $thumbnailUrl): void
    {
        $this->db->execute(
            'UPDATE anuncios SET image_url = COALESCE(:i, image_url), thumbnail_url = COALESCE(:t, thumbnail_url) WHERE id = :id',
            ['i' => $imageUrl, 't' => $thumbnailUrl, 'id' => $anuncioId]
        );
    }

    /** @return list<array<string,mixed>> Todos los anuncios de una campaña con su adset */
    public function anunciosDeCampania(int $campaniaId): array
    {
        return $this->db->select(
            'SELECT a.id, a.meta_ad_id, a.nombre, a.tipo, a.thumbnail_url, a.image_url, a.imagen_local,
                    a.cuerpo, a.titulo, a.link_url, a.call_to_action, a.permalink_url, a.estado,
                    cs.nombre AS adset_nombre, cs.id AS adset_id
               FROM anuncios a
               JOIN conjuntos_anuncios cs ON cs.id = a.conjunto_anuncios_id
              WHERE cs.campania_id = :c
           ORDER BY cs.nombre, a.nombre',
            ['c' => $campaniaId]
        );
    }

    /** @return list<array<string,mixed>> Adsets de una campaña */
    public function adsetsDeCampania(int $campaniaId): array
    {
        return $this->db->select(
            'SELECT id, meta_adset_id, nombre, estado, optimization_goal,
                    presupuesto_diario, presupuesto_total
               FROM conjuntos_anuncios
              WHERE campania_id = :c
           ORDER BY nombre',
            ['c' => $campaniaId]
        );
    }

    /** @return array<string,mixed>|null */
    public function buscarAdset(int $adsetId): ?array
    {
        return $this->db->selectOne(
            'SELECT cs.id, cs.meta_adset_id, cs.nombre, cs.estado, cs.optimization_goal,
                    cs.presupuesto_diario, cs.presupuesto_total, cs.campania_id,
                    c.nombre AS campania_nombre, c.cuenta_publicitaria_id,
                    cp.nombre AS cuenta_nombre, cp.moneda
               FROM conjuntos_anuncios cs
               JOIN campanias c ON c.id = cs.campania_id
               JOIN cuentas_publicitarias cp ON cp.id = c.cuenta_publicitaria_id
              WHERE cs.id = :id',
            ['id' => $adsetId]
        );
    }

    /** @return array<string,mixed>|null */
    public function buscarCampania(int $campaniaId): ?array
    {
        return $this->db->selectOne(
            'SELECT c.id, c.meta_campaign_id, c.nombre, c.objetivo, c.estado,
                    c.fecha_inicio, c.fecha_fin, c.presupuesto_diario, c.presupuesto_total,
                    c.cuenta_publicitaria_id, cp.nombre AS cuenta_nombre, cp.moneda
               FROM campanias c
               JOIN cuentas_publicitarias cp ON cp.id = c.cuenta_publicitaria_id
              WHERE c.id = :id',
            ['id' => $campaniaId]
        );
    }
}
