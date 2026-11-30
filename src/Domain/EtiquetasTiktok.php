<?php

declare(strict_types=1);

namespace MisterCo\Reports\Domain;

/**
 * Traducciones al español de los enums de TikTok Ads y el "resultado"
 * principal de cada objetivo de campaña, para mostrarlos igual en el
 * dashboard y en el PDF.
 */
final class EtiquetasTiktok
{
    private const OBJETIVOS = [
        'REACH' => 'Alcance',
        'RF_REACH' => 'Alcance (reserva)',
        'TRAFFIC' => 'Tráfico',
        'VIDEO_VIEWS' => 'Reproducciones de video',
        'ENGAGEMENT' => 'Interacción',
        'COMMUNITY_INTERACTION' => 'Interacción con la comunidad',
        'LEAD_GENERATION' => 'Generación de clientes potenciales',
        'APP_PROMOTION' => 'Promoción de app',
        'APP_INSTALL' => 'Instalaciones de app',
        'WEB_CONVERSIONS' => 'Conversiones web',
        'CONVERSIONS' => 'Conversiones',
        'PRODUCT_SALES' => 'Ventas de productos',
        'CATALOG_SALES' => 'Ventas de catálogo',
        'SHOP_PURCHASES' => 'Compras en tienda',
    ];

    /**
     * Resultado principal por objetivo: [métrica, plural, singular]. La métrica
     * es una clave de las filas de TiktokAdsRepository (con derivadas).
     */
    private const RESULTADOS = [
        'REACH' => ['alcance', 'Personas alcanzadas', 'persona alcanzada'],
        'RF_REACH' => ['alcance', 'Personas alcanzadas', 'persona alcanzada'],
        'TRAFFIC' => ['clicks', 'Clics', 'clic'],
        'VIDEO_VIEWS' => ['reproducciones', 'Reproducciones', 'reproducción'],
        'ENGAGEMENT' => ['interacciones', 'Interacciones', 'interacción'],
        'COMMUNITY_INTERACTION' => ['seguidores', 'Nuevos seguidores', 'seguidor'],
    ];
    private const RESULTADO_CONVERSIONES = ['conversiones', 'Conversiones', 'conversión'];

    public static function objetivo(?string $objetivo): string
    {
        if ($objetivo === null || $objetivo === '') {
            return '—';
        }

        return self::OBJETIVOS[$objetivo] ?? ucfirst(strtolower(str_replace('_', ' ', $objetivo)));
    }

    /**
     * Resultado que corresponde al objetivo; los objetivos de conversión
     * (leads, web, app, ventas) cuentan conversiones.
     *
     * @return array{metrica:string, plural:string, singular:string}
     */
    public static function resultado(?string $objetivo): array
    {
        [$metrica, $plural, $singular] = self::RESULTADOS[(string) $objetivo] ?? self::RESULTADO_CONVERSIONES;

        return ['metrica' => $metrica, 'plural' => $plural, 'singular' => $singular];
    }

    /**
     * Estado de campaña, grupo o anuncio. TikTok antepone la entidad
     * (CAMPAIGN_STATUS_, ADGROUP_STATUS_, AD_STATUS_) y usa también los
     * operation_status ENABLE/DISABLE.
     *
     * @return array{texto:string, clase:string} clase: estado--activa | estado--pausada | estado--otro
     */
    public static function estado(?string $estado): array
    {
        $base = (string) preg_replace('/^(CAMPAIGN|ADGROUP|AD)_STATUS_/', '', (string) $estado);

        return match (true) {
            $base === '' => ['texto' => '—', 'clase' => 'estado--otro'],
            in_array($base, ['ENABLE', 'DELIVERY_OK', 'ALL_OK'], true) => ['texto' => 'Activa', 'clase' => 'estado--activa'],
            $base === 'DISABLE', str_ends_with($base, '_DISABLE') => ['texto' => 'Pausada', 'clase' => 'estado--pausada'],
            $base === 'DELETE', str_ends_with($base, '_DELETE') => ['texto' => 'Eliminada', 'clase' => 'estado--otro'],
            str_contains($base, 'AUDIT_DENY') => ['texto' => 'Rechazada', 'clase' => 'estado--otro'],
            str_contains($base, 'AUDIT') => ['texto' => 'En revisión', 'clase' => 'estado--pausada'],
            $base === 'NOT_START' => ['texto' => 'Programada', 'clase' => 'estado--pausada'],
            in_array($base, ['DONE', 'TIME_DONE'], true) => ['texto' => 'Finalizada', 'clase' => 'estado--otro'],
            str_contains($base, 'BUDGET_EXCEED') || str_contains($base, 'BALANCE_EXCEED') => ['texto' => 'Sin presupuesto', 'clase' => 'estado--pausada'],
            default => ['texto' => ucfirst(strtolower(str_replace('_', ' ', $base))), 'clase' => 'estado--otro'],
        };
    }
}
