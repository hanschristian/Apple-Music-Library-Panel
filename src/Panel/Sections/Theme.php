<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Theme as Values;

/** Colours, gradients, glass and what the lists show. */
final class Theme extends Section
{
    public function show(Request $request): array
    {
        return [
            'template' => 'theme', 'title' => $this->t('nav.theme'),
            'theme' => Values::values($this->desk->view->settings),
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        if ($action !== 'reset') {
            return parent::act($action, $request);
        }
        foreach (array_keys($this->desk->settings->all()) as $name) {
            if (str_starts_with($name, 'theme.')) {
                $this->desk->settings->edit($name, null);
            }
        }
        return Outcome::done('reset');
    }
}
