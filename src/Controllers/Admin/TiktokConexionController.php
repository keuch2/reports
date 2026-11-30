<?php

declare(strict_types=1);

namespace MisterCo\Reports\Controllers\Admin;

use MisterCo\Reports\Core\Container;
use MisterCo\Reports\Core\Request;
use MisterCo\Reports\Core\Response;
use MisterCo\Reports\Core\Session;
use MisterCo\Reports\Core\View;
use MisterCo\Reports\Domain\Usuario;
use MisterCo\Reports\Repositories\ImportacionTiktokRepository;
use MisterCo\Reports\Repositories\TiktokAdsRepository;
use MisterCo\Reports\Services\AuditService;
use MisterCo\Reports\Services\Tiktok\TiktokApiException;
use MisterCo\Reports\Services\Tiktok\TiktokImportacionService;
use MisterCo\Reports\Services\Tiktok\TiktokOAuthService;
use MisterCo\Reports\Services\Tiktok\TiktokTokenService;
use Throwable;

/**
 * Conexión con TikTok for Business (OAuth), sincronización de cuentas
 * publicitarias e importación on-demand de TikTok Ads.
 *
 * La importación la conduce el navegador por tramos (iniciar → tramo → … →
 * finalizar), como Facebook/Instagram: cada paso es una petición JSON corta.
 */
final class TiktokConexionController
{
    private const SESSION_OAUTH_STATE = 'tiktok_oauth_state';

    public function __construct(private readonly Container $container)
    {
    }

    public function mostrar(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        $oauth = $this->container->get(TiktokOAuthService::class);

        return Response::html($this->container->get(View::class)->render('admin/tiktok_conexion', [
            'usuario' => $request->attributes['usuario'],
            'titulo' => 'TikTok Ads',
            'tiene_token' => $this->container->get(TiktokTokenService::class)->tieneToken(),
            'oauth_disponible' => $oauth->configurado(),
            'oauth_redirect_uri' => $oauth->redirectUri(),
            'cuentas' => $this->container->get(TiktokAdsRepository::class)->listarCuentas(),
            'error' => $session->getFlash('error'),
            'success' => $session->getFlash('success'),
        ]));
    }

    /** Pestaña "TikTok Ads" de Importar: formulario y últimas importaciones. */
    public function mostrarImportar(Request $request): Response
    {
        return Response::html($this->container->get(View::class)->render('admin/importar_tiktok', [
            'usuario' => $request->attributes['usuario'],
            'titulo' => 'Importar · TikTok Ads',
            'tiene_token' => $this->container->get(TiktokTokenService::class)->tieneToken(),
            'cuentas' => $this->container->get(TiktokAdsRepository::class)->listarCuentas(),
            'recientes' => $this->container->get(ImportacionTiktokRepository::class)->recientes(),
            'rango_inicio_default' => date('Y-m-d', strtotime('-30 days')),
            'rango_fin_default' => date('Y-m-d', strtotime('-1 day')),
        ]));
    }

    public function oauthIniciar(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        $oauth = $this->container->get(TiktokOAuthService::class);

        if (!$oauth->configurado()) {
            $session->flash('error', 'La app de TikTok no está configurada (TIKTOK_APP_ID / TIKTOK_APP_SECRET).');

            return Response::redirect('/admin/tiktok');
        }

        $state = bin2hex(random_bytes(24));
        $session->set(self::SESSION_OAUTH_STATE, $state);

        return Response::redirect($oauth->urlAutorizacion($state));
    }

    public function oauthCallback(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        /** @var Usuario $usuario */
        $usuario = $request->attributes['usuario'];

        $stateEsperado = (string) $session->get(self::SESSION_OAUTH_STATE, '');
        $session->forget(self::SESSION_OAUTH_STATE);
        if ($stateEsperado === '' || !hash_equals($stateEsperado, (string) $request->input('state', ''))) {
            $session->flash('error', 'La sesión de conexión expiró o el state no coincide. Probá de nuevo.');

            return Response::redirect('/admin/tiktok');
        }

        // TikTok devuelve `auth_code` (algunas versiones del portal usan `code`).
        $authCode = (string) $request->input('auth_code', (string) $request->input('code', ''));
        if ($authCode === '') {
            $session->flash('error', 'Conexión cancelada o TikTok no devolvió el código de autorización.');

            return Response::redirect('/admin/tiktok');
        }

        $tokenService = $this->container->get(TiktokTokenService::class);
        try {
            $r = $this->container->get(TiktokOAuthService::class)->intercambiarCodigo($authCode);
        } catch (TiktokApiException $e) {
            $session->flash('error', 'No se pudo completar la conexión: ' . $e->getMessage());

            return Response::redirect('/admin/tiktok');
        }

        $tokenService->guardarToken($r['access_token'], $r['advertiser_ids'], $usuario->id);
        $this->container->get(AuditService::class)->registrar(
            'tiktok.oauth_conectado', $usuario, $request->ip, $request->userAgent, 'tiktok_token', null,
            ['anunciantes' => count($r['advertiser_ids'])]
        );

        try {
            $session->flash('success', 'TikTok conectado. ' . $this->sincronizarYResumir());
        } catch (TiktokApiException $e) {
            $session->flash('error', 'TikTok conectado, pero falló la sincronización de cuentas: ' . $this->mensajeError($e));
        }

        return Response::redirect('/admin/tiktok');
    }

