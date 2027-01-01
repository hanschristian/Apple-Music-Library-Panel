<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use Collator;
use MusicLibrary\I18n\Languages;
use MusicLibrary\I18n\Names;
use MusicLibrary\Render\PageCache;
use MusicLibrary\Render\View;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Sync\Api;
use MusicLibrary\Sync\ImageFiles;
use MusicLibrary\Sync\Importer;

/** What the sections of the panel work with. */
final class Desk
{
    public readonly SettingsStore $settings;
    public readonly LibraryStore $library;
    public readonly AgentStore $agent;
    public readonly OwnStore $own;

    /**
     * @param string $images folder of the images
     * @param string $analytics file of the database of visits
     * @param string $accessLog file of the log of the web server
     * @param string $language the default one of the website
     */
    public function __construct(
        public readonly Db $db,
        public readonly View $view,
        public readonly PageCache $cache,
        public readonly Picture $pictures,
        private readonly string $images,
        public readonly Access $access,
        public readonly string $analytics,
        public readonly string $accessLog,
        public readonly string $language,
        public readonly int $now,
        public readonly string $origin,
    ) {
        $this->settings = new SettingsStore($db);
        $this->library = new LibraryStore($db);
        $this->agent = new AgentStore($db);
        $this->own = new OwnStore($db);
    }

    /** @param array<string, string|int|float> $values */
    public function t(string $key, array $values = []): string
    {
        return $this->view->text->t("panel.$key", $values);
    }

    /** Whether config.ini has the folders where what the agent sends is kept. */
    public function hasFolders(): bool
    {
        return $this->images !== '' && $this->cache->isOn();
    }

    /** Covers and photos that the agent sends. */
    public function files(): ImageFiles
    {
        return new ImageFiles($this->images, $this->agent, $this->own);
    }

    /** Fonts installed for the website. */
    public function fonts(): GoogleFonts
    {
        return new GoogleFonts($this->images);
    }

    /** An address that can be linked. The ones of this website are kept without its domain. */
    public function address(string $text): ?string
    {
        if (filter_var($text, FILTER_VALIDATE_EMAIL)) {
            return "mailto:$text";
        }
        $text = preg_match('~^[\w-]+(\.[\w-]+)+(/|$)~u', $text) ? "https://$text" : $text;
        if (preg_match('~^https?://[^\s/?#"<>]+[^\s"<>]*$~i', $text) || preg_match('~^mailto:[^\s"<>]+@[^\s"<>]+$~i', $text)) {
            return $text;
        }
        $base = $this->view->base;
        $path = str_starts_with($text, $base) ? substr($text, strlen($base)) : null;
        return $path !== null && (new Pages($this->view))->find($path) !== null ? $path : null;
    }

    /** @return list<string> names of all the countries in the language of the panel, from A to Z */
    public function countries(): array
    {
        $names = [];
        foreach (array_unique(Names::codes('country')) as $code) {
            if ($name = Names::country($code)) {
                $names[] = $this->view->text->term('country', $name);
            }
        }
        (new Collator(Languages::locale($this->view->text->language)))->sort($names);
        return $names;
    }

    /** Works out the library again after a change of names, countries, songs or playlists. */
    public function rebuild(): void
    {
        Api::allowLongWork();
        $images = $this->files();
        $places = $images->places();
        (new Importer($this->db))->rebuild();
        $images->follow($places);
        $images->makeMosaics();
    }

    /** The same after a change of stations, which nothing else of the library depends on. */
    public function rebuildStations(): void
    {
        (new Importer($this->db))->rebuildStations();
    }

    /**
     * Saves the fields of a form that are settings: the ones named s[<setting>].
     *
     * The texts of the default language are also the general ones, which every language without its own shows.
     *
     * @param array<string, mixed> $form
     */
    public function saveSettings(array $form): Outcome
    {
        $values = [];
        foreach (is_array($form['s'] ?? null) ? $form['s'] : [] as $name => $input) {
            $field = Fields::find((string) $name);
            if ($field === null) {
                return Outcome::error('form');
            }
            try {
                $value = $field->read($input);
            } catch (InvalidValue $error) {
                return Outcome::invalid($error, "s[$name]");
            }
            $isDefault = $value === '' || $value === $field->default;
            $values[$name] = $isDefault ? null : $value;
            $general = str_replace("site.translations.$this->language.", 'site.', $name);
            if ($general !== $name) {
                if ($isDefault && Fields::find($general)->isRequired) {
                    return Outcome::invalid(new InvalidValue('required'), "s[$name]");
                }
                $values[$general] = $values[$name];
            }
        }
        $this->db->transaction(function () use ($values): void {
            foreach ($values as $name => $value) {
                $this->settings->edit($name, $value);
            }
        });
        return Outcome::done();
    }
}
