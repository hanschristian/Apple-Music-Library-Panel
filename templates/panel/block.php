<?php
/**
 * One block of a page.
 *
 * @var array<string, mixed> $block block, enabled and limit
 * @var string $page
 * @var string|null $column left, right or, on the home page, null
 * @var bool $isFirst
 * @var bool $isLast
 */
$name = $block['block'];
$title = $this->text->t("panel.blocks.$name");
$button = fn (string $do, string $sign, string $class = ''): string => '<button class="mini" name="do" value="'
    . "$do:$name\" title=\"" . $this->t("panel.block_buttons.$do", ['name' => $title]) . '" aria-label="'
    . $this->t("panel.block_buttons.$do", ['name' => $title]) . "\">$sign</button>";
?>
<li class="inner block<?= $block['enabled'] ? '' : ' off' ?>" data-id="<?= $name ?>">
<?php if ($column === null): ?>
<?= $form->check("on[$name]", self::e($title), $block['enabled'], hint: $this->t("panel.blocks.{$name}_about")) ?>
<?php else: ?>
<span class="name"><?= self::e($title) ?><small><?= $this->t("panel.blocks.{$name}_about") ?></small></span>
<?php endif ?>
<?php if (isset($block['limit'])): ?>
<label class="limit"><?= $this->t('panel.items') ?> <input type="number" name="limit[<?= $name ?>]" value="<?= $block['limit'] ?>" min="1" max="100" required aria-label="<?= $this->t('panel.items_of', ['name' => $title]) ?>"></label>
<?php endif ?>
<span class="moves"><?= $isFirst ? '' : $button('up', '↑') ?><?= $isLast ? '' : $button('down', '↓') ?><?php if ($column !== null): ?><?= $button('cross', $column === 'left' ? '→' : '←') ?><?= $button('remove', '×') ?><?php endif ?></span>
</li>
