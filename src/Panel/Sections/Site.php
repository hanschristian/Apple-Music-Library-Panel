<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Fields;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;

/** Title, icon, languages and texts of the website. */
final class Site extends Section
{
    public function show(Request $request): array
    {
        return [
            'template' => 'site', 'title' => $this->t('nav.site'), 'icon' => $this->desk->view->icon(),
            'texts' => $this->texts(),
        ];
    }

    /**
     * The texts of the website in each language, the default one first. Until they are saved there, those of the
     * default one are the general ones (Desk::saveSettings).
     *
     * @return array<string, array<string, string|null>> values by language and field
     */
    private function texts(): array
    {
        $settings = $this->desk->view->settings;
        $default = $this->desk->language;
        $texts = [];
        foreach ([$default, ...array_diff(array_keys(Languages::ALL), [$default])] as $language) {
            foreach (Fields::TRANSLATED as $field) {
                $texts[$language][$field] = $settings["site.translations.$language.$field"]
                    ?? ($language === $default ? $settings["site.$field"] ?? null : null);
            }
        }
        return $texts;
    }

    public function act(string $action, Request $request): Outcome
    {
        if (!in_array($action, ['icon', 'icon-remove'], true)) {
            return parent::act($action, $request);
        }
        $new = null;
        if ($action === 'icon') {
            $new = $this->desk->pictures->saveIcon($request->files['icon'] ?? null);
            if ($new === null) {
                return Outcome::error('image', field: 'icon');
            }
        }
        $old = $this->desk->settings->get('site.icon');
        $this->desk->settings->edit('site.icon', $new);
        if ($old !== $new) {
            $this->desk->pictures->deleteIcon($old);
        }
        return Outcome::done($new === null ? 'removed' : 'saved');
    }
}
