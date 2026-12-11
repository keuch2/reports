<?php

declare(strict_types=1);

namespace MisterCo\Reports\Controllers\Admin;

use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Core\Session;
use MisterCo\Reports\Core\View;
use MisterCo\Reports\Domain\Usuario;
use MisterCo\Reports\Repositories\ConexionRepository;
use MisterCo\Reports\Repositories\CuentaPublicitariaRepository;
use MisterCo\Reports\Repositories\RedesSocialesRepository;
use MisterCo\Reports\Services\AuditService;
use MisterCo\Reports\Services\Meta\MetaApiException;
use MisterCo\Reports\Services\Meta\MetaOAuthService;
use MisterCo\Reports\Services\Meta\MetaTokenService;
use MisterCo\Reports\Services\Meta\RedesSocialesService;

final class MetaConexionController
{
    private const SESSION_OAUTH_STATE = 'meta_oauth_state';

    public function __construct(private readonly Container $container)
    {
    }

    public function mostrar(Request $request): Response
    {
        $view = $this->container->get(View::class);
        $session = $this->container->get(Session::class);
        $tokenService = $this->container->get(MetaTokenService::class);
        $oauth = $this->container->get(MetaOAuthService::class);

        $conexiones = $tokenService->conexiones();
        $cuentas = $this->container->get(CuentaPublicitariaRepository::class)->listarTodas();
        $paginas = $this->container->get(RedesSocialesRepository::class)->listarPaginas();
        $contar = static fn (array $filas, int $id): int => count(array_filter($filas, static fn ($f) => (int) $f['conexion_id'] === $id));
        foreach ($conexiones as $i => $c) {
            $conexiones[$i]['cuentas'] = $contar($cuentas, (int) $c['id']);
            $conexiones[$i]['paginas'] = $contar($paginas, (int) $c['id']);
            $conexiones[$i]['dias_vencimiento'] = ConexionRepository::diasHastaVencimiento($c);
        }

        return Response::html($view->render('admin/meta_conexion', [
            'usuario' => $request->attributes['usuario'],
            'titulo' => 'Conexiones de Meta',
            'conexiones' => $conexiones,
            'oauth_disponible' => $oauth->configurado(),
            'oauth_redirect_uri' => $oauth->redirectUri(),
            'cuentas' => $cuentas,
            'paginas' => $paginas,
            'error' => $session->getFlash('error'),
            'success' => $session->getFlash('success'),
        ]));
    }

    /** Arranca el flujo OAuth: genera state anti-CSRF y redirige al diálogo de Facebook. */
    public function oauthIniciar(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        $oauth = $this->container->get(MetaOAuthService::class);

        if (!$oauth->configurado()) {
            $session->flash('error', 'La App de Meta no está configurada (META_APP_ID / META_APP_SECRET).');

            return Response::redirect('/admin/meta');
        }

        $state = bin2hex(random_bytes(24));
        $session->set(self::SESSION_OAUTH_STATE, $state);

        return Response::redirect($oauth->urlAutorizacion($state));
    }

    /** Callback del diálogo de Facebook: valida state, canjea el code y guarda el token. */
    public function oauthCallback(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];

        // Usuario canceló o Meta devolvió error.
        $errorMeta = (string) $request->input('error', '');
        if ($errorMeta !== '') {
            $descripcion = (string) $request->input('error_description', $errorMeta);
            $session->flash('error', 'Conexión cancelada o rechazada: ' . $descripcion);

            return Response::redirect('/admin/meta');
        }

        // Anti-CSRF: el state debe coincidir con el generado al iniciar.
        $stateEsperado = (string) $session->get(self::SESSION_OAUTH_STATE, '');
        $session->forget(self::SESSION_OAUTH_STATE);
        $stateRecibido = (string) $request->input('state', '');
        if ($stateEsperado === '' || !hash_equals($stateEsperado, $stateRecibido)) {
            $session->flash('error', 'La sesión de conexión expiró o el state no coincide. Probá de nuevo.');

            return Response::redirect('/admin/meta');
        }

