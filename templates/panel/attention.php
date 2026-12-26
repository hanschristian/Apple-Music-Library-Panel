<?php
/**
 * @var string $list
 * @var int $total
 * @var list<array{name: string, detail: string, path: ?string}> $items
 * @var array<string, mixed> $pager
 */
?>
<div class="card"><p><?= $form->t("attention.{$list}_help") ?></p>
<?php if ($items): ?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $form->t('name_column') ?></th><th scope="col"><?= $form->t('detail_column') ?></th><?= $list === 'artists_country' ? '<th scope="col">' . $this->t('table.country') . '</th>' : '' ?></tr></thead>
<tbody>
<?php foreach ($items as $item): ?>
<tr><td><?= $this->link($item['path'], $item['name'], $this->text->t('panel.view_page')) ?></td><td><?= self::e($item['detail']) ?></td><?php if ($list === 'artists_country'): ?><td><a href="<?= $this->url('admin/names/?tab=countries&artist=' . rawurlencode($item['name'])) ?>" title="<?= $form->t('add_country_title', ['name' => $item['name']]) ?>"><?= $form->t('add_country') ?></a></td><?php endif ?></tr>
<?php endforeach ?>
</tbody></table></div>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
<?php else: ?>
<p><?= $form->t('nothing') ?></p>
<?php endif ?>
</div>
