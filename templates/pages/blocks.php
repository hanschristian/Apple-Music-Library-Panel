<?php
/**
 * A page made of blocks: templates/blocks/ has them, and MusicLibrary\Render\Layout their order.
 *
 * @var array<string, mixed> $page
 */
?>
<?= isset($page['crumbs']) ? $this->partial('crumbs', ['links' => $page['crumbs'], 'here' => $page['name']]) : '' ?>
<?= $this->layout->has($page['type'], 'header') ? '' : '<h1 class="spoken">' . self::e($page['name'] ?: $this->custom('title')) . '</h1>' ?>
<?= $this->blocks($page['type'], $page) ?>
