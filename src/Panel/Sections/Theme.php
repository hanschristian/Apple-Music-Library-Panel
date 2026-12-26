<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\GoogleFonts;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Theme as Values;
use MusicLibrary\Sync\Api;

/** Colours, gradients, glass, fonts and what the lists show. */
final class Theme extends Section
{
    public function show(Request $request): array
    {
        return [
            'template' => 'theme', 'title' => $this->t('nav.theme'),
            'theme' => Values::values($this->desk->view->settings),
            'fonts' => array_map(
                fn (array $files): int => $this->desk->fonts()->size(array_column($files, 'file')),
                $this->desk->settings->get(Values::INSTALLED, [])
            ),
            'asked' => $request->field('action') === 'font-install' ? $request->field('name', 60) : '',
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        return match ($action) {
            'fonts' => $this->chooseFonts($request),
            'font-install' => $this->installFont($request),
            'font-remove' => $this->removeFont($request->field('name')),
            'reset' => $this->reset(),
            default => parent::act($action, $request),
        };
    }

    private function chooseFonts(Request $request): Outcome
    {
        $known = ['' => true] + Values::LOCAL + $this->desk->settings->get(Values::INSTALLED, []);
        foreach (Values::FONTS as $element) {
            if (!isset($request->form[$element])) {
                continue;
            }
            $name = $request->field($element);
            if (!isset($known[$name])) {
                return Outcome::error('choice', field: $element);
            }
            $this->desk->settings->edit("theme.fonts.$element", $name === '' ? null : $name);
        }
        return Outcome::done();
    }

    private function installFont(Request $request): Outcome
    {
        if (!$this->desk->hasFolders()) {
            return Outcome::error('font_folder', field: 'name');
        }
        Api::allowLongWork();
        $asked = $request->field('name');
        try {
            [$name, $files] = $this->desk->fonts()->install($asked);
        } catch (InvalidValue $error) {
            return Outcome::invalid($error, 'name');
        }
        $installed = $this->desk->settings->get(Values::INSTALLED, []);
        $old = $installed[$name] ?? [];
        $installed[$name] = $files;
        ksort($installed);
        $this->desk->settings->edit(Values::INSTALLED, $installed);
        $this->desk->fonts()->delete(array_diff(array_column($old, 'file'), array_column($files, 'file')));
        foreach (Values::FONTS as $element) {
            if (in_array($element, (array) ($request->form['use'] ?? []), true)) {
                $this->desk->settings->edit("theme.fonts.$element", $name);
            }
        }
        return Outcome::done('font_installed', ['name' => $name]);
    }

    private function removeFont(string $name): Outcome
    {
        $installed = $this->desk->settings->get(Values::INSTALLED, []);
        if (!isset($installed[$name])) {
            return Outcome::error('form');
        }
        $files = array_column($installed[$name], 'file');
        unset($installed[$name]);
        $this->desk->settings->edit(Values::INSTALLED, $installed ?: null);
        foreach (Values::FONTS as $element) {
            if ($this->desk->settings->get("theme.fonts.$element") === $name) {
                $this->desk->settings->edit("theme.fonts.$element", null);
            }
        }
        $this->desk->fonts()->delete($files);
        return Outcome::done('deleted', ['name' => $name]);
    }

    /** The installed fonts stay, without being used. */
    private function reset(): Outcome
    {
        foreach (array_keys($this->desk->settings->all()) as $name) {
            if (str_starts_with($name, 'theme.')) {
                $this->desk->settings->edit($name, null);
            }
        }
        return Outcome::done('reset');
    }
}
