<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var array<string,mixed> $cliente */
/** @var list<string> $meses_disponibles */
/** @var \MisterCo\Reports\Domain\PeriodoReporte $periodo */
/** @var \MisterCo\Reports\Domain\SeleccionCampanias $seleccion */
/** @var list<array{id:int, nombre:string, detalle:string}> $campanias_opciones */

$base = '/admin/clientes/' . ((int) $cliente['id']);
$volver = $view->url($base . '/dashboard') . '?' . $seleccion->conPeriodo($periodo);
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'clientes']) ?>

<?= $view->renderPartial('partials/preview_banner', [
    'descripcion' => 'Reporte PDF',
    'cliente_nombre' => (string) $cliente['nombre_comercial'],
    'volver' => ['url' => $volver, 'texto' => 'Volver al dashboard'],
]) ?>

<section class="shell__body">
    <p><a href="<?= $view->e($volver) ?>">← Volver al dashboard</a></p>
    <h1>Generar reporte PDF</h1>
    <p class="muted">El PDF refleja exactamente los datos del dashboard del cliente para el período elegido.</p>

    <?= $view->renderPartial('partials/reporte_form', [
        'action' => $view->url($base . '/reporte.pdf'),
        'cancelar_url' => $volver,
        'periodo' => $periodo,
        'meses_disponibles' => $meses_disponibles,
        'seleccion' => $seleccion,
        'campanias_opciones' => $campanias_opciones,
    ]) ?>
</section>
