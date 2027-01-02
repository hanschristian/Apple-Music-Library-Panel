<?php
/** Blocks of the page of the recommendations. The form is not here, so that the robots do not find it. */
return [
    'header' => function (array $page): void {
        $text = '<p class="lead">' . $this->t('recommend.intro') . '</p>';
        if ($this->takes('recommend')) {
            $text .= '<form action="' . $this->url('recommend/') . '"><button type="submit" class="btn primary" name="write" title="'
                . $this->t('recommend.write_title') . '">' . $this->t('recommend.write') . '</button></form>';
        }
        echo $this->partial('header', ['title' => $page['name'], 'text' => $text]);
    },

    'accepted' => function (array $page, array $block): void {
        $songs = $this->recommendations->listed('published', $this->catalog, $block['limit']); ?>
<section class="card" aria-labelledby="accepted-h"><?= $this->head('accepted-h', $this->text->t('modules.accepted.title'), null, 'accepted') ?>
<?php if ($songs): ?>
<ul class="comments">
<?php foreach ($songs as $item): ?>
<li><p class="by"><strong><?= $item['song'] ? $this->song($item['song']) : self::e($item['title']) ?></strong> <?= $item['song'] ? $this->artist($item['song']) : self::e($item['artist']) ?><?= $item['song'] ? ' <span class="chip">' . $this->t('recommend.in_library') . '</span>' : '' ?> <?= $this->time($item['created_at'], true) ?></p>
<?= $item['text'] === '' ? '' : '<div class="said">' . $this->paragraphs($item['text']) . '</div>' ?>
</li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p class="note"><?= $this->t('recommend.none') ?></p>
<?php endif ?>
</section>
<?php },
];
