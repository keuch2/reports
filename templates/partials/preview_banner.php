<?php
/**
 * Aviso de que el admin está viendo una pantalla tal como la ve el cliente.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var string $descripcion "Vista previa del dashboard", etc.
 * @var string $cliente_nombre
 * @var array{url:string, texto:string} $volver
 */
?>
<div class="preview-banner" role="note">
    <span class="preview-banner__texto">
        <?= $view->icono('ojo', 18) ?>
        <span><?= $view->e($descripcion) ?> de <strong><?= $view->e($cliente_nombre) ?></strong>, exactamente como lo ve el cliente.</span>
    </span>
    <a href="<?= $view->e($volver['url']) ?>" class="btn btn--sm btn--sobre-aviso"><?= $view->icono('volver', 16) ?> <?= $view->e($volver['texto']) ?></a>
</div>