        $code = (string) $request->input('code', '');
        if ($code === '') {
            $session->flash('error', 'Meta no devolvió el código de autorización.');

            return Response::redirect('/admin/meta');
        }

        $oauth = $this->container->get(MetaOAuthService::class);
        $tokenService = $this->container->get(MetaTokenService::class);

        try {
            ['token' => $token, 'expira_en' => $expiraEn] = $oauth->intercambiarCodigo($code);
            $cuentasMeta = $tokenService->clienteCon($token)->validarTokenYListarCuentas();
            $conexionId = $tokenService->guardarConexion($token, $usuario->id, $expiraEn);
        } catch (MetaApiException $e) {
            $session->flash('error', 'No se pudo completar la conexión: ' . $e->getMessage());

            return Response::redirect('/admin/meta');
        }

        $conexion = $tokenService->conexion($conexionId);
        $this->container->get(AuditService::class)->registrar(
            'meta.oauth_conectado', $usuario, $request->ip, $request->userAgent, 'meta_conexion', (string) $conexionId,
            [
                'usuario_meta' => $conexion['nombre'] ?? null,
                'cuentas_descubiertas' => count($cuentasMeta),
                'vence_en' => $expiraEn?->format('Y-m-d'),
            ]
        );

        $importadas = $this->sincronizarCuentas($cuentasMeta, $conexionId);
        $tokenService->marcarSincronizada($conexionId);

        $vence = $expiraEn !== null ? ' El acceso vence el ' . $expiraEn->format('d/m/Y') . '.' : '';
        $quien = $conexion !== null ? " ({$conexion['nombre']})" : '';
        $session->flash('success', "Usuario de Facebook conectado{$quien}. Se sincronizaron {$importadas} cuentas publicitarias{$this->sincronizarRedes($conexionId)}.{$vence}");

