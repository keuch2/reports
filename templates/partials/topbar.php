<?php
/**
 * Banda superior navy con el logo de Mister Co., la sección de la app y el usuario.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var string $etiqueta "Reportes" | "Admin"
 * @var string $inicio Ruta del logo.
 * @var bool $perfil_activo
 */

$iniciales = implode('', array_map(
    static fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)),
    array_slice(preg_split('/\s+/', trim($usuario->nombreCompleto)) ?: [], 0, 2)
));
?>
<header class="topbar">
    <a class="topbar__marca" href="<?= $view->url($inicio) ?>">
        <img src="<?= $view->url('/img/logo-mister.png') ?>" alt="Mister Co." width="116" height="26">
        <span class="topbar__seccion"><?= $view->e($etiqueta) ?></span>
    </a>
    <div class="topbar__usuario">
        <a class="topbar__perfil" href="<?= $view->url('/mi-perfil') ?>"<?= !empty($perfil_activo) ? ' aria-current="page"' : '' ?>>
            <span class="avatar" aria-hidden="true"><?= $view->e($iniciales !== '' ? $iniciales : '·') ?></span>
            <span class="topbar__nombre"><?= $view->e($usuario->nombreCompleto) ?></span>
        </a>
        <form method="POST" action="<?= $view->url('/logout') ?>" class="topbar__salir">
            <?= $view->csrfField() ?>
            <button type="submit" class="btn btn--sobre-navy btn--sm" aria-label="Cerrar sesión"><?= $view->icono('salir', 16) ?><span class="topbar__salir-texto">Salir</span></button>
        </form>
    </div>
</header>
