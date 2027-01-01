<?php
/** Blocks of the listening history: every play, one by one. */
return [
    'header' => function (array $page): void {
        $history = $page['history'];
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(
                $this->n('units.play', $history['total']),
                $history['total'] ? $this->t('recent.span', [
                    'first' => $this->text->date($history['first']),
                    'last' => $this->text->date($history['last']),
                ]) : '',
                $this->pageOf($page['pager'])
            ),
            'text' => '<p class="m">' . $this->t('recent.sources') . '</p>',
        ]);
    },

    'plays' => function (array $page): void { ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>">
<?php if ($page['plays']): ?>
<ol class="rows">
<?php foreach ($page['plays'] as $play): ?>
<?php $song = $play['song'] ?>
<li><?= $song ? $this->playable($song) : $this->cover(null) ?><span class="main"><span class="t"><?= $song ? $this->song($song) : '<span>' . self::e($this->cut($play['title'])) . '</span>' ?></span><span class="s"><?= $song ? $this->facts($this->artist($song), $this->album($song)) : $this->facts(self::e($play['artist']), self::e($play['album'])) ?></span></span><span class="v"><?= $this->time($play['played_at']) ?></span>
<?php endforeach ?>
</ol>
<?php else: ?>
<p class="m"><?= $this->t('recent.empty') ?></p>
<?php endif ?>
<?= $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
<?php },
];
