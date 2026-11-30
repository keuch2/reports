<?php

declare(strict_types=1);

namespace MisterCo\Reports\Domain;

/**
 * Traducciones al español de los enums que devuelven Google Ads y GA4, para
 * mostrarlos igual en el dashboard y en el PDF.
 */
final class EtiquetasGoogle
{
    private const TIPOS_CAMPANIA = [
        'SEARCH' => 'Búsqueda',
        'DISPLAY' => 'Display',
        'VIDEO' => 'Video (YouTube)',
        'SHOPPING' => 'Shopping',
        'PERFORMANCE_MAX' => 'Performance Max',
        'DEMAND_GEN' => 'Demand Gen',
        'MULTI_CHANNEL' => 'Aplicaciones',
        'SMART' => 'Inteligente',
        'LOCAL' => 'Local',
        'HOTEL' => 'Hoteles',
    ];

    private const TIPOS_ANUNCIO = [
        'RESPONSIVE_SEARCH_AD' => 'Búsqueda adaptable',
        'EXPANDED_TEXT_AD' => 'Texto expandido',
        'RESPONSIVE_DISPLAY_AD' => 'Display adaptable',
        'IMAGE_AD' => 'Imagen',
        'VIDEO_AD' => 'Video',
        'VIDEO_RESPONSIVE_AD' => 'Video adaptable',
        'DEMAND_GEN_MULTI_ASSET_AD' => 'Demand Gen (imágenes)',
        'DEMAND_GEN_VIDEO_RESPONSIVE_AD' => 'Demand Gen (video)',
        'DEMAND_GEN_CAROUSEL_AD' => 'Demand Gen (carrusel)',
        'SHOPPING_PRODUCT_AD' => 'Shopping',
        'APP_AD' => 'Aplicación',
        'CALL_AD' => 'Llamada',
    ];

    private const TIPOS_GRUPO = [
        'SEARCH_STANDARD' => 'Búsqueda',
        'SEARCH_DYNAMIC_ADS' => 'Búsqueda dinámica',
        'DISPLAY_STANDARD' => 'Display',
        'SHOPPING_PRODUCT_ADS' => 'Shopping',
        'VIDEO_RESPONSIVE' => 'Video',
        'VIDEO_TRUE_VIEW_IN_STREAM' => 'Video in-stream',
        'VIDEO_BUMPER' => 'Video bumper',
        'VIDEO_NON_SKIPPABLE_IN_STREAM' => 'Video no omitible',
        'VIDEO_EFFICIENT_REACH' => 'Video alcance eficiente',
    ];

    private const ESTADOS_CAMPANIA = [
        'ENABLED' => 'Activa',
        'PAUSED' => 'Pausada',
        'REMOVED' => 'Eliminada',
    ];

    private const CANALES = [
        'Direct' => 'Directo',
        'Organic Search' => 'Búsqueda orgánica',
        'Paid Search' => 'Búsqueda pagada',
        'Organic Social' => 'Redes sociales orgánicas',
        'Paid Social' => 'Redes sociales pagadas',
        'Referral' => 'Referencias',
        'Email' => 'Email',
        'Display' => 'Display',
        'Organic Video' => 'Video orgánico',
        'Paid Video' => 'Video pagado',
        'Organic Shopping' => 'Shopping orgánico',
        'Paid Shopping' => 'Shopping pagado',
        'Paid Other' => 'Otros pagados',
        'Cross-network' => 'Multired',
        'Affiliates' => 'Afiliados',
        'Audio' => 'Audio',
        'SMS' => 'SMS',
        'Mobile Push Notifications' => 'Notificaciones push',
        'Unassigned' => 'Sin asignar',
    ];

    public static function tipoCampania(?string $tipo): string
    {
        return self::TIPOS_CAMPANIA[(string) $tipo] ?? ($tipo !== null && $tipo !== '' ? ucfirst(strtolower(str_replace('_', ' ', $tipo))) : '—');
    }

    public static function estadoCampania(?string $estado): string
    {
        return self::ESTADOS_CAMPANIA[(string) $estado] ?? ($estado ?? '—');
    }

    public static function tipoAnuncio(?string $tipo): string
    {
        return self::TIPOS_ANUNCIO[(string) $tipo] ?? self::humanizar($tipo);
    }

    public static function tipoGrupo(?string $tipo): string
    {
        return self::TIPOS_GRUPO[(string) $tipo] ?? self::humanizar($tipo);
    }

    /** Estado de grupo o anuncio: mismos valores que la campaña (ENABLED, PAUSED, REMOVED). */
    public static function estado(?string $estado): string
    {
        return self::estadoCampania($estado);
    }

    private static function humanizar(?string $valor): string
    {
        return $valor !== null && $valor !== '' && $valor !== 'UNSPECIFIED' && $valor !== 'UNKNOWN'
            ? ucfirst(strtolower(str_replace('_', ' ', $valor)))
            : '—';
    }

    public static function canal(string $canal): string
    {
        return self::CANALES[$canal] ?? $canal;
    }

    /** Segundos → "m:ss" (duración media de interacción). */
    public static function duracion(?float $segundos): string
    {
        if ($segundos === null) {
            return '—';
        }
        $s = (int) round($segundos);

        return intdiv($s, 60) . ':' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
    }
}
