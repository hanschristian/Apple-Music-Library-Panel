<?php
/**
 * @var array<string, int> $figures
 * @var array<string, int> $attention items of each list
 * @var array{plays: int, matched: int} $plays
 * @var int $photos artists with a photo
 * @var array<string, int> $discogs
 * @var int $updated
 * @var bool $isConnected whether there is an agent
 * @var bool $isWaiting whether it has not started yet
 * @var MusicLibrary\Panel\Access $access
 */
use MusicLibrary\Panel\Sections\Dashboard;

$percent = static fn (int $part, int $whole): string => $whole ? (string) round(100 * $part / $whole) : '0';
$addresses = ['songs' => 'songs/', 'albums' => 'albums/', 'album_artists' => 'artists/', 'countries' => 'country/', 'playlists' => 'playlist/', 'plays' => 'stats/'];
?>
<section class="card" aria-labelledby="library-h"><?= $form->head('library') ?>
<ul class="tiles">
<?php foreach ($figures as $name => $total): ?>
<li class="inner"><span><?= isset($addresses[$name]) ? $this->link($addresses[$name], $this->text->t("panel.figures.$name"), $this->text->t('panel.view_page')) : $form->t("figures.$name") ?></span> <strong><?= $this->number($total) ?></strong></li>
<?php endforeach ?>
</ul>
<p class="hint"><?= $updated ? $form->t('updated', ['date' => $this->text->dateTime($updated)]) : $form->t('never_updated') ?></p>
<?php if ($isConnected): ?>
<?= $form->open('refresh', 'data-live') . $form->button('sync', 'minor primary') ?></form>
<?php if ($isWaiting): ?>
<p class="hint"><?= $form->t('agent.waiting') ?></p>
<?php endif ?>
<?php endif ?>
</section>
<div class="parts">
<section class="card" aria-labelledby="attention-h"><?= $form->head('attention') ?>
<?php if ($attention): ?>
<ul class="lines">
<?php foreach ($attention as $name => $total): ?>
<li><a href="<?= $this->url("admin/?list=$name") ?>" title="<?= $form->t('see_list') ?>"><?= $form->t("attention.$name") ?></a><?= in_array($name, Dashboard::WARNINGS, true) ? ' <span class="chip warn">' . $form->t('warning') . '</span>' : '' ?> <strong class="number"><?= $this->number($total) ?></strong></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p><?= $form->t('nothing') ?></p>
<?php endif ?>
</section>
<section class="card" aria-labelledby="coverage-h"><?= $form->head('coverage') ?>
<ul class="meters">
<?php foreach ([
    ['plays', $plays['matched'], $plays['plays']], ['photos', $photos, $figures['album_artists']],
    ['discogs', $discogs['matched'] + $discogs['chosen'], $figures['albums']],
] as [$name, $part, $whole]): ?>
<li><span><?= $form->t("coverage.$name") ?></span> <strong><?= $form->t('percent', ['n' => $percent($part, $whole)]) ?></strong> <meter min="0" max="<?= max(1, $whole) ?>" value="<?= $part ?>"><?= $percent($part, $whole) ?></meter> <span class="detail"><?= $form->t('part_of', ['n' => $this->text->number($part), 'total' => $this->text->number($whole)]) ?></span></li>
<?php endforeach ?>
</ul>
<?php if ($discogs['review']): ?>
<p><a class="btn minor" href="<?= $this->url('admin/discogs/') ?>" title="<?= $form->t('nav_titles.discogs') ?>"><?= $this->n('panel.to_review', $discogs['review']) ?></a></p>
<?php endif ?>
</section>
</div>
<?php if ($access->user()['totp'] === null && !$access->passkeys()): ?>
<div class="card"><p><?= $form->t('safer') ?></p><p><a class="btn minor" href="<?= $this->url('admin/account/') ?>" title="<?= $form->t('nav_titles.account') ?>"><?= $form->t('nav.account') ?></a></p></div>
<?php endif ?>
