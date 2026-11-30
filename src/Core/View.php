<?php

declare(strict_types=1);

namespace MisterCo\Reports\Core;

use MisterCo\Reports\Services\ImagenesLocales;
use RuntimeException;

/**
 * Renderiza plantillas PHP. Escapado obligatorio en plantillas vía $this->e().
 */
final class View
{
    /** @var array<string, mixed> Datos disponibles en todas las plantillas (los explícitos ganan). */
    private array $compartidos = [];

    public function __construct(
        private readonly string $templatesPath,
        private readonly Session $session,
        private readonly string $pathPrefix = '',
        private readonly ?ImagenesLocales $imagenes = null,
    ) {
    }

    /**
     * URL para mostrar una imagen de Meta: la copia local si existe (las URLs de
     * Meta vencen), si no la URL remota original. '' si no hay ninguna.
     */
    public function urlImagen(?string $local, ?string $remota): string
    {
        if ($this->imagenes?->ruta($local) !== null) {
            return $this->url('/media/' . $local);
        }
        // Las URLs firmadas de Meta traen el vencimiento en `oe` (timestamp en hex):
        // una vencida solo mostraría una imagen rota.
        $query = [];
        parse_str((string) parse_url((string) $remota, PHP_URL_QUERY), $query);
        if (isset($query['oe']) && is_string($query['oe']) && ctype_xdigit($query['oe']) && hexdec($query['oe']) < time()) {
            return '';
        }

        return (string) $remota;
    }

    /** Ruta en disco de la copia local (para mPDF, que no tiene la sesión del usuario). */
    public function archivoImagen(?string $local): ?string
    {
        return $this->imagenes?->ruta($local);
    }

    /**
     * Construye una URL absoluta-desde-raíz respetando el prefijo de la app.
     * Útil para href, action, src y cualquier link al backend.
     */
    public function url(string $path): string
    {
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }

        return $this->pathPrefix . $path;
    }

    public function compartir(string $clave, mixed $valor): void
    {
        $this->compartidos[$clave] = $valor;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/main'): string
    {
        $content = $this->renderPartial($template, $data);

        if ($layout === null) {
            return $content;
        }

        return $this->renderPartial($layout, array_merge($data, ['content' => $content]));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function renderPartial(string $template, array $data = []): string
    {
        $file = $this->templatesPath . '/' . $template . '.php';

        if (!is_file($file)) {
            throw new RuntimeException("Plantilla no encontrada: {$template}");
        }

        $view = $this;
        $session = $this->session;

        extract($data + $this->compartidos, EXTR_SKIP);

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }

    public function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * Ícono SVG de trazo (estilo Lucide) que hereda el color del texto. Decorativo:
     * quien lo use pone el texto visible o un aria-label en el control.
     */
    public function icono(string $nombre, int $tam = 18): string
    {
        $trazos = self::ICONOS[$nombre] ?? self::ICONOS['punto'];

        return '<svg class="icono" width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . $trazos . '</svg>';
    }

    /** Estado de una campaña o conjunto de Meta (ACTIVE, PAUSED…) como etiqueta en español. */
    public function estadoMeta(?string $estado): string
    {
        [$texto, $clase] = match ((string) $estado) {
            'ACTIVE' => ['Activa', 'estado--activa'],
            'PAUSED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED' => ['Pausada', 'estado--pausada'],
            'ARCHIVED' => ['Archivada', 'estado--otro'],
            'DELETED' => ['Eliminada', 'estado--otro'],
            '' => ['—', 'estado--otro'],
            default => [ucfirst(strtolower(str_replace('_', ' ', (string) $estado))), 'estado--otro'],
        };

        return '<span class="estado ' . $clase . '">' . $this->e($texto) . '</span>';
    }

    private const ICONOS = [
        'meta' => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
        'google-ads' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'tiktok' => '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3a5 5 0 0 0 5 5"/>',
        'analytics' => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>',
        'redes' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'resumen' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'comparar' => '<circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><path d="M11 18H8a2 2 0 0 1-2-2V9"/>',
        'ajustes' => '<path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"/>',
        'pdf' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'descargar' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'calendario' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'conversaciones' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'leads' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
        'interacciones' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'visitas' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'inicio' => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        'clientes' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'importar' => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        'conexion' => '<path d="M9 17H7A5 5 0 0 1 7 7h2"/><path d="M15 7h2a5 5 0 1 1 0 10h-2"/><path d="M8 12h8"/>',
        'plantillas' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'usuarios' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'auditoria' => '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>',
        'candado' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'ojo' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'externo' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'alerta' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'borrar' => '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'salir' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'volver' => '<path d="m15 18-6-6 6-6"/>',
        'punto' => '<circle cx="12" cy="12" r="3"/>',
    ];

    public function csrfField(): string
    {
        $token = $this->session->csrfToken();

        return '<input type="hidden" name="_csrf" value="' . $this->e($token) . '">';
    }
}
