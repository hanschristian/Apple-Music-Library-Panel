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
            'translations' => array_filter(Languages::ALL, $this->isTranslated(...), ARRAY_FILTER_USE_KEY),
        ];
    }

    /**
     * The default language has the texts of the website, so it is not one to translate them into. Texts that were
     * written for it before being the default one still count (View::customText), so they can be changed until they are empty.
     */
    private function isTranslated(string $language): bool
    {
        $settings = $this->desk->view->settings;
        return $language !== $this->desk->language || array_filter(
            Fields::TRANSLATED,
            static fn (string $field): bool => isset($settings["site.translations.$language.$field"])
        ) !== [];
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
