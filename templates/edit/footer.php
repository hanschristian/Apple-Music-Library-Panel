<?php
/**
 * The footer while a page is being changed. It is the same on the whole website.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var MusicLibrary\Render\Footer $footer
 * @var string $textSetting setting with the text of the footer in this language
 * @var bool $hasLanguages the website has more than one
 */
$data = $footer->data();
$button = static fn (string $do, string $at, string $sign, string $name): string => '<button class="mini" name="do" value="'
    . "$do:$at\" title=\"{$form->t("block_buttons.$do", ['name' => $name])}\" aria-label=\"{$form->t("block_buttons.$do", ['name' => $name])}\">$sign</button>";
$list = function (string $list, array $links) use ($footer, $form, $button): string {
    $html = "<ul class=\"edit-links\" data-column=\"$list\">";
    foreach ($links as $j => $link) {
        $default = $footer->defaultText($link);
        $name = $link['texts'][$this->text->language] ?? $default;
        $page = str_starts_with($link['to'], 'own:') ? $this->ownPages()[(int) substr($link['to'], 4)] ?? null : [];
        $problem = $page === null ? 'no_page' : (($page['published'] ?? true) ? null : 'draft');
        $html .= "<li data-id=\"$list.$j\"><input type=\"text\" name=\"text[$list][$j]\" value=\""
            . self::e($link['texts'][$this->text->language] ?? '') . '" placeholder="' . self::e($default) . '" maxlength="100" aria-label="'
            . $form->t('footer.link_text', ['name' => $default]) . '" title="' . self::e($link['to']) . '"><span>'
            . $button('up', "$list.$j", '↑', $name) . $button('down', "$list.$j", '↓', $name) . $button('remove', "$list.$j", '×', $name)
            . '</span>' . ($problem === null ? '' : "<small>{$form->t("footer.$problem")}</small>") . '</li>';
    }
    return "$html</ul>";
};
$places = [];
foreach ($data['columns'] as $i => $column) {
    $places[$i] = $footer->title($column) ?: $form->text('footer.column') . ' ' . $i + 1;
}
$places['line'] = $form->text('footer.line');
?>
<section class="card own" aria-labelledby="footer-h"><h2 id="footer-h"><?= $form->t('footer.title') ?></h2><p class="hint"><?= $form->t('footer.note') ?></p>
<?= $editor->open('footer', 'id="edit-footer" data-live') ?><button name="do" value="save" hidden><?= $form->t('buttons.save') ?></button>
<div class="edit-footer">
<?php foreach ($data['columns'] as $i => $column): ?>
<div><div class="edit-links-title"><input type="text" name="title[<?= $i ?>]" value="<?= self::e($column['titles'][$this->text->language] ?? '') ?>" placeholder="<?= self::e($footer->defaultTitle($column)) ?>" maxlength="100" aria-label="<?= $form->t('footer.column_title') ?>" title="<?= $form->t('footer.column_title') ?>"><span><?= $button('left', (string) $i, '←', $places[$i]) ?><?= $button('right', (string) $i, '→', $places[$i]) ?><?= $button('drop', (string) $i, '×', $places[$i]) ?></span></div>
<?= $list((string) $i, $column['links']) ?></div>
<?php endforeach ?>
</div>
<p class="label"><?= $form->t('footer.line') ?></p>
<?= $list('line', $data['line']) ?>
<p class="save"><?= $form->button('save', 'small') ?></p>
</form>
<h3><?= $form->t('footer.add') ?></h3>
<?= $editor->open('footer-add', 'data-live', 'inline') ?>
<?= $form->select('to', 'footer.to', ['' => $form->text('footer.address')] + $footer->targets(), '') ?>
<?= $form->input('address', 'footer.address', '', ['maxlength' => 500, 'placeholder' => 'https://']) ?>
<?= $form->input('text', 'footer.text', '', ['maxlength' => 100]) ?>
<?= $form->select('list', 'footer.place', $places, '0') ?>
<?= $form->button('add', 'small') ?></form>
<?= $editor->open('footer-column', 'data-live', 'inline') ?><?= $form->input('title', 'footer.new_column', '', ['maxlength' => 100]) ?><?= $form->button('add', 'small') ?></form>
<?= $editor->open('settings', 'data-autosave') ?>
<?= $form->setting($textSetting, 'settings.site.footer', $this->customText('footer')) ?>
<?= $hasLanguages ? $form->setting('site.footer_languages') : '' ?><?= $form->setting('site.footer_themes') ?>
<?= $form->save() ?>
<?= $editor->open('footer-reset', 'data-live') ?><p class="hint"><?= $form->t('footer.reset_hint') ?></p><p><?= $form->button('reset', 'small') ?></p></form>
</section>
