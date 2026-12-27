<?php
/**
 * Reactions to a song or an album: a button for each kind, with how many it has.
 *
 * @var array<string, mixed> $page
 * @var array<string, int> $counts from ReactionStore::of()
 */
use MusicLibrary\Storage\ReactionStore;

if (!$this->takes('reactions')) {
    return;
}
?>
<section class="card" id="react" aria-labelledby="react-h"><h2 id="react-h" class="label"><?= $this->t('react.title') ?></h2>
<form method="post" action="<?= $this->url('react/') ?>"><input type="hidden" name="on" value="<?= self::e($page['path']) ?>"><p class="chips">
<?php foreach (ReactionStore::KINDS as $kind => $sign): ?>
<button class="btn small" name="kind" value="<?= $kind ?>" title="<?= $this->t("react.kinds.$kind") ?>" aria-label="<?= $this->t("react.kinds.$kind") ?> (<?= $this->n('units.reaction', $counts[$kind]) ?>)"><span aria-hidden="true"><?= $sign ?></span> <?= $this->number($counts[$kind]) ?></button>
<?php endforeach ?>
</p><p class="voted" role="status"><?= isset($page['reacted']) ? $this->t("react.results.{$page['reacted']}") : '' ?></p></form></section>
