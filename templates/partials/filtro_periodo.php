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
 * @var \MisterCo\Reports\Domain\SeleccionCampanias|null $seleccion Campañas elegidas (opcional).
 * @var list<array{id:int, nombre:string, detalle?:string}>|null $campanias_opciones Campañas para elegir;
 *      con más de una aparece el selector "Campañas" y la selección viaja en todos los links y en el PDF.
 * @var array<string, string|int>|null $parametros_extra Otros parámetros que deben viajar igual (p. ej. propiedad y sitio de Analytics).
 */

use MisterCo\Reports\Domain\PeriodoReporte;
use MisterCo\Reports\Domain\SeleccionCampanias;

$exportar = $exportar ?? null;
$seleccion = $seleccion ?? SeleccionCampanias::todas();
$opciones = $campanias_opciones ?? [];
$conSelector = count($opciones) > 1;
$paramsSeleccion = $seleccion->parametros() + array_map('strval', array_filter($parametros_extra ?? [], static fn ($v) => $v !== null && $v !== ''));
$camposSeleccion = static function () use ($paramsSeleccion, $view): string {
    $html = '';
    foreach ($paramsSeleccion as $k => $v) {
        $html .= '<input type="hidden" name="' . $view->e($k) . '" value="' . $view->e($v) . '">';
    }

    return $html;
};
$nombresElegidos = array_values(array_map(
    static fn (array $o): string => $o['nombre'],
    array_filter($opciones, static fn (array $o): bool => !$seleccion->esTodas() && $seleccion->incluye((int) $o['id']))
));
$nombreMes = static fn (string $yyyymm): string => ucfirst(PeriodoReporte::MESES[(int) substr($yyyymm, 5, 2) - 1] ?? $yyyymm)
    . ' ' . substr($yyyymm, 0, 4);
$link = static fn (array $q): string => $action . (str_contains($action, '?') ? '&' : '?') . http_build_query($q + $paramsSeleccion);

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
            <?= $camposSeleccion() ?>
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
            <?= $camposSeleccion() ?>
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

    <?php if ($conSelector): ?>
        <details class="filtro-periodo__rango selector-campanias" data-selector-campanias>
            <summary class="btn btn--<?= $seleccion->esTodas() ? 'secondary' : 'primary' ?> btn--sm">
                <?= $view->icono('ajustes', 16) ?>
                <?= $seleccion->esTodas()
                    ? 'Todas las campañas (' . count($opciones) . ')'
                    : $view->e(count($seleccion->ids) . ' de ' . count($opciones) . ' campañas') ?>
            </summary>
            <form method="GET" action="<?= $view->e($action) ?>" class="filtro-periodo__form selector-campanias__form">
                <?php if ($periodo->esRango): ?>
                    <input type="hidden" name="desde" value="<?= $view->e($periodo->desde) ?>">
                    <input type="hidden" name="hasta" value="<?= $view->e($periodo->hasta) ?>">
                <?php elseif ($periodo->mes !== null): ?>
                    <input type="hidden" name="mes" value="<?= $view->e($periodo->mes) ?>">
                <?php endif; ?>
                <fieldset class="selector-campanias__lista">
                    <legend class="field__label">Campañas del reporte</legend>
                    <?php foreach ($opciones as $o): ?>
                        <label class="selector-campanias__item">
                            <input type="checkbox" name="campanias[]" value="<?= (int) $o['id'] ?>" <?= $seleccion->incluye((int) $o['id']) ? 'checked' : '' ?>>
                            <span>
                                <?= $view->e($o['nombre']) ?>
                                <?php if (($o['detalle'] ?? '') !== ''): ?><small class="muted"><?= $view->e($o['detalle']) ?></small><?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="selector-campanias__acciones">
                    <button type="button" class="btn btn--link btn--sm" data-marcar="1">Todas</button>
                    <button type="button" class="btn btn--link btn--sm" data-marcar="0">Ninguna</button>
                    <button type="submit" class="btn btn--primary btn--sm">Aplicar</button>
                </div>
                <p class="muted selector-campanias__aviso" data-aviso hidden>Elegí al menos una campaña.</p>
            </form>
        </details>
    <?php endif; ?>

    <?php if ($exportar !== null && $exportar['metodo'] === 'post'): ?>
        <form method="POST" action="<?= $view->e($exportar['url']) ?>" class="filtro-periodo__exportar">
            <?= $view->csrfField() ?>
            <?php if ($periodo->esRango): ?>
                <input type="hidden" name="desde" value="<?= $view->e($periodo->desde) ?>">
                <input type="hidden" name="hasta" value="<?= $view->e($periodo->hasta) ?>">
            <?php else: ?>
                <input type="hidden" name="mes" value="<?= $view->e((string) $periodo->mes) ?>">
            <?php endif; ?>
            <?= $camposSeleccion() ?>
            <button type="submit" class="btn btn--primary"><?= $view->icono('descargar', 16) ?> Exportar PDF</button>
        </form>
    <?php elseif ($exportar !== null): ?>
        <a href="<?= $view->e($exportar['url'] . '?' . $seleccion->conPeriodo($periodo)) ?>"
           class="btn btn--primary filtro-periodo__exportar"><?= $view->icono('descargar', 16) ?> Exportar PDF</a>
    <?php endif; ?>
</div>
<?php if ($nombresElegidos !== []): ?>
    <p class="selector-campanias__resumen muted">
        Mostrando solo: <strong><?= $view->e(implode(', ', $nombresElegidos)) ?></strong>.
        El PDF exportado incluye solo estas campañas.
        <a href="<?= $view->e($periodo->query() !== '' ? $action . (str_contains($action, '?') ? '&' : '?') . $periodo->query() : $action) ?>">Ver todas</a>
    </p>
<?php endif; ?>
<script>
document.querySelectorAll('[data-selector-campanias] form').forEach(function (form) {
    var checks = form.querySelectorAll('input[type="checkbox"]');
    form.querySelectorAll('[data-marcar]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            checks.forEach(function (c) { c.checked = btn.dataset.marcar === '1'; });
        });
    });
    form.addEventListener('submit', function (ev) {
        var alguna = Array.prototype.some.call(checks, function (c) { return c.checked; });
        form.querySelector('[data-aviso]').hidden = alguna;
        if (!alguna) ev.preventDefault();
    });
});
document.querySelectorAll('[data-autoenviar]').forEach(function (sel) {
    sel.addEventListener('change', function () { if (sel.value !== '') sel.form.submit(); });
});
</script>
