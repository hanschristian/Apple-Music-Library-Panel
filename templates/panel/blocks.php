<?php
/**
 * List of the blocks of a column.
 *
 * @var list<array<string, mixed>> $blocks
 * @var string $page
 * @var string|null $column
 * @var MusicLibrary\Panel\Form $form
 */
?>
<ol class="blocks" data-column="<?= $column ?? 'right' ?>">
<?php foreach ($blocks as $i => $block): ?>
<?= $this->render('panel/block', [
    'block' => $block, 'page' => $page, 'column' => $column, 'form' => $form, 'isFirst' => $i === 0,
    'isLast' => $i === count($blocks) - 1,
]) ?>
<?php endforeach ?>
</ol>
