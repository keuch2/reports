<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\TransferStats;
use MisterCo\Reports\Repositories\RevisionTecnicaRepository;
use Psr\Http\Message\ResponseInterface;

/**
 * Funcionamiento técnico de un sitio: velocidad en celulares de sus páginas
 * clave (PageSpeed Insights) y un recorrido del sitio que comprueba sus
 * páginas y enlaces (404, errores del servidor, enlaces rotos a otros sitios,
 * páginas lentas).
 *
 * La revisión la conduce el navegador por tramos cortos (iniciar → una
 * medición de velocidad por página → lotes de enlaces → finalizar), para
 * mostrar el avance y no chocar con los tiempos máximos del servidor.
 */
final class RevisionTecnicaService
{
    /** Límites de una revisión: alcanzan para sitios institucionales y de catálogo. */
    private const MAX_PAGINAS = 150;
    private const MAX_EXTERNOS = 100;
    private const MAX_PROFUNDIDAD = 4;
    private const MAX_ENLACES_POR_PAGINA = 300;
    private const LOTE = 16;
    private const CONCURRENCIA = 8;
    private const MAX_BYTES_PAGINA = 3_000_000;

    /** Un cliente puede volver a revisar su sitio cada este tiempo (el admin, cuando quiera). */
    public const ESPERA_CLIENTE_MINUTOS = 60;

    private const PSI_URI = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
    private const AGENTE = 'Mozilla/5.0 (compatible; MisterCoReports/1.0; +revision-tecnica)';

    /** Extensiones que no son páginas: solo se comprueba que respondan, sin descargarlas. */
    private const EXT_ARCHIVOS = '/\.(pdf|jpe?g|png|gif|webp|svg|ico|zip|rar|7z|docx?|xlsx?|pptx?|csv|mp4|mov|avi|mp3|wav|webm|dwg|exe|dmg|apk|css|js|xml|json|txt)$/i';

    /** Redes sociales y botones de compartir: bloquean revisiones automáticas, no se pueden verificar. */
    private const HOSTS_NO_VERIFICABLES = '/(^|\.)(facebook\.com|fb\.com|fb\.me|instagram\.com|whatsapp\.com|wa\.me|linkedin\.com|twitter\.com|x\.com|tiktok\.com|t\.me|telegram\.me|pinterest\.[a-z.]+|threads\.net|youtube\.com|youtu\.be)$/i';

    private readonly Client $http;

    /** @var array<string, string|null> Motivo por el que un host no se puede consultar (caché por petición). */
    private array $hosts = [];

    public function __construct(
        private readonly RevisionTecnicaRepository $repo,
        private readonly AnaliticaWebService $analitica,
        private readonly string $pagespeedKey,
    ) {
        $this->http = new Client([
            'http_errors' => false,
            'timeout' => 12,
            'connect_timeout' => 6,
            'headers' => ['User-Agent' => self::AGENTE, 'Accept-Language' => 'es,en;q=0.8'],
        ]);
    }

    /**
     * Crea la revisión del sitio del cliente (el de la propiedad o sitio
     * elegidos) con su página de inicio y sus páginas más visitadas.
     *
     * @return array{revision_id:int, sitio:string, velocidad:int}
     */
    public function iniciar(int $clienteId, int $usuarioId, bool $esAdmin, ?int $propiedadId, ?int $sitioId): array
    {
        $objetivo = $this->analitica->objetivoRevision($clienteId, $propiedadId, $sitioId);
        if ($objetivo === null) {
            throw new RevisionTecnicaException('No se pudo saber la dirección del sitio: hace falta una propiedad de Analytics con datos o un sitio de Search Console asignado.');
        }
        $dominio = $objetivo['dominio'];
        if ($this->repo->enCurso($dominio) !== null) {
            throw new RevisionTecnicaException('Ya hay una revisión de este sitio en curso. Esperá a que termine (unos minutos) y recargá la página.');
        }
        if (!$esAdmin) {
            $minutos = $this->repo->minutosDesdeLaUltima($dominio);
            if ($minutos !== null && $minutos < self::ESPERA_CLIENTE_MINUTOS) {
                throw new RevisionTecnicaException(sprintf('El sitio se revisó hace %d min. Se puede volver a revisar en %d min.', $minutos, self::ESPERA_CLIENTE_MINUTOS - $minutos));
            }
        }
        $motivo = $this->motivoNoPermitida($objetivo['url']);
        if ($motivo !== null) {
            throw new RevisionTecnicaException('No se puede revisar ' . $objetivo['url'] . ': ' . $motivo . '.');
        }

        $velocidad = array_map(static fn (string $u) => ['url' => $u, 'estado' => 'pendiente'], $objetivo['paginas']);
        $id = $this->repo->crear($dominio, $objetivo['url'], $clienteId, $usuarioId, $velocidad);
        $this->repo->encolar($id, array_map(static fn (string $u, int $i) => [
            'url' => $u, 'tipo' => 'pagina', 'encontrada_en' => null, 'texto' => null, 'profundidad' => $i === 0 ? 0 : 1,
        ], $objetivo['paginas'], array_keys($objetivo['paginas'])));

        return ['revision_id' => $id, 'sitio' => $objetivo['url'], 'velocidad' => count($velocidad)];
    }

