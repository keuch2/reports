<?php
/**
 * Grupos de anuncios y anuncios (tarjetas con su vista previa) de una campaña
 * de TikTok Ads. Lo comparten el detalle de campaña y el reporte combinado.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var string $moneda
 * @var list<array<string,mixed>> $grupos TiktokAdsRepository::porGrupo()
 * @var list<array<string,mixed>> $anuncios TiktokAdsRepository::porAnuncio()
 */

use MisterCo\Reports\Domain\EtiquetasTiktok;

$decimales = $moneda === 'PYG' ? 0 : 2;
$fmtMoneda = static fn ($v): string => $v === null ? '—' : trim($moneda . ' ' . number_format((float) $v, $decimales, ',', '.'));
$fmtNum = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 2, ',', '.') . '%';
$anunciosPorGrupo = [];
foreach ($anuncios as $a) {
    $anunciosPorGrupo[(int) $a['grupo_id']][] = $a;
}
?>
        <h2>Grupos de anuncios y anuncios</h2>
        <?php foreach ($grupos as $g):
            $estadoGrupo = EtiquetasTiktok::estado($g['estado']);
        ?>
            <section class="adset-block">
                <header class="adset-block__header">
                    <h3><?= $view->e((string) $g['grupo']) ?></h3>
                    <span class="estado <?= $estadoGrupo['clase'] ?>"><?= $view->e($estadoGrupo['texto']) ?></span>
                    <span class="muted"><?= $view->e($fmtMoneda($g['gasto'])) ?> · <?= $fmtNum($g['impresiones']) ?> impresiones · CTR <?= $fmtPct($g['ctr']) ?></span>
                </header>
                <div class="ads-list">
                    <?php foreach ($anunciosPorGrupo[(int) $g['grupo_id']] ?? [] as $a):
                        $thumb = $view->urlImagen($a['imagen_local'] ?? null, $a['imagen_url'] ?? null);
                        $filas = [
                            [['Inversión', $fmtMoneda($a['gasto'])], ['Impresiones', $fmtNum($a['impresiones'])]],
                            [['Alcance', $fmtNum($a['alcance'])], ['Clics', $fmtNum($a['clicks'])]],
                            [['CTR', $fmtPct($a['ctr'])], ['CPC', $fmtMoneda($a['cpc'])]],
                            [['Reproducciones', $fmtNum($a['reproducciones'])], ['Vistas completas', $fmtNum($a['vistas_completas'])]],
                            [['Interacciones', $fmtNum($a['interacciones'])], ['Conversiones', $fmtNum($a['conversiones'])]],
                        ];
                    ?>
                        <article class="ad-card">
                            <div class="ad-card__media">
                                <?php if ($thumb !== ''): ?>
                                    <img src="<?= $view->e($thumb) ?>" alt="<?= $view->e((string) $a['nombre']) ?>" loading="lazy" referrerpolicy="no-referrer">
                                    <span class="ad-card__type"><?= $a['video_id'] ? 'Video' : 'Imagen' ?></span>
                                <?php else: ?>
                                    <div class="ad-card__placeholder" role="img" aria-label="<?= $a['video_id'] ? 'Anuncio de video sin vista previa' : 'Anuncio sin vista previa' ?>">
                                        <span style="text-align:center"><?= $view->icono('tiktok', 40) ?><br><?= $a['video_id'] ? 'Video · TikTok no da acceso a la vista previa' : 'Sin vista previa' ?></span>
                                    </div>
                                    <?php if ($a['video_id']): ?><span class="ad-card__type">Video</span><?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="ad-card__content">
                                <header class="ad-card__header">
                                    <h3 class="ad-card__title"><?= $view->e((string) $a['nombre']) ?></h3>
                                </header>
                                <?php if (!empty($a['texto'])): ?>
                                    <p class="ad-card__copy"><?= $view->e(mb_strimwidth((string) $a['texto'], 0, 320, '…')) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($a['url_destino'])): ?>
                                    <p class="ad-card__links"><a href="<?= $view->e((string) $a['url_destino']) ?>" target="_blank" rel="noopener noreferrer">Link de destino ↗</a></p>
                                <?php endif; ?>
                                <table class="ad-card__metrics-table">
                                    <tbody>
                                    <?php foreach ($filas as $fila): ?>
                                        <tr>
                                            <?php foreach ($fila as [$etiqueta, $valor]): ?>
                                                <th><?= $view->e($etiqueta) ?></th>
                                                <td><?= $view->e($valor) ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
