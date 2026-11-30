<?php
/**
 * Marco de las pantallas del cliente: banda superior con la marca, riel con las
 * fuentes que tiene asignadas y, en las secciones de Meta Ads, un panel lateral
 * con sus vistas y campañas. Cada pieza es un hijo directo de <main class="app-main">,
 * que las ubica en su grilla (ver .app-main en app.css).
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array{meta: bool, google_ads: bool, analytics: bool, redes: bool, tiktok: bool}|null $fuentes_cliente Compartido por ClienteMiddleware.
 * @var list<array<string,mixed>>|null $campanias_menu Compartido por ClienteMiddleware.
 * @var string|null $seccion meta | comparar | preferencias | google_ads | analytics | redes | tiktok | armar_reporte | perfil
 * @var int|null $campania_activa
 */

$fuentes = ($fuentes_cliente ?? []) + ['meta' => true, 'google_ads' => false, 'analytics' => false, 'redes' => false, 'tiktok' => false];
$seccion = $seccion ?? 'meta';
$campaniaActiva = (int) ($campania_activa ?? 0);
$enMeta = in_array($seccion, ['meta', 'comparar', 'preferencias'], true);

$fuentesRiel = [
    'meta' => ['Meta Ads', '/cliente', 'meta'],
    'google_ads' => ['Google Ads', '/cliente/google-ads', 'google-ads'],
    'tiktok' => ['TikTok Ads', '/cliente/tiktok-ads', 'tiktok'],
    'analytics' => ['Analytics', '/cliente/analytics', 'analytics'],
    'redes' => ['Redes', '/cliente/redes', 'redes'],
];
$actual = static fn (bool $si): string => $si ? ' aria-current="page"' : '';
?>
<?= $view->renderPartial('partials/topbar', ['usuario' => $usuario, 'etiqueta' => 'Reportes', 'inicio' => '/cliente', 'perfil_activo' => $seccion === 'perfil']) ?>

<nav class="rail" aria-label="Fuentes">
    <?php foreach ($fuentesRiel as $clave => [$texto, $url, $icono]):
        if (!$fuentes[$clave]) continue;
        $activa = $clave === 'meta' ? $enMeta : $seccion === $clave;
    ?>
        <a class="rail__item" href="<?= $view->url($url) ?>"<?= $actual($activa) ?>>
            <?= $view->icono($icono, 22) ?><span><?= $view->e($texto) ?></span>
        </a>
    <?php endforeach; ?>
    <?php if (in_array(true, $fuentes, true)): ?>
        <a class="rail__item" href="<?= $view->url('/cliente/armar-reporte') ?>"<?= $actual($seccion === 'armar_reporte') ?>>
            <?= $view->icono('pdf', 22) ?><span>Armar reporte</span>
        </a>
    <?php endif; ?>
</nav>

<?= $view->renderPartial('partials/whatsapp_soporte', ['soporte_whatsapp' => $soporte_whatsapp ?? null]) ?>

<?php if ($enMeta && $fuentes['meta']): ?>
    <aside class="sidebar" aria-label="Meta Ads">
        <h2 class="sidebar__titulo">Meta Ads</h2>
        <nav class="sidebar__grupo" aria-label="Vistas de Meta Ads">
            <a class="sidebar__item" href="<?= $view->url('/cliente') ?>"<?= $actual($seccion === 'meta' && $campaniaActiva === 0) ?>><?= $view->icono('resumen') ?> Resumen</a>
            <a class="sidebar__item" href="<?= $view->url('/cliente/comparar') ?>"<?= $actual($seccion === 'comparar') ?>><?= $view->icono('comparar') ?> Comparar campañas</a>
            <a class="sidebar__item" href="<?= $view->url('/cliente/preferencias') ?>"<?= $actual($seccion === 'preferencias') ?>><?= $view->icono('ajustes') ?> Indicadores visibles</a>
        </nav>
        <?php if (!empty($campanias_menu)): ?>
            <div class="sidebar__grupo sidebar__grupo--campanias">
                <p class="sidebar__subtitulo">Tus campañas</p>
                <?php foreach ($campanias_menu as $c): ?>
                    <a class="sidebar__item sidebar__item--campania" href="<?= $view->url('/cliente/campanias/' . ((int) $c['id'])) ?>"<?= $actual($campaniaActiva === (int) $c['id']) ?>>
                        <span class="punto punto--<?= ($c['estado'] ?? '') === 'ACTIVE' ? 'activa' : 'inactiva' ?>" aria-hidden="true"></span>
                        <span class="sidebar__texto"><?= $view->e((string) $c['campania']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </aside>
<?php endif; ?>
