<?php
/**
 * Filtro de período compartido por el dashboard y el detalle de campaña
 * (cliente y preview admin): accesos rápidos a los meses con datos y a los
 * últimos 30 días, un rango personalizado desplegable y, opcionalmente, el
 * botón de exportar PDF del mismo período.
 *
 * Funciona sin JS: cada acceso rápido es un link y el rango es un form GET.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var string $action URL (ya resuelta con $view->url) a la que filtra el form GET.
 * @var \MisterCo\Reports\Domain\PeriodoReporte $periodo
 * @var list<string> $meses_disponibles YYYY-MM, del más reciente al más antiguo.
 * @var array{metodo:string,url:string}|null $exportar 'get' = link a la vista previa; 'post' = descarga directa.
 */

use MisterCo\Reports\Domain\PeriodoReporte;

$exportar = $exportar ?? null;
$nombreMes = static fn (string $yyyymm): string => ucfirst(PeriodoReporte::MESES[(int) substr($yyyymm, 5, 2) - 1] ?? $yyyymm)
    . ' ' . substr($yyyymm, 0, 4);
$link = static fn (array $q): string => $action . (str_contains($action, '?') ? '&' : '?') . http_build_query($q);

$rapidos = array_slice($meses_disponibles, 0, 3);
$otrosMeses = array_slice($meses_disponibles, 3);
$hoy = date('Y-m-d');
$hace30 = date('Y-m-d', strtotime('-29 days'));
$es30 = $periodo->esRango && $periodo->desde === $hace30 && $periodo->hasta === $hoy;
$esPersonalizado = $periodo->esRango && !$es30;
?>
<div class="filtro-periodo">
    <nav class="segmentos" aria-label="Período">
        <?php foreach ($rapidos as $m): ?>
            <a class="segmentos__item" href="<?= $view->e($link(['mes' => $m])) ?>"
               <?= $m === $periodo->mes ? 'aria-current="true"' : '' ?>><?= $view->e($nombreMes($m)) ?></a>
        <?php endforeach; ?>
        <a class="segmentos__item" href="<?= $view->e($link(['desde' => $hace30, 'hasta' => $hoy])) ?>"
           <?= $es30 ? 'aria-current="true"' : '' ?>>Últimos 30 días</a>
    </nav>

    <?php if ($otrosMeses !== []): ?>
        <form method="GET" action="<?= $view->e($action) ?>" class="filtro-periodo__mes">
            <label class="sr-only" for="filtro-mes-anterior">Otros meses</label>
            <select class="field__input field__input--compacto" id="filtro-mes-anterior" name="mes" data-autoenviar>
                <option value="">Otros meses…</option>
                <?php foreach ($otrosMeses as $m): ?>
                    <option value="<?= $view->e($m) ?>" <?= $m === $periodo->mes ? 'selected' : '' ?>><?= $view->e($nombreMes($m)) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn--secondary btn--sm">Ver</button></noscript>
        </form>
    <?php endif; ?>

    <details class="filtro-periodo__rango" <?= $esPersonalizado ? 'open' : '' ?>>
        <summary class="btn btn--secondary btn--sm">
            <?= $view->icono('calendario', 16) ?>
            <?= $esPersonalizado ? $view->e($periodo->etiqueta()) : 'Personalizado' ?>
        </summary>
        <form method="GET" action="<?= $view->e($action) ?>" class="filtro-periodo__form">
            <label class="field">
                <span class="field__label">Desde</span>
                <input class="field__input field__input--compacto" type="date" name="desde" value="<?= $view->e($periodo->desde) ?>" required>
            </label>
            <label class="field">
                <span class="field__label">Hasta</span>
                <input class="field__input field__input--compacto" type="date" name="hasta" value="<?= $view->e($periodo->hasta) ?>" required>
            </label>
            <button type="submit" class="btn btn--primary btn--sm">Aplicar</button>
        </form>
    </details>

    <?php if ($exportar !== null && $exportar['metodo'] === 'post'): ?>
        <form method="POST" action="<?= $view->e($exportar['url']) ?>" class="filtro-periodo__exportar">
            <?= $view->csrfField() ?>
            <?php if ($periodo->esRango): ?>
                <input type="hidden" name="desde" value="<?= $view->e($periodo->desde) ?>">
                <input type="hidden" name="hasta" value="<?= $view->e($periodo->hasta) ?>">
            <?php else: ?>
                <input type="hidden" name="mes" value="<?= $view->e((string) $periodo->mes) ?>">
            <?php endif; ?>
            <button type="submit" class="btn btn--primary"><?= $view->icono('descargar', 16) ?> Exportar PDF</button>
        </form>
    <?php elseif ($exportar !== null): ?>
        <a href="<?= $view->e($exportar['url'] . '?' . $periodo->query()) ?>"
           class="btn btn--primary filtro-periodo__exportar"><?= $view->icono('descargar', 16) ?> Exportar PDF</a>
    <?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-autoenviar]').forEach(function (sel) {
    sel.addEventListener('change', function () { if (sel.value !== '') sel.form.submit(); });
});
</script>
