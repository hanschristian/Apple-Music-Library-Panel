<?php
$history = $page['history'];
?>
<?= $this->partial('crumbs', ['links' => $page['crumbs'], 'here' => $page['name']]) ?>
<?= $this->partial('header', [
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
]) ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>">
<?php if ($page['plays']): ?>
<ol class="rows">
<?php foreach ($page['plays'] as $play): ?>
<?php $song = $play['song'] ?>
<li><?= $this->cover($song['album_path'] ?? null) ?><span class="main"><span class="t"><?= $song ? $this->song($song) : '<span>' . self::e($this->cut($play['title'])) . '</span>' ?></span><span class="s"><?= $song ? $this->facts($this->artist($song), $this->album($song)) : $this->facts(self::e($play['artist']), self::e($play['album'])) ?></span></span><span class="v"><?= $this->time($play['played_at']) ?></span>
<?php endforeach ?>
</ol>
<?php else: ?>
<p class="m"><?= $this->t('recent.empty') ?></p>
<?php endif ?>
<?= $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
