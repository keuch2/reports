<?php
/**
 * Marco de las pantallas del admin: banda superior con la marca y riel con las
 * secciones. Sin panel lateral (la grilla de .app-main colapsa esa columna).
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var \MisterCo\Reports\Domain\Usuario $usuario
 * @var string $seccion
 */

$secciones = [
    'home' => ['Inicio', '/admin', 'inicio'],
    'clientes' => ['Clientes', '/admin/clientes', 'clientes'],
    'importar' => ['Importar', '/admin/importar', 'importar'],
    'meta' => ['Meta', '/admin/meta', 'meta'],
    'google' => ['Google', '/admin/google', 'google-ads'],
    'tiktok' => ['TikTok', '/admin/tiktok', 'tiktok'],
    'plantillas' => ['Plantillas', '/admin/plantillas', 'plantillas'],
    'soporte' => ['Soporte', '/admin/soporte', 'conversaciones'],
    'usuarios' => ['Admins', '/admin/usuarios', 'usuarios'],
    'auditoria' => ['Auditoría', '/admin/auditoria', 'auditoria'],
    '2fa' => ['2FA', '/admin/2fa', 'candado'],
];
?>
<?= $view->renderPartial('partials/topbar', ['usuario' => $usuario, 'etiqueta' => 'Admin', 'inicio' => '/admin', 'perfil_activo' => $seccion === 'perfil']) ?>

<nav class="rail" aria-label="Secciones">
    <?php foreach ($secciones as $clave => [$texto, $url, $icono]): ?>
        <a class="rail__item" href="<?= $view->url($url) ?>"<?= $clave === $seccion ? ' aria-current="page"' : '' ?>>
            <?= $view->icono($icono, 22) ?><span><?= $view->e($texto) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
