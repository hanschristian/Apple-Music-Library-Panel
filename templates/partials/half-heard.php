<?php
/**
 * Albums with how many of their songs have been heard.
 *
 * @var list<array<string, mixed>> $albums from DiscoveryStore::halfHeard()
 */
?>
<ol class="rows">
<?php foreach ($albums as $album): ?>
<li><?= $this->cover($album['path']) ?><span class="main"><span class="t"><?= $this->album($album) ?></span><span class="s"><?= $this->facts($this->artist($album), $this->year($album['year'])) ?></span></span><span class="v"><?= $this->t('discover.heard', ['n' => $this->text->number($album['heard']), 'total' => $this->text->number($album['songs'])]) ?></span>
<?php endforeach ?>
</ol>