    /**
     * Mide con PageSpeed Insights (celular) la página número $indice de la
     * revisión. Un error queda anotado en esa página y no corta la revisión.
     *
     * @param array<string, mixed> $revision
     * @return array<string, mixed>
     */
    public function medirVelocidad(array $revision, int $indice): array
    {
        $velocidad = $revision['velocidad'];
        if (!isset($velocidad[$indice]['url'])) {
            throw new RevisionTecnicaException('Página fuera de la revisión.');
        }
        @set_time_limit(120);
        $url = (string) $velocidad[$indice]['url'];
        try {
            $velocidad[$indice] = ['url' => $url, 'estado' => 'ok'] + $this->pagespeed($url);
        } catch (RevisionTecnicaException $e) {
            $velocidad[$indice] = ['url' => $url, 'estado' => 'error', 'error' => $e->getMessage()];
        }
        // Se relee por si otro tramo guardó mientras PageSpeed respondía.
        $actual = $this->repo->buscar((int) $revision['id'])['velocidad'] ?? $velocidad;
        $actual[$indice] = $velocidad[$indice];
        $this->repo->guardarVelocidad((int) $revision['id'], $actual);

        return $velocidad[$indice];
    }

    /**
     * Comprueba un lote de URLs pendientes; de las páginas del sitio lee sus
     * enlaces y encola los nuevos (hasta los límites de la revisión).
     *
     * @param array<string, mixed> $revision
     * @return array{revisadas:int, pendientes:int, paginas:int, externos:int}
     */
    public function revisarLote(array $revision, int $limite = self::LOTE): array
    {
        @set_time_limit(90);
        $id = (int) $revision['id'];
        $dominio = (string) $revision['dominio'];
        $cantidad = $this->repo->contarPorTipo($id);
        $pendientes = $this->repo->pendientes($id, $limite);

        $estados = [];
        $tiempos = [];
        $finales = [];
        $resultados = [];
        $peticiones = function () use ($pendientes, &$estados, &$tiempos, &$finales, &$resultados, $dominio) {
            foreach ($pendientes as $k => $p) {
                $url = (string) $p['url'];
                $motivo = $this->motivoNoPermitida($url);
                if ($motivo !== null) {
                    $resultados[$k] = [null, $motivo === 'dominio inexistente' ? 'El dominio no existe' : 'Dirección no permitida'];
                    continue;
                }
                $esPagina = $p['tipo'] === 'pagina' && self::dominio((string) parse_url($url, PHP_URL_HOST)) === $dominio
                    && !preg_match(self::EXT_ARCHIVOS, (string) parse_url($url, PHP_URL_PATH));
                // Las opciones se arman acá (no dentro de la función flecha, que copiaría
                // $estados y $tiempos en lugar de usarlos por referencia).
                $opciones = [
                    'headers' => ['Accept' => $esPagina ? 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5' : '*/*'],
                    'allow_redirects' => ['max' => 5, 'track_redirects' => true, 'on_redirect' => function ($req, $resp, $uri) use ($k, &$finales): void {
                        $finales[$k] = (string) $uri;
                        if ($this->motivoNoPermitida((string) $uri) !== null) {
                            throw new \RuntimeException('Redirige a una dirección no permitida');
                        }
                    }],
                    // Con los encabezados alcanza para saber el estado: el cuerpo
                    // solo se descarga si es una página HTML del sitio.
                    'on_headers' => function (ResponseInterface $r) use ($k, $esPagina, &$estados): void {
                        $s = $r->getStatusCode();
                        if ($s >= 300 && $s < 400 && $r->hasHeader('Location')) {
                            return;
                        }
                        $estados[$k] = $s;
                        $html = str_contains(strtolower($r->getHeaderLine('Content-Type')), 'html');
                        if (!$esPagina || !$html || $s >= 400 || (int) $r->getHeaderLine('Content-Length') > self::MAX_BYTES_PAGINA) {
                            throw new \RuntimeException('cortar');
                        }
                    },
                    'on_stats' => function (TransferStats $s) use ($k, &$tiempos): void {
                        $tiempos[$k] = ($tiempos[$k] ?? 0) + (int) round(((float) $s->getTransferTime()) * 1000);
                    },
                ];
                yield $k => fn () => $this->http->requestAsync('GET', $url, $opciones);
            }
        };

        (new Pool($this->http, $peticiones(), [
            'concurrency' => self::CONCURRENCIA,
            'fulfilled' => function (ResponseInterface $r, $k) use (&$resultados, &$finales, $pendientes): void {
                $historial = $r->getHeader('X-Guzzle-Redirect-History');
                $finales[$k] = $historial !== [] ? (string) end($historial) : (string) $pendientes[$k]['url'];
                $resultados[$k] = [$r->getStatusCode(), null, (string) $r->getBody()];
            },
            'rejected' => function ($motivo, $k) use (&$resultados, &$estados): void {
                if (isset($estados[$k])) {
                    $resultados[$k] = [$estados[$k], null];

                    return;
                }
                if ($motivo instanceof RequestException && $motivo->getResponse() !== null) {
                    $resultados[$k] = [$motivo->getResponse()->getStatusCode(), null];

                    return;
                }
                $resultados[$k] = [null, self::describirError($motivo)];
            },
        ]))->promise()->wait();

        $nuevas = [];
        foreach ($pendientes as $k => $p) {
            [$estado, $error, $cuerpo] = ($resultados[$k] ?? [null, 'Sin respuesta']) + [2 => null];
            $base = $finales[$k] ?? (string) $p['url'];
            // Hosting con la cuenta suspendida (cPanel redirige todo a esta página).
            if (str_contains($base, 'suspendedpage')) {
                $error = 'El hosting suspendió el sitio';
            }
            $this->repo->marcarRevisada((int) $p['id'], $estado, $error, $tiempos[$k] ?? null);
            // Solo se leen los enlaces de páginas del sitio (no de otro dominio al que haya redirigido).
            if ($cuerpo !== null && $estado !== null && $estado < 300 && (int) $p['profundidad'] < self::MAX_PROFUNDIDAD
                && self::dominio((string) parse_url($base, PHP_URL_HOST)) === $dominio) {
                foreach ($this->enlaces($cuerpo, $base) as $enlace) {
                    $host = (string) parse_url($enlace['url'], PHP_URL_HOST);
                    $interno = self::dominio($host) === $dominio;
                    if (!$interno && preg_match(self::HOSTS_NO_VERIFICABLES, $host)) {
                        continue;
                    }
                    $tipo = $interno ? 'pagina' : 'externo';
                    $clave = sha1($enlace['url']);
                    if (isset($nuevas[$clave])) {
                        continue;
                    }
                    if ($cantidad[$tipo] >= ($interno ? self::MAX_PAGINAS : self::MAX_EXTERNOS)) {
                        continue;
                    }
                    $nuevas[$clave] = ['url' => $enlace['url'], 'tipo' => $tipo, 'encontrada_en' => $base, 'texto' => $enlace['texto'], 'profundidad' => (int) $p['profundidad'] + 1];
                    $cantidad[$tipo]++;
                }
            }
        }
        // Las ya encoladas solo suman una aparición (no ocupan otro lugar).
        $this->repo->encolar($id, array_values($nuevas));
        $cantidad = $this->repo->contarPorTipo($id);
        $avance = $this->repo->avance($id);

        return $avance + ['paginas' => $cantidad['pagina'], 'externos' => $cantidad['externo']];
    }

    /** @param array<string, mixed> $revision */
    public function finalizar(array $revision): void
    {
        $this->repo->descartarPendientes((int) $revision['id']);
        $this->repo->finalizar((int) $revision['id'], 'completada');
    }

    // --- PageSpeed Insights ---------------------------------------------------

    /** @return array<string, mixed> */
    private function pagespeed(string $url): array
    {
        $query = ['url' => $url, 'strategy' => 'mobile', 'category' => 'performance', 'locale' => 'es'];
        if ($this->pagespeedKey !== '') {
            $query['key'] = $this->pagespeedKey;
        }
        try {
            $resp = $this->http->get(self::PSI_URI, ['query' => $query, 'timeout' => 100, 'headers' => ['User-Agent' => 'MisterCoReports/1.0']]);
        } catch (\Throwable $e) {
            throw new RevisionTecnicaException('PageSpeed no respondió a tiempo.');
        }
        $json = json_decode((string) $resp->getBody(), true);
        if ($resp->getStatusCode() !== 200 || !isset($json['lighthouseResult'])) {
            $mensaje = (string) ($json['error']['message'] ?? ('PageSpeed respondió ' . $resp->getStatusCode()));
            if ($resp->getStatusCode() === 429) {
                $mensaje = 'Se alcanzó el límite de consultas de PageSpeed' . ($this->pagespeedKey === '' ? ' (configurá GOOGLE_PAGESPEED_KEY)' : '') . '.';
            }
            throw new RevisionTecnicaException(mb_substr($mensaje, 0, 200));
        }

        $lh = $json['lighthouseResult'];
        $audits = $lh['audits'] ?? [];
        $num = static fn (string $a): ?float => isset($audits[$a]['numericValue']) ? (float) $audits[$a]['numericValue'] : null;

        // Datos reales de usuarios de Chrome (si el sitio tiene tráfico suficiente).
        $campo = null;
        $exp = $json['loadingExperience'] ?? [];
        if (isset($exp['metrics']) && $exp['metrics'] !== []) {
            $p = static fn (string $m): ?float => isset($exp['metrics'][$m]['percentile']) ? (float) $exp['metrics'][$m]['percentile'] : null;
            $cls = $p('CUMULATIVE_LAYOUT_SHIFT_SCORE');
            $campo = [
                'categoria' => (string) ($exp['overall_category'] ?? ''),
                'de_todo_el_sitio' => ($exp['origin_fallback'] ?? false) === true,
                'lcp_ms' => $p('LARGEST_CONTENTFUL_PAINT_MS'),
                'inp_ms' => $p('INTERACTION_TO_NEXT_PAINT'),
                'cls' => $cls !== null ? $cls / 100 : null,
            ];
        }

        // Mejoras sugeridas: auditorías de rendimiento que fallan, por ahorro estimado.
        $mejoras = [];
        foreach ($lh['categories']['performance']['auditRefs'] ?? [] as $ref) {
            $a = $audits[$ref['id']] ?? null;
            if ($a === null || in_array($ref['group'] ?? '', ['metrics', 'hidden'], true) || !isset($a['score']) || $a['score'] === null || (float) $a['score'] >= 0.9) {
                continue;
            }
            $ahorros = array_filter($a['metricSavings'] ?? [], static fn ($v, $m) => $m !== 'CLS' && is_numeric($v), ARRAY_FILTER_USE_BOTH);
            $ahorro = (float) ($a['details']['overallSavingsMs'] ?? ($ahorros !== [] ? max($ahorros) : 0));
            $mejoras[] = ['titulo' => trim(str_replace('`', '', (string) $a['title'])), 'ahorro_ms' => (int) round($ahorro)];
        }
        usort($mejoras, static fn ($x, $y) => $y['ahorro_ms'] <=> $x['ahorro_ms']);

        return [
            'puntaje' => isset($lh['categories']['performance']['score']) ? (int) round((float) $lh['categories']['performance']['score'] * 100) : null,
            'fcp_ms' => $num('first-contentful-paint'),
            'lcp_ms' => $num('largest-contentful-paint'),
            'tbt_ms' => $num('total-blocking-time'),
            'cls' => $num('cumulative-layout-shift'),
            'si_ms' => $num('speed-index'),
            'peso_kb' => ($b = $num('total-byte-weight')) !== null ? (int) round($b / 1024) : null,
            'campo' => $campo,
            'mejoras' => array_slice($mejoras, 0, 5),
        ];
    }

    // --- Recorrido -----------------------------------------------------------

    /**
     * Enlaces http(s) de una página, absolutos y sin #fragmento.
     *
     * @return list<array{url:string, texto:string}>
     */
    private function enlaces(string $html, string $urlPagina): array
    {
        if (trim($html) === '') {
            return [];
        }
        $doc = new \DOMDocument();
        $previo = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        try {
            $base = new Uri($urlPagina);
            foreach ($doc->getElementsByTagName('base') as $b) {
                $href = trim((string) $b->getAttribute('href'));
                if ($href !== '') {
                    $base = UriResolver::resolve($base, new Uri($href));
                }
                break;
            }
        } catch (\Throwable) {
            return [];
        }

        $vistos = [];
        $enlaces = [];
        foreach ($doc->getElementsByTagName('a') as $a) {
            $href = trim((string) $a->getAttribute('href'));
            if ($href === '' || $href[0] === '#' || preg_match('/^(javascript|mailto|tel|sms|whatsapp|data|callto|skype|viber|fb-messenger):/i', $href)) {
                continue;
            }
            try {
                $uri = UriResolver::resolve($base, new Uri($href))->withFragment('');
            } catch (\Throwable) {
                continue;
            }
            if (!in_array(strtolower($uri->getScheme()), ['http', 'https'], true) || $uri->getHost() === '') {
                continue;
            }
            // Rutas internas de Cloudflare (p. ej. correos protegidos que se arman con JavaScript).
            if (str_starts_with($uri->getPath(), '/cdn-cgi/')) {
                continue;
            }
            $url = (string) $uri->withHost(strtolower($uri->getHost()));
            if (isset($vistos[$url])) {
                continue;
            }
            $vistos[$url] = true;
            $texto = trim((string) preg_replace('/\s+/u', ' ', $a->textContent));
            if ($texto === '') {
                foreach ($a->getElementsByTagName('img') as $img) {
                    $texto = trim((string) $img->getAttribute('alt'));
                    break;
                }
            }
            $enlaces[] = ['url' => $url, 'texto' => mb_substr($texto, 0, 120)];
            if (count($enlaces) >= self::MAX_ENLACES_POR_PAGINA) {
                break;
            }
        }

        return $enlaces;
    }

    /**
     * Por qué no se debe consultar una URL (null si se puede): solo http(s) a
     * direcciones públicas, nunca a la red interna del servidor.
     */
    private function motivoNoPermitida(string $url): ?string
    {
        $partes = parse_url($url);
        if (!is_array($partes) || !in_array(strtolower($partes['scheme'] ?? ''), ['http', 'https'], true) || empty($partes['host'])) {
            return 'dirección inválida';
        }
        if (isset($partes['port']) && !in_array((int) $partes['port'], [80, 443, 8080, 8443], true)) {
            return 'puerto no permitido';
        }
        $host = strtolower(trim($partes['host'], '[]'));
        if (array_key_exists($host, $this->hosts)) {
            return $this->hosts[$host];
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);
        $motivo = null;
        if ($ips === []) {
            $motivo = 'dominio inexistente';
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                $motivo = 'dirección privada';
                break;
            }
        }

        return $this->hosts[$host] = $motivo;
    }

    private static function describirError(mixed $motivo): string
    {
        $texto = $motivo instanceof \Throwable ? $motivo->getMessage() : (string) $motivo;

        return match (true) {
            str_contains($texto, 'no permitida') => 'Redirige a una dirección no permitida',
            (bool) preg_match('/resolve host/i', $texto) => 'El dominio no existe',
            (bool) preg_match('/timed? ?out|Operation timed/i', $texto) => 'No responde (tiempo agotado)',
            (bool) preg_match('/SSL|certificate/i', $texto) => 'Certificado de seguridad inválido',
            (bool) preg_match('/redirects/i', $texto) => 'Demasiadas redirecciones',
            $motivo instanceof ConnectException => 'No se pudo conectar',
            default => 'No responde',
        };
    }

    public static function dominio(string $host): string
    {
        return (string) preg_replace('/^www\./', '', strtolower($host));
    }
}
