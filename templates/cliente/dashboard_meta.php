<?php
/**
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var int $campanias_asignadas_count
 * @var string $moneda
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles
 * @var array<string,mixed> $resumen
 * @var list<string> $widgets_visibles
 * @var array<string,string> $widgets_disponibles
 */
?>
<?= $view->renderPartial('partials/cliente_header', ['usuario' => $usuario, 'seccion' => 'meta']) ?>

<section class="shell__body">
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
            'filtro' => $view->url('/cliente'),
            'exportar' => $view->url('/cliente/reporte/previa'),
            'campania' => $view->url('/cliente/campanias/'),
            'comparar' => $view->url('/cliente/comparar'),
            'preferencias' => $view->url('/cliente/preferencias'),
        ],
    ]) ?>
</section>
