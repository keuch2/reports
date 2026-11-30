<?php
/**
 * Pestañas del dashboard del cliente: Meta Ads | Google Ads | Google Analytics |
 * Facebook e Instagram.
 * Mantienen el período elegido al cambiar de pestaña.
 *
 * Solo aparecen las fuentes que el cliente tiene asignadas (si es una sola, no
 * hay pestañas); la vista previa del admin muestra lo mismo que el cliente.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var string $activa 'meta' | 'google_ads' | 'analytics' | 'redes' | 'tiktok' | 'armar_reporte'
 * @var bool $es_admin
 * @var int $cliente_id
 * @var array{meta: bool, google_ads: bool, analytics: bool, redes: bool, tiktok: bool} $fuentes
 * @var \MisterCo\Reports\Domain\PeriodoReporte|null $periodo
 */

// El cliente navega sus fuentes desde el riel; las pestañas quedan para la vista previa del admin.
if (!$es_admin) {
    return;
}

$base = $es_admin ? '/admin/clientes/' . $cliente_id : '/cliente';
$pestanas = [
    'meta' => ['Meta Ads', $es_admin ? $base . '/dashboard' : $base],
    'google_ads' => ['Google Ads', $base . '/google-ads'],
    'tiktok' => ['TikTok Ads', $base . '/tiktok-ads'],
    'analytics' => ['Google Analytics', $base . '/analytics'],
    'redes' => ['Facebook e Instagram', $base . '/redes'],
];
$pestanas = array_filter($pestanas, static fn (string $clave): bool => !empty($fuentes[$clave]), ARRAY_FILTER_USE_KEY);
if ($pestanas === []) {
    return;
}
// El reporte combinado elige campañas de cualquiera de las fuentes del cliente.
$pestanas['armar_reporte'] = ['Armar reporte', $base . '/armar-reporte'];
$query = isset($periodo) && $periodo !== null && $periodo->query() !== '' ? '?' . $periodo->query() : '';
?>
<nav class="tabs" aria-label="Reportes">
    <?php foreach ($pestanas as $clave => [$etiqueta, $url]): ?>
        <a href="<?= $view->e($view->url($url) . $query) ?>"
           class="tabs__item<?= $clave === $activa ? ' tabs__item--activa' : '' ?>"
           <?= $clave === $activa ? 'aria-current="page"' : '' ?>>
            <?= $view->e($etiqueta) ?>
        </a>
    <?php endforeach; ?>
</nav>