        return Response::redirect('/admin/meta');
    }

    public function conectar(Request $request): Response
    {
        $token = trim((string) $request->input('token', ''));
        $session = $this->container->get(Session::class);
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];

        if ($token === '') {
            $session->flash('error', 'Pegá un token válido de System User.');

            return Response::redirect('/admin/meta');
        }

        $tokenService = $this->container->get(MetaTokenService::class);

        try {
            $cuentasMeta = $tokenService->clienteCon($token)->validarTokenYListarCuentas();
            $conexionId = $tokenService->guardarConexion($token, $usuario->id);
        } catch (MetaApiException $e) {
            $session->flash('error', 'Token inválido o sin permisos: ' . $e->getMessage());

            return Response::redirect('/admin/meta');
        }

        $this->container->get(AuditService::class)->registrar(
            'meta.token_conectado', $usuario, $request->ip, $request->userAgent, 'meta_conexion', (string) $conexionId,
            ['cuentas_descubiertas' => count($cuentasMeta)]
        );

        $importadas = $this->sincronizarCuentas($cuentasMeta, $conexionId);
        $tokenService->marcarSincronizada($conexionId);

        $session->flash('success', "Token válido. Se sincronizaron {$importadas} cuentas publicitarias{$this->sincronizarRedes($conexionId)}.");

        return Response::redirect('/admin/meta');
    }

    /**
     * Vuelve a buscar las cuentas publicitarias y páginas de una conexión
     * (`conexion_id`) o de todas.
     */
    public function sincronizar(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        $tokenService = $this->container->get(MetaTokenService::class);
        $conexionId = (int) $request->input('conexion_id', 0);

        $conexiones = $tokenService->conexiones();
        if ($conexionId > 0) {
            $conexiones = array_values(array_filter($conexiones, static fn ($c) => (int) $c['id'] === $conexionId));
        }
        if ($conexiones === []) {
            $session->flash('error', 'No hay ninguna conexión con Meta para sincronizar.');

            return Response::redirect('/admin/meta');
        }

        $cuentas = 0;
        $errores = [];
        foreach ($conexiones as $c) {
            $id = (int) $c['id'];
            try {
                $cuentasMeta = $tokenService->clienteDeConexion($id)->validarTokenYListarCuentas();
                $cuentas += $this->sincronizarCuentas($cuentasMeta, $id);
                $tokenService->marcarSincronizada($id);
            } catch (MetaApiException $e) {
                $errores[] = $c['nombre'] . ': ' . $this->mensajeError($e);
            }
        }

        if (count($errores) === count($conexiones)) {
            $session->flash('error', 'No se pudo sincronizar: ' . implode(' · ', $errores));

            return Response::redirect('/admin/meta');
        }

        $redes = $this->sincronizarRedes($conexionId > 0 ? $conexionId : null);
        $mensaje = "Se sincronizaron {$cuentas} cuentas publicitarias{$redes}.";
        if ($errores !== []) {
            $session->flash('error', $mensaje . ' Con problemas: ' . implode(' · ', $errores));
        } else {
            $session->flash('success', $mensaje);
        }

        return Response::redirect('/admin/meta');
    }

    public function desconectar(Request $request): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];
        $session = $this->container->get(Session::class);
        $tokenService = $this->container->get(MetaTokenService::class);

        $conexion = $tokenService->conexion((int) $request->input('conexion_id', 0));
        if ($conexion === null) {
            $session->flash('error', 'Esa conexión ya no existe.');

            return Response::redirect('/admin/meta');
        }

        $tokenService->borrarConexion((int) $conexion['id']);
        $this->container->get(AuditService::class)->registrar(
            'meta.token_desconectado', $usuario, $request->ip, $request->userAgent, 'meta_conexion', (string) $conexion['id'],
            ['usuario_meta' => $conexion['nombre']]
        );
        $session->flash('success', "Se desconectó {$conexion['nombre']}. Sus datos importados se conservan.");

        return Response::redirect('/admin/meta');
    }

    /**
     * Sincroniza también las páginas de Facebook e Instagram. Si el token no
     * tiene esos permisos no se corta la conexión: se avisa en el mensaje.
     */
    private function sincronizarRedes(?int $conexionId): string
    {
        try {
            $r = $this->container->get(RedesSocialesService::class)->sincronizar($conexionId);
            $avisos = $r['avisos'] !== [] ? ' (no se pudieron sincronizar las de ' . implode(' · ', $r['avisos']) . ')' : '';

            return ", {$r['paginas']} páginas de Facebook y {$r['instagram']} cuentas de Instagram{$avisos}";
        } catch (MetaApiException $e) {
            return ' (las páginas de Facebook e Instagram no se pudieron sincronizar: ' . $e->getMessage() . ')';
        }
    }

    /**
     * Upsertea las cuentas publicitarias descubiertas con una conexión, que
     * queda como la conexión con la que se importan.
     *
     * @param list<array<string,mixed>> $cuentasMeta
     */
    private function sincronizarCuentas(array $cuentasMeta, int $conexionId): int
    {
        $cuentasRepo = $this->container->get(CuentaPublicitariaRepository::class);
        $importadas = 0;
        foreach ($cuentasMeta as $c) {
            $cuentasRepo->upsert(
                metaAccountId: (string) ($c['account_id'] ?? str_replace('act_', '', (string) ($c['id'] ?? ''))),
                nombre: (string) ($c['name'] ?? 'Sin nombre'),
                businessManagerId: isset($c['business']['id']) ? (string) $c['business']['id'] : null,
                estado: isset($c['account_status']) ? (string) $c['account_status'] : null,
                moneda: isset($c['currency']) ? (string) $c['currency'] : null,
                zonaHoraria: isset($c['timezone_name']) ? (string) $c['timezone_name'] : null,
                conexionId: $conexionId,
            );
            $importadas++;
        }

        return $importadas;
    }

    private function mensajeError(MetaApiException $e): string
    {
        return $e->esTokenInvalido()
            ? 'el acceso venció o fue revocado: reconectalo.'
            : $e->getMessage();
    }
}
