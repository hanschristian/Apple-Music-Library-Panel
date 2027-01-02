<?php
/**
 * The links of the header and of the footer.
 *
 * @var list<MusicLibrary\Render\Menu> $menus
 * @var string $footerText setting with the text of the footer in this language
 */
use MusicLibrary\Panel\MenuEditor;
use MusicLibrary\Render\Menu;

$groups = [];
foreach ($menus[0]->targets() as $group => $targets) {
    $groups[$form->text("menus.$group")] = $targets;
}
$known = array_replace(...array_values($groups));
$button = static fn (string $do, string $at, string $sign, string $name): string => '<button type="submit" class="mini" name="do" value="'
    . "$do:$at\" title=\"{$form->t("block_buttons.$do", ['name' => $name])}\" aria-label=\"{$form->t("block_buttons.$do", ['name' => $name])}\">$sign</button>";
$list = function (Menu $menu, string $list, array $links) use ($groups, $known, $form, $button): string {
    $html = "<ul class=\"links\" data-column=\"$list\" data-form=\"menu-{$menu->place}\">";
    foreach ($links as $j => $link) {
        $to = $link['to'];
        $default = $menu->defaultText($link);
        $name = $link['texts'][$this->text->language] ?? $default;
        $page = str_starts_with($to, 'own:') ? $this->ownPages()[(int) substr($to, 4)] ?? null : [];
        $problem = $page === null ? 'no_page' : (($page['published'] ?? true) ? null : 'draft');
        $html .= "<li class=\"block\" data-id=\"$list.$j\">"
            . $form->select("to[$list][$j]", 'menus.to', (isset($known[$to]) ? [] : [$to => $default]) + $groups, $to)
            . $form->input("text[$list][$j]", 'menus.text', $link['texts'][$this->text->language] ?? '', ['placeholder' => $default, 'maxlength' => 100])
            . '<span>' . $button('up', "$list.$j", '↑', $name) . $button('down', "$list.$j", '↓', $name) . $button('remove', "$list.$j", '×', $name)
            . '</span>' . ($problem === null ? '' : "<p class=\"error\">{$form->t("menus.$problem")}</p>") . '</li>';
    }
    return "$html</ul>";
};
?>
<?php foreach ($menus as $menu): ?>
<?php
    $place = $menu->place;
    $data = $menu->data();
    $places = $columns = [];
    foreach ($data['columns'] as $i => $column) {
        $places[$i] = $menu->title($column) ?: $form->text("menus.column_$place") . ' ' . $i + 1;
        $columns[$i] = "<fieldset><legend>{$form->t("menus.column_$place")}</legend><div class=\"links-title\">"
            . $form->input("title[$i]", 'menus.column_title', $column['titles'][$this->text->language] ?? '', [
                'placeholder' => $menu->defaultTitle($column), 'maxlength' => 100,
            ]) . '<span>' . $button('left', (string) $i, '←', $places[$i]) . $button('right', (string) $i, '→', $places[$i])
            . $button('drop', (string) $i, '×', $places[$i]) . '</span></div>' . $list($menu, (string) $i, $column['links']) . '</fieldset>';
    }
    $line = "<fieldset><legend>{$form->t("menus.line_$place")}</legend>{$list($menu, MenuEditor::LINE, $data['line'])}</fieldset>";
    $line_place = [MenuEditor::LINE => $form->text("menus.line_$place")];
?>
<section class="card" aria-labelledby="menu_<?= $place ?>-h"><?= $form->head("menu_$place") ?>
<?= $form->open('links', "id=\"menu-$place\" data-live data-change") ?><?= $form->hidden('menu', $place) ?><button type="submit" name="do" value="save" title="<?= $form->t('buttons.save_title') ?>" hidden><?= $form->t('buttons.save') ?></button>
<div class="menu-lists">
<?= $place === Menu::HEADER ? $line . implode('', $columns) : implode('', $columns) . $line ?>

</div>
<p class="save"><?= $form->button('save', 'primary') ?></p>
</form>
<details><summary title="<?= $form->t('menus.add_title') ?>"><?= $form->t('menus.add') ?></summary>
<?= $form->open('link-add', 'data-live', 'fields') ?><?= $form->hidden('menu', $place) ?>
<?= $form->select('to', 'menus.to', $groups + [MenuEditor::OTHER => $form->text('menus.other')], '') ?>
<?= $form->input('address', 'menus.address', '', ['maxlength' => 500, 'placeholder' => 'https://']) ?>
<?= $form->input('text', 'menus.text', '', ['maxlength' => 100]) ?>
<?= $form->select('list', 'menus.place', $place === Menu::HEADER ? $line_place + $places : $places + $line_place, '') ?>
<p><?= $form->button('add', 'minor') ?></p></form>
</details>
<details><summary title="<?= $form->t("menus.new_{$place}_title") ?>"><?= $form->t("menus.new_$place") ?></summary>
<?= $form->open('column-add', 'data-live', 'inline') ?><?= $form->hidden('menu', $place) ?><?= $form->input('title', 'menus.column_title', '', ['maxlength' => 100]) ?><?= $form->button('add', 'minor') ?></form>
</details>
</section>
<?php endforeach ?>
<section class="card" aria-labelledby="footer_text-h"><?= $form->head('footer_text') ?>
<?= $form->open('settings', 'data-autosave') ?>
<?= $form->setting($footerText, 'settings.site.footer', $this->customText('footer')) ?>
<p class="hint"><?= $form->t('menus.credits', ['address' => $this->base . 'credits/']) ?></p>
<?= $form->setting('site.footer_languages') ?><?= $form->setting('site.footer_themes') ?>
<?= $form->save() ?>
</section>
