<?php
/**
 * Songs that can be voted for.
 *
 * @var list<array<string, mixed>> $songs with their votes in value when they are ranked
 * @var bool $isRanked
 * @var string $asked what was searched for, to come back to it
 */
$asked ??= '';
$isOpen = $this->takes('votes');
?>
<form method="post" action="<?= $this->url('votes/') ?>"><?= $asked === '' ? '' : '<input type="hidden" name="q" value="' . self::e($asked) . '">' ?>
<ol class="rows<?= $isRanked ? ' ranked' : '' ?>">
<?php foreach ($songs as $i => $song): ?>
<li><?= $isRanked ? '<span class="i n">' . $i + 1 . '</span>' : '' ?><?= $this->cover($song['album_path']) ?><span class="main"><span class="t"><?= $this->song($song) ?></span><span class="s"><?= $this->artist($song) ?></span></span><span class="v"><?= $isOpen ? $this->voteButton($song, $isRanked ? $song['value'] : null) : $this->n('units.vote', $song['value'] ?? 0) ?></span>
<?php endforeach ?>
</ol><p class="voted" role="status"></p></form>
