<?php
/**
 * Grupos de anuncios (tabla) y anuncios por grupo de una campaña de Google
 * Ads. Lo comparten el detalle de campaña y el reporte combinado.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var array<string,mixed> $campania Con tipo_canal.
 * @var string $moneda
 * @var list<array<string,mixed>> $grupos GoogleAdsRepository::porGrupo()
 * @var list<array<string,mixed>> $anuncios GoogleAdsRepository::porAnuncio()
 */

use MisterCo\Reports\Domain\EtiquetasGoogle;

$mon = $moneda;
$fmtMoneda = static fn ($v) => $mon === 'PYG'
    ? number_format((float) ceil((float) $v), 0, ',', '.')
    : number_format((float) $v, 2, ',', '.');
$fmtNum = static fn ($v) => number_format((float) $v, 0, ',', '.');
$fmtDec = static fn ($v) => number_format((float) $v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2, ',', '.');
$fmtPct = static fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$conMoneda = static fn ($v) => $v === null ? '—' : $mon . ' ' . $fmtMoneda($v);
$anunciosPorGrupo = [];
foreach ($anuncios as $a) {
    $anunciosPorGrupo[(int) $a['grupo_id']][] = $a;
}
// Título visible de un anuncio: sus primeros títulos, su nombre o su tipo.
$tituloAnuncio = static function (array $a): string {
    if ($a['titulos'] !== []) {
        return implode(' | ', array_slice($a['titulos'], 0, 3));
    }

    return (string) ($a['nombre'] ?? '') !== '' ? (string) $a['nombre'] : 'Anuncio ' . EtiquetasGoogle::tipoAnuncio($a['tipo']);
};
?>
    <section class="card card--tabla" aria-labelledby="titulo-grupos-google">
        <div class="card__cabecera">
            <h2 id="titulo-grupos-google">Grupos de anuncios <span class="contador"><?= count($grupos) ?></span></h2>
        </div>
        <?php if ($grupos === []): ?>
            <p class="muted">
                No hay grupos de anuncios con actividad en este período.
                <?php if ($campania['tipo_canal'] === 'PERFORMANCE_MAX'): ?>
                    Las campañas Performance Max no usan grupos de anuncios: sus resultados se ven en los totales de la campaña.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <div class="tabla-scroll">
                <table class="table table--datos">
                    <thead>
                        <tr>
                            <th scope="col">Grupo de anuncios</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="num">Inversión</th>
                            <th scope="col" class="num">Impresiones</th>
                            <th scope="col" class="num">Clics</th>
                            <th scope="col" class="num">CTR</th>
                            <th scope="col" class="num">CPC</th>
                            <th scope="col" class="num">Conversiones</th>
                            <th scope="col" class="num">Costo/conv.</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($grupos as $g): ?>
                        <tr>
                            <td><a href="#grupo-<?= (int) $g['grupo_id'] ?>"><?= $view->e((string) $g['grupo']) ?></a><br><small class="muted"><?= $view->e(EtiquetasGoogle::tipoGrupo($g['tipo'])) ?></small></td>
                            <td><?= $view->e(EtiquetasGoogle::estado($g['estado'])) ?></td>
                            <td class="num"><?= $view->e($conMoneda($g['gasto'])) ?></td>
                            <td class="num"><?= $fmtNum($g['impresiones']) ?></td>
                            <td class="num"><?= $fmtNum($g['clicks']) ?></td>
                            <td class="num"><?= $fmtPct($g['ctr']) ?></td>
                            <td class="num"><?= $view->e($conMoneda($g['cpc'])) ?></td>
                            <td class="num"><?= $g['conversiones'] > 0 ? $fmtDec($g['conversiones']) : '—' ?></td>
                            <td class="num"><?= $view->e($conMoneda($g['costo_por_conversion'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($grupos !== []): ?>
        <h2>Anuncios por grupo</h2>
        <?php foreach ($grupos as $g):
            $lista = $anunciosPorGrupo[(int) $g['grupo_id']] ?? [];
        ?>
            <section class="adset-block card card--tabla" id="grupo-<?= (int) $g['grupo_id'] ?>">
                <header class="adset-block__header">
                    <h3><?= $view->e((string) $g['grupo']) ?></h3>
                    <span class="muted"><?= count($lista) ?> anuncio<?= count($lista) === 1 ? '' : 's' ?> · <?= $view->e($conMoneda($g['gasto'])) ?></span>
                </header>
                <?php if ($lista === []): ?>
                    <p class="muted">Sin anuncios con actividad en el período.</p>
                <?php else: ?>
                    <div class="tabla-scroll">
                        <table class="table table--datos">
                            <thead>
                                <tr>
                                    <th scope="col">Anuncio</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col" class="num">Inversión</th>
                                    <th scope="col" class="num">Impresiones</th>
                                    <th scope="col" class="num">Clics</th>
                                    <th scope="col" class="num">CTR</th>
                                    <th scope="col" class="num">CPC</th>
                                    <th scope="col" class="num">Conversiones</th>
                                    <th scope="col" class="num">Costo/conv.</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($lista as $a): ?>
                                <tr>
                                    <td>
                                        <strong><?= $view->e($tituloAnuncio($a)) ?></strong>
                                        <?php if ($a['descripciones'] !== []): ?>
                                            <br><small class="muted"><?= $view->e(mb_strimwidth($a['descripciones'][0], 0, 140, '…')) ?></small>
                                        <?php endif; ?>
                                        <br><small class="muted">
                                            <?= $view->e(EtiquetasGoogle::tipoAnuncio($a['tipo'])) ?>
                                            <?php if (!empty($a['url_final'])): ?>
                                                · <a href="<?= $view->e((string) $a['url_final']) ?>" target="_blank" rel="noopener noreferrer"><?= $view->e((string) (parse_url((string) $a['url_final'], PHP_URL_HOST) ?: $a['url_final'])) ?> ↗</a>
                                            <?php endif; ?>
                                        </small>
                                    </td>
                                    <td><?= $view->e(EtiquetasGoogle::estado($a['estado'])) ?></td>
                                    <td class="num"><?= $view->e($conMoneda($a['gasto'])) ?></td>
                                    <td class="num"><?= $fmtNum($a['impresiones']) ?></td>
                                    <td class="num"><?= $fmtNum($a['clicks']) ?></td>
                                    <td class="num"><?= $fmtPct($a['ctr']) ?></td>
                                    <td class="num"><?= $view->e($conMoneda($a['cpc'])) ?></td>
                                    <td class="num"><?= $a['conversiones'] > 0 ? $fmtDec($a['conversiones']) : '—' ?></td>
                                    <td class="num"><?= $view->e($conMoneda($a['costo_por_conversion'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
