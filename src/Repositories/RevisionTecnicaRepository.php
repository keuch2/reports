<?php

declare(strict_types=1);

namespace MisterCo\Reports\Repositories;

use MisterCo\Reports\Core\Database;

/**
 * Revisiones técnicas de sitios web (velocidad, 404 y enlaces rotos): la
 * revisión, su cola de URLs a comprobar y el resultado para el informe.
 */
final class RevisionTecnicaRepository
{
    /** Respuestas de sitios externos que bloquean robots: no se pueden verificar, no son enlaces rotos. */
    public const ESTADOS_NO_VERIFICABLES = [401, 403, 405, 406, 429, 999];

    /** Revisiones que se conservan por dominio (las anteriores se borran con sus URLs). */
    private const CONSERVAR = 3;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param list<array{url:string, estado:string}> $velocidad */
    public function crear(string $dominio, string $urlInicio, ?int $clienteId, ?int $usuarioId, array $velocidad): int
    {
        $this->db->execute(
            'INSERT INTO revisiones_tecnicas (dominio, url_inicio, cliente_id, iniciada_por_usuario_id, velocidad)
                  VALUES (:d, :u, :c, :us, :v)',
            ['d' => $dominio, 'u' => $urlInicio, 'c' => $clienteId, 'us' => $usuarioId, 'v' => json_encode($velocidad, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
        );

        return $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        $fila = $this->db->selectOne('SELECT * FROM revisiones_tecnicas WHERE id = :id', ['id' => $id]);
        if ($fila !== null) {
            $fila['velocidad'] = json_decode((string) ($fila['velocidad'] ?? '[]'), true) ?: [];
        }

        return $fila;
    }

    /** Revisión en curso del dominio iniciada hace menos de 20 minutos (después se da por abandonada). */
    public function enCurso(string $dominio): ?array
    {
        return $this->db->selectOne(
            "SELECT id, iniciada_en FROM revisiones_tecnicas
              WHERE dominio = :d AND estado = 'en_curso' AND iniciada_en > DATE_SUB(NOW(), INTERVAL 20 MINUTE)
              ORDER BY id DESC LIMIT 1",
            ['d' => $dominio]
        );
    }

    /** Minutos desde la última revisión completada del dominio (null si nunca se revisó). */
    public function minutosDesdeLaUltima(string $dominio): ?int
    {
        $fila = $this->db->selectOne(
            "SELECT TIMESTAMPDIFF(MINUTE, MAX(finalizada_en), NOW()) AS minutos FROM revisiones_tecnicas
              WHERE dominio = :d AND estado = 'completada'",
            ['d' => $dominio]
        );

        return isset($fila['minutos']) ? (int) $fila['minutos'] : null;
    }

    /** @param list<array<string, mixed>> $velocidad */
    public function guardarVelocidad(int $id, array $velocidad): void
    {
        $this->db->execute('UPDATE revisiones_tecnicas SET velocidad = :v WHERE id = :id', [
            'id' => $id, 'v' => json_encode($velocidad, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /**
     * Encola URLs; las repetidas suman una aparición.
     *
     * @param list<array{url:string, tipo:string, encontrada_en:?string, texto:?string, profundidad:int}> $urls
     */
    public function encolar(int $revisionId, array $urls): void
    {
        foreach ($urls as $u) {
            $this->db->execute(
                'INSERT INTO revision_tecnica_urls (revision_id, url, url_hash, tipo, encontrada_en, texto_enlace, profundidad)
                      VALUES (:r, :u, :h, :t, :e, :x, :p)
                      ON DUPLICATE KEY UPDATE apariciones = apariciones + 1',
                [
                    'r' => $revisionId, 'u' => mb_substr($u['url'], 0, 2048), 'h' => sha1($u['url']), 't' => $u['tipo'],
                    'e' => $u['encontrada_en'] !== null ? mb_substr($u['encontrada_en'], 0, 2048) : null,
                    'x' => $u['texto'] !== null && $u['texto'] !== '' ? mb_substr($u['texto'], 0, 255) : null,
                    'p' => $u['profundidad'],
                ]
            );
        }
    }

    /** @return array<string, int> Cantidad encolada por tipo. */
    public function contarPorTipo(int $revisionId): array
    {
        $r = ['pagina' => 0, 'externo' => 0];
        foreach ($this->db->select('SELECT tipo, COUNT(*) AS n FROM revision_tecnica_urls WHERE revision_id = :r GROUP BY tipo', ['r' => $revisionId]) as $f) {
            $r[$f['tipo']] = (int) $f['n'];
        }

        return $r;
    }

    /** @return array{revisadas:int, pendientes:int} */
    public function avance(int $revisionId): array
    {
        $f = $this->db->selectOne(
            'SELECT COALESCE(SUM(revisada = 1), 0) AS revisadas, COALESCE(SUM(revisada = 0), 0) AS pendientes
               FROM revision_tecnica_urls WHERE revision_id = :r',
            ['r' => $revisionId]
        );

        return ['revisadas' => (int) ($f['revisadas'] ?? 0), 'pendientes' => (int) ($f['pendientes'] ?? 0)];
    }

    /**
     * Próximas URLs a comprobar: primero las páginas del sitio menos profundas.
     *
     * @return list<array<string, mixed>>
     */
    public function pendientes(int $revisionId, int $limite): array
    {
        return $this->db->select(
            "SELECT id, url, tipo, profundidad FROM revision_tecnica_urls
              WHERE revision_id = :r AND revisada = 0
              ORDER BY tipo = 'externo', profundidad, id LIMIT " . max(1, $limite),
            ['r' => $revisionId]
        );
    }

    public function marcarRevisada(int $id, ?int $estadoHttp, ?string $error, ?int $tiempoMs): void
    {
        $this->db->execute(
            'UPDATE revision_tecnica_urls SET revisada = 1, estado_http = :e, error = :x, tiempo_ms = :t WHERE id = :id',
            ['id' => $id, 'e' => $estadoHttp, 'x' => $error !== null ? mb_substr($error, 0, 255) : null, 't' => $tiempoMs]
        );
    }

    /** Descarta lo que quedó sin revisar (se alcanzó el límite de la revisión). */
    public function descartarPendientes(int $revisionId): void
    {
        $this->db->execute('DELETE FROM revision_tecnica_urls WHERE revision_id = :r AND revisada = 0', ['r' => $revisionId]);
    }

    public function finalizar(int $id, string $estado, ?string $error = null): void
    {
        $this->db->execute(
            'UPDATE revisiones_tecnicas SET estado = :e, error_mensaje = :x, finalizada_en = NOW() WHERE id = :id',
            ['id' => $id, 'e' => $estado, 'x' => $error !== null ? mb_substr($error, 0, 500) : null]
        );
        $fila = $this->db->selectOne('SELECT dominio FROM revisiones_tecnicas WHERE id = :id', ['id' => $id]);
        if ($fila !== null) {
            // Se conservan las últimas revisiones del dominio; las anteriores se borran con sus URLs.
            $viejas = array_slice(array_column($this->db->select(
                'SELECT id FROM revisiones_tecnicas WHERE dominio = :d ORDER BY id DESC',
                ['d' => $fila['dominio']]
            ), 'id'), self::CONSERVAR);
            foreach ($viejas as $vieja) {
                $this->db->execute('DELETE FROM revisiones_tecnicas WHERE id = :id', ['id' => (int) $vieja]);
            }
        }
    }

    /**
     * Última revisión completada del dominio, lista para el informe (o null).
     *
     * @return array<string, mixed>|null
     */
    public function resultado(string $dominio): ?array
    {
        $rev = $this->db->selectOne(
            "SELECT id FROM revisiones_tecnicas WHERE dominio = :d AND estado = 'completada' ORDER BY id DESC LIMIT 1",
            ['d' => $dominio]
        );
        if ($rev === null) {
            return null;
        }
        $revision = $this->buscar((int) $rev['id']);
        $id = (int) $revision['id'];
        $noVerificables = implode(',', self::ESTADOS_NO_VERIFICABLES);

        $conteo = ['pagina' => 0, 'externo' => 0, 'no_verificables' => 0];
        foreach ($this->db->select(
            "SELECT tipo, COUNT(*) AS n, SUM(tipo = 'externo' AND estado_http IN ({$noVerificables})) AS nv
               FROM revision_tecnica_urls WHERE revision_id = :r AND revisada = 1 GROUP BY tipo",
            ['r' => $id]
        ) as $f) {
            $conteo[$f['tipo']] = (int) $f['n'];
            $conteo['no_verificables'] += (int) $f['nv'];
        }

        // Rotas: 4xx/5xx o sin respuesta; en sitios externos no cuentan los que bloquean robots.
        $rotos = $this->db->select(
            "SELECT url, tipo, estado_http, error, encontrada_en, texto_enlace, apariciones FROM revision_tecnica_urls
              WHERE revision_id = :r AND revisada = 1
                AND (estado_http IS NULL OR estado_http >= 400)
                AND NOT (tipo = 'externo' AND COALESCE(estado_http, 0) IN ({$noVerificables}))
              ORDER BY tipo = 'externo', estado_http IS NULL, estado_http, apariciones DESC LIMIT 100",
            ['r' => $id]
        );
        $lentas = $this->db->select(
            "SELECT url, tiempo_ms FROM revision_tecnica_urls
              WHERE revision_id = :r AND tipo = 'pagina' AND revisada = 1 AND estado_http BETWEEN 200 AND 299 AND tiempo_ms >= 1500
              ORDER BY tiempo_ms DESC LIMIT 15",
            ['r' => $id]
        );
        // La página de inicio (primera encolada): si falla, el sitio entero puede estar caído o bloqueando.
        $inicio = $this->db->selectOne(
            "SELECT estado_http, error FROM revision_tecnica_urls WHERE revision_id = :r AND profundidad = 0 ORDER BY id LIMIT 1",
            ['r' => $id]
        );
        $tiempo = $this->db->selectOne(
            "SELECT AVG(tiempo_ms) AS medio FROM revision_tecnica_urls
              WHERE revision_id = :r AND tipo = 'pagina' AND revisada = 1 AND estado_http BETWEEN 200 AND 299",
            ['r' => $id]
        );

        return [
            'id' => $id,
            'url_inicio' => (string) $revision['url_inicio'],
            'finalizada_en' => (string) $revision['finalizada_en'],
            'velocidad' => array_values(array_filter($revision['velocidad'], static fn ($v) => ($v['estado'] ?? '') === 'ok')),
            'velocidad_errores' => array_values(array_filter($revision['velocidad'], static fn ($v) => ($v['estado'] ?? '') === 'error')),
            'paginas_revisadas' => $conteo['pagina'],
            'externos_revisados' => $conteo['externo'],
            'no_verificables' => $conteo['no_verificables'],
            'rotos' => $rotos,
            'rotos_internos' => count(array_filter($rotos, static fn ($r) => $r['tipo'] === 'pagina')),
            'rotos_externos' => count(array_filter($rotos, static fn ($r) => $r['tipo'] === 'externo')),
            'lentas' => $lentas,
            'inicio_con_error' => $inicio !== null && ($inicio['estado_http'] === null || (int) $inicio['estado_http'] >= 400) ? $inicio : null,
            'tiempo_medio_ms' => isset($tiempo['medio']) ? (int) round((float) $tiempo['medio']) : null,
        ];
    }
}