    public function sincronizar(Request $request): Response
    {
        $session = $this->container->get(Session::class);
        try {
            $session->flash('success', $this->sincronizarYResumir());
        } catch (TiktokApiException $e) {
            $session->flash('error', $this->mensajeError($e));
        }

        return Response::redirect('/admin/tiktok');
    }

    public function desconectar(Request $request): Response
    {
        $this->container->get(TiktokTokenService::class)->borrarToken();
        $this->container->get(AuditService::class)->registrar(
            'tiktok.token_desconectado', $request->attributes['usuario'], $request->ip, $request->userAgent, 'tiktok_token'
        );
        $this->container->get(Session::class)->flash('success', 'Conexión con TikTok eliminada.');

        return Response::redirect('/admin/tiktok');
    }

    /** Abre la importación de una cuenta y devuelve sus tramos. */
    public function importarIniciar(Request $request): Response
    {
        $cuentaId = (int) $request->input('cuenta_id', 0);
        $desde = (string) $request->input('rango_inicio', '');
        $hasta = (string) $request->input('rango_fin', '');
        if ($cuentaId <= 0 || !$this->esFecha($desde) || !$this->esFecha($hasta) || $desde > $hasta) {
            return Response::json(['error' => 'Datos inválidos: revisá la cuenta y el rango de fechas.'], 422);
        }
        set_time_limit(0);

        return $this->paso(function () use ($cuentaId, $desde, $hasta, $request): array {
            /** @var Usuario $usuario */
            $usuario = $request->attributes['usuario'];
            $r = $this->container->get(TiktokImportacionService::class)->iniciar($cuentaId, $desde, $hasta, $usuario->id);
            $this->container->get(AuditService::class)->registrar('importacion_tiktok.iniciada', $usuario, $request->ip, $request->userAgent,
                'tiktok_cuenta', (string) $cuentaId, ['importacion_id' => $r['importacion_id'], 'rango' => "{$desde} a {$hasta}"]);

            return $r;
        }, $request, $cuentaId);
    }

    public function importarTramo(Request $request): Response
    {
        $desde = (string) $request->input('desde', '');
        $hasta = (string) $request->input('hasta', '');
        if (!$this->esFecha($desde) || !$this->esFecha($hasta)) {
            return Response::json(['error' => 'Tramo inválido.'], 422);
        }
        set_time_limit(0);

        return $this->paso(fn (): array => $this->container->get(TiktokImportacionService::class)
            ->tramo((int) ($request->attributes['id'] ?? 0), $desde, $hasta), $request);
    }

    public function importarFinalizar(Request $request): Response
    {
        return $this->paso(function () use ($request): array {
            $r = $this->container->get(TiktokImportacionService::class)->finalizar((int) ($request->attributes['id'] ?? 0));
            $this->container->get(AuditService::class)->registrar('importacion_tiktok.completada', $request->attributes['usuario'],
                $request->ip, $request->userAgent, 'importacion_tiktok', (string) $r['importacion_id'], $r);

            return $r;
        }, $request);
    }

    /**
     * Ejecuta un paso y lo responde como JSON; los errores se registran en la
     * auditoría y se traducen a un mensaje accionable.
     *
     * @param callable(): array<string,mixed> $paso
     */
    private function paso(callable $paso, Request $request, ?int $cuentaId = null): Response
    {
        ignore_user_abort(true);
        try {
            return Response::json($paso());
        } catch (Throwable $e) {
            $this->container->get(AuditService::class)->registrar('importacion_tiktok.fallida', $request->attributes['usuario'],
                $request->ip, $request->userAgent, $cuentaId !== null ? 'tiktok_cuenta' : 'importacion_tiktok',
                (string) ($cuentaId ?? ($request->attributes['id'] ?? '')), ['error' => $e->getMessage()]);

            return $e instanceof TiktokApiException
                ? Response::json(['error' => $this->mensajeError($e)], 502)
                : Response::json(['error' => 'Fallo en la importación: ' . $e->getMessage()], 500);
        }
    }

    private function sincronizarYResumir(): string
    {
        $r = $this->container->get(TiktokImportacionService::class)->sincronizar();

        return "Se sincronizaron {$r['cuentas']} cuentas de TikTok Ads.";
    }

    private function mensajeError(TiktokApiException $e): string
    {
        return $e->esTokenInvalido()
            ? 'El acceso a TikTok es inválido o fue revocado. Reconectá la cuenta.'
            : $e->getMessage();
    }

    private function esFecha(string $fecha): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) && strtotime($fecha) !== false;
    }
}
