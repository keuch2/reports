<?php
/** @var \MisterCo\Reports\Core\View $view */
/** @var \MisterCo\Reports\Domain\Usuario $usuario */
/** @var string $numero */
/** @var string $mensaje */
/** @var string|null $success */
/** @var string|null $error */
?>
<?= $view->renderPartial('partials/admin_header', ['usuario' => $usuario, 'seccion' => 'soporte']) ?>

<section class="shell__body">
    <h1>Soporte por WhatsApp</h1>
    <p class="muted">Los clientes ven un botón flotante abajo a la derecha que abre un chat de WhatsApp con este número. Dejalo vacío para ocultar el botón.</p>

    <?php if ($error): ?><div class="alert alert--error"><?= $view->e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert--success"><?= $view->e($success) ?></div><?php endif; ?>

    <article class="card">
        <form method="POST" action="<?= $view->url('/admin/soporte') ?>" class="form-stack">
            <?= $view->csrfField() ?>
            <label class="field">
                <span class="field__label">Número de WhatsApp</span>
                <input class="field__input" type="tel" name="numero" value="<?= $view->e($numero) ?>" placeholder="595981123456" inputmode="numeric" autocomplete="off">
            </label>
            <p class="muted" style="margin:0">Con código de país y sin el 0 inicial: Paraguay 595 + 981 123 456 → <code>595981123456</code>.</p>
            <label class="field">
                <span class="field__label">Mensaje inicial (opcional)</span>
                <input class="field__input" type="text" name="mensaje" maxlength="300" value="<?= $view->e($mensaje) ?>" placeholder="Hola, tengo una consulta sobre mis reportes.">
            </label>
            <p class="muted" style="margin:0">Se completa en el chat del cliente; se le agrega el nombre de su empresa para que sepan quién escribe.</p>
            <div class="form-actions">
                <?php if ($numero !== ''): ?>
                    <a class="btn btn--link" href="https://wa.me/<?= $view->e($numero) ?>" target="_blank" rel="noopener noreferrer">Probar el enlace ↗</a>
                <?php endif; ?>
                <button type="submit" class="btn btn--primary">Guardar</button>
            </div>
        </form>
    </article>
</section>
