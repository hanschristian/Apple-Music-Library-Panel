<?php
/** Blocks of the page that compares an account of Last.fm with the plays of the owner. */
$artists = function (string $id, string $title, string $help, array $rows, string $plays): string {
    $items = implode('', array_map(fn (array $row, int $i): string => '<li><span class="i n">' . $i + 1 . '</span><span class="main"><span class="t">'
        . ($row['artist_path'] === null ? '<span>' . self::e($row['artist']) . '</span>' : $this->link($row['artist_path'], $row['artist'])) . '</span></span><span class="v">' . $this->n('units.play', $row[$plays]) . "</span>\n", $rows, array_keys($rows)));
    return "<section class=\"card\" aria-labelledby=\"$id\"><h2 id=\"$id\">{$this->t($title)}</h2><p class=\"m\">{$this->t($help)}</p>"
        . ($items === '' ? "<p>{$this->t('compare.nothing')}</p>" : "<ol class=\"rows\">\n$items</ol>") . "</section>\n";
};

return [
    'header' => function (array $page): void {
        ob_start(); ?>
<p class="lead"><?= $this->t('compare.intro') ?></p>
<?php if ($page['problem'] !== null): ?>
<p class="notice" id="compare-problem" role="alert"><?= $this->t("compare.problems.{$page['problem']}") ?></p>
<?php endif ?>
<form class="write" method="post" action="<?= $this->url('compare/') ?>">
<label for="user"><?= $this->t('compare.user') ?></label>
<input id="user" name="user" value="<?= self::e($page['user']) ?>" maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false" required<?= $page['problem'] === null ? '' : ' aria-invalid="true" aria-describedby="compare-problem"' ?>>
<p class="m"><?= $this->t('compare.privacy') ?></p>
<button class="btn primary" title="<?= $this->t('compare.button_title') ?>"><?= $this->t('compare.button') ?></button>
</form>
<?php
        echo $this->partial('header', ['title' => $page['name'], 'text' => (string) ob_get_clean()]);
    },

    'comparison' => function (array $page) use ($artists): void {
        $result = $page['result'];
        if ($result === null) {
            return;
        } ?>
<section class="card" aria-labelledby="common-h"><h2 id="common-h"><?= $this->t('compare.affinity', ['percent' => $this->text->percent(round($result['affinity'], 2), 1)]) ?></h2>
<p class="m"><?= $this->t('compare.affinity_help') ?></p>
<?php if ($result['common']): ?>
<p><?= $this->n('compare.common', $result['total']) ?></p>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $this->t('table.artist') ?><th scope="col" class="n"><?= $this->t('compare.yours') ?><th scope="col" class="n"><?= $this->t('compare.mine') ?></thead>
<tbody>
<?php foreach ($result['common'] as $row): ?>
<tr><td><?= $this->link($row['artist_path'], $row['artist']) ?><td class="n"><?= $this->number($row['yours']) ?><td class="n"><?= $this->number($row['mine']) ?>

<?php endforeach ?>
</tbody></table></div>
<?php else: ?>
<p><?= $this->t('compare.none') ?></p>
<?php endif ?>
</section>
<?= $artists('for-you-h', 'compare.for_you', 'compare.for_you_help', $result['for_you'], 'mine') ?>
<?= $artists('for-me-h', 'compare.for_me', 'compare.for_me_help', $result['for_me'], 'yours') ?>
<?php },
];
