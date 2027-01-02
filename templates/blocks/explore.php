<?php
/** Blocks of the page of the sections to explore. */
use MusicLibrary\Render\Discoveries;

return [
    'header' => function (array $page): void {
        echo $this->partial('header', ['title' => $page['name'], 'text' => "<p class=\"lead\">{$this->t('explore.intro')}</p>"]);
    },

    'sections' => function (): void {
        $decades = $this->catalog->decades();
        $sections = [
            'combine' => ['combine/', '', $this->t('explore.combine_chip')],
            'dates' => ['date/', '', $this->facts(
                $this->n('units.decade', count($decades)),
                $this->n('units.year', count($this->catalog->years()))
            )],
            'languages' => ['language/', ' origin', $this->n('units.language', count($this->catalog->terms('language')))],
            'countries' => ['country/', ' origin', $this->n('units.country', count($this->catalog->terms('country')))],
            'discover' => ['discover/', '', $this->t('explore.discover_chip', ['n' => count(Discoveries::LISTS)])],
        ]; ?>
<ul class="hub">
<?php foreach ($sections as $name => [$path, $class, $total]): ?>
<li><a class="card" href="<?= $this->url($path) ?>" title="<?= $this->t("nav_titles.$name") ?>"><strong><?= $this->t("nav.$name") ?></strong><span><?= $this->t("explore.$name") ?></span> <span class="chip<?= $class ?>"><?= $total ?></span></a></li>
<?php endforeach ?>
</ul>
<?php },
];
