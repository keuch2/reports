<?php
/**
 * Conjuntos de anuncios (tabla) y anuncios individuales (tarjetas) de una
 * campaña de Meta. Lo comparten el detalle de campaña del cliente, la vista
 * previa del admin y el reporte combinado.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var list<array<string,mixed>> $adsets DashboardService::adsetsDeCampaniaConMetricas()
 * @var array<int, list<array<string,mixed>>> $anuncios_por_adset Anuncios agrupados por adset_id.
 * @var string $objetivoCampania Objetivo de la campaña (para el label de resultados por grupo).
 * @var string $mon
 * @var \Closure $fmtMoneda Número sin moneda.
 * @var \Closure $fmtNum
 * @var \Closure $fmtPct
 * @var string $labelResultadosCorto
 * @var bool $ocultarConversaciones
 * @var bool $ocultarLeads
 */

use MisterCo\Reports\Domain\ObjetivoCampania;
?>
    <article class="card">
        <h2>Grupos de anuncios (<?= count($adsets) ?>)</h2>
        <?php if ($adsets === []): ?>
            <p class="muted">No hay grupos de anuncios visibles para este rango.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Grupo</th>
                        <th>Estado</th>
                        <th class="num">Gasto</th>
                        <th class="num">Impresiones</th>
                        <th class="num">Clicks</th>
                        <th class="num">CTR</th>
                        <th class="num">CPC</th>
                        <th class="num">Resultados</th>
                        <th class="num">Costo p/resultado</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($adsets as $g):
                    // Objetivo efectivo POR FILA: goals genéricos (REACH/IMPRESSIONS)
                    // caen al objetivo de campaña — igual que el CASE que calcula
                    // el número de resultados, para que label y número coincidan.
                    $sublabelSrc = ObjetivoCampania::objetivoEfectivo(
                        (string) ($g['optimization_goal'] ?? ''),
                        (string) ($g['objetivo_campania'] ?? $objetivoCampania)
                    );
                    $labelCorto = ObjetivoCampania::nombreCortoResultados((string) $sublabelSrc);
                ?>
                    <tr>
                        <td><strong><?= $view->e((string) $g['adset_nombre']) ?></strong>
                            <?php if ($g['optimization_goal'] && !ObjetivoCampania::esGoalGenerico((string) $g['optimization_goal'])): ?>
                                <br><small class="muted"><?= $view->e((string) $g['optimization_goal']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= $view->estadoMeta($g['estado'] ?? null) ?></td>
                        <td class="num"><?= $view->e($mon) ?> <?= $fmtMoneda($g['gasto']) ?></td>
                        <td class="num"><?= $fmtNum($g['impresiones']) ?></td>
                        <td class="num"><?= $fmtNum($g['clicks']) ?></td>
                        <td class="num"><?= $fmtPct($g['ctr']) ?></td>
                        <td class="num"><?= $g['cpc'] !== null ? $fmtMoneda($g['cpc']) : '—' ?></td>
                        <td class="num">
                            <?php if (((int) ($g['resultados'] ?? 0)) > 0): ?>
                                <?= $fmtNum($g['resultados']) ?>
                                <br><small class="muted"><?= $view->e(mb_strtolower($labelCorto)) ?></small>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="num">
                            <?php if (isset($g['costo_por_resultado']) && $g['costo_por_resultado'] !== null): ?>
                                <?= $view->e($mon) ?> <?= $fmtMoneda($g['costo_por_resultado']) ?>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </article>

    <article class="card">
        <h2>Anuncios</h2>
        <?php $totalAds = array_sum(array_map('count', $anuncios_por_adset)); ?>
        <?php if ($totalAds === 0): ?>
            <p class="muted">No hay anuncios visibles para este rango.</p>
        <?php else: ?>
            <p class="muted"><?= $totalAds ?> anuncio<?= $totalAds === 1 ? '' : 's' ?> distribuido<?= $totalAds === 1 ? '' : 's' ?> en los grupos de arriba.</p>

            <?php foreach ($adsets as $g): ?>
                <?php $listaAds = $anuncios_por_adset[(int) $g['id']] ?? []; ?>
                <?php if ($listaAds === []) continue; ?>
                <section class="adset-block">
                    <header class="adset-block__header">
                        <h3><?= $view->e((string) $g['adset_nombre']) ?></h3>
                        <span class="muted"><?= count($listaAds) ?> anuncio<?= count($listaAds) === 1 ? '' : 's' ?> · <?= $view->e($mon) ?> <?= $fmtMoneda($g['gasto']) ?> gasto</span>
                    </header>
                    <div class="ads-list">
                        <?php foreach ($listaAds as $a): ?>
                            <?= $view->renderPartial('partials/anuncio_card', [
                                'a' => $a,
                                'mon' => $mon,
                                'fmtMoneda' => $fmtMoneda,
                                'fmtNum' => $fmtNum,
                                'fmtPct' => $fmtPct,
                                'labelResultadosCorto' => $labelResultadosCorto,
                                'ocultarConversaciones' => $ocultarConversaciones,
                                'ocultarLeads' => $ocultarLeads,
                            ]) ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </article>

