<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\Render\PageCache;
use MusicLibrary\Render\View;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Sync\Importer;

/** What the sections of the panel work with. */
final class Desk
{
    public readonly SettingsStore $settings;
    public readonly LibraryStore $library;

    /** @param string $analytics file of the database of visits */
    public function __construct(
        public readonly Db $db,
        public readonly View $view,
        public readonly PageCache $cache,
        public readonly Picture $pictures,
        public readonly Access $access,
        public readonly string $analytics,
        public readonly int $now,
    ) {
        $this->settings = new SettingsStore($db);
        $this->library = new LibraryStore($db);
    }

    /** @param array<string, string|int|float> $values */
    public function t(string $key, array $values = []): string
    {
        return $this->view->text->t("panel.$key", $values);
    }

    /** Works out the library again after a change of names, countries, stations or playlists. */
    public function rebuild(): void
    {
        // About 80 MB and two seconds for 9,000 songs.
        if (function_exists('ini_set')) {
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '120');
        }
        (new Importer($this->db))->rebuild();
    }

    /**
     * Saves the fields of a form that are settings: the ones named s[<setting>].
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
        }
        $this->db->transaction(function () use ($values): void {
            foreach ($values as $name => $value) {
                $this->settings->edit($name, $value);
            }
        });
        return Outcome::done();
    }
}
