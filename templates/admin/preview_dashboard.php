<?php
/**
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var array<string,mixed> $cliente
 * @var array{meta: bool, google_ads: bool, analytics: bool, redes: bool, tiktok: bool} $fuentes
 * @var int $campanias_asignadas_count
 * @var string $moneda
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 * @var array<string,mixed> $resumen
 * @var list<string> $widgets_visibles
 * @var array<string,string> $widgets_disponibles
 */

$base = '/admin/clientes/' . ((int) $cliente['id']);
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'clientes']) ?>
<?= $view->renderPartial('partials/preview_banner', [
    'descripcion' => 'Vista previa del dashboard',
    'cliente_nombre' => (string) $cliente['nombre_comercial'],
    'volver' => ['url' => $view->url($base), 'texto' => 'Volver al cliente'],
]) ?>

<section class="shell__body">
    <?= $view->renderPartial('partials/pestanas_dashboard', ['es_admin' => true, 'cliente_id' => (int) $cliente['id'], 'fuentes' => $fuentes,
        'activa' => 'meta', 'periodo' => $periodo,
    ]) ?>

    <?php if ($campanias_asignadas_count === 0): ?>
        <div class="empty-state">
            <img class="empty-state__ilustracion" src="<?= $view->url('/img/icono-mister.png') ?>" alt="" width="72" height="72">
            <h2>Este cliente todavía no tiene campañas asignadas</h2>
            <p>Asigná campañas de Meta desde la ficha del cliente para que vea su resumen.</p>
            <a class="btn btn--primary" href="<?= $view->url($base) ?>">Asignar campañas</a>
        </div>
    <?php else: ?>
        <?= $view->renderPartial('partials/meta_resumen', [
            'periodo' => $periodo,
            'meses_disponibles' => $meses_disponibles,
            'moneda' => $moneda,
            'campanias_asignadas_count' => $campanias_asignadas_count,
            'seleccion' => $seleccion,
            'campanias_opciones' => $campanias_opciones,
            'resumen' => $resumen,
            'widgets_visibles' => $widgets_visibles,
            'widgets_disponibles' => $widgets_disponibles,
            'titulo_pagina' => 'Resumen',
            'urls' => [
                'filtro' => $view->url($base . '/dashboard'),
                'exportar' => $view->url($base . '/reporte/previa'),
                'campania' => $view->url($base . '/campanias/'),
                'comparar' => $view->url($base . '/comparar'),
                'preferencias' => null,
            ],
        ]) ?>
    <?php endif; ?>
</section>
