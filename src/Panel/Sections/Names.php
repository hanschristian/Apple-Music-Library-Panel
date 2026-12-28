<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\I18n\Names as TermNames;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Sync\Genres;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\Text;

/** Spellings that are unified, credits with several artists, and countries of the artists. */
final class Names extends Section
{
    public const TABS = ['aliases', 'credits', 'countries'];

    public const KINDS = ['artist', 'album', 'genre', 'grouping', 'language'];

    public function show(Request $request): array
    {
        $store = new PanelStore($this->desk->db);
        $tab = $this->tab($request);
        return ['template' => 'names', 'title' => $this->t('nav.names'), 'tab' => $tab] + match ($tab) {
            'aliases' => [
                'aliases' => $store->aliases(), 'genres' => (new Genres($this->desk->db))->found(),
                'isAutomatic' => (bool) $this->desk->settings->get(Genres::AUTOMATIC),
            ],
            'credits' => ['credits' => $store->credits()],
            'countries' => [
                'countries' => $store->ownCountries(), 'artists' => $store->albumArtists(),
                'known' => $this->desk->countries(), 'missing' => $store->countAttention('artists_country'),
            ],
        };
    }

    public function act(string $action, Request $request): Outcome
    {
        return match ($action) {
            'alias', 'alias-delete' => $this->alias($request, $action === 'alias-delete'),
            'credit', 'credit-delete' => $this->credit($request, $action === 'credit-delete'),
            'country', 'country-delete' => $this->country($request, $action === 'country-delete'),
            'genres' => $this->genres($request->field('automatic') === '1'),
            default => Outcome::error('form'),
        };
    }

    private function tab(Request $request): string
    {
        $tab = $request->text('tab');
        return in_array($tab, self::TABS, true) ? $tab : self::TABS[0];
    }

    private function alias(Request $request, bool $isDeleted): Outcome
    {
        $aliases = (new PanelStore($this->desk->db))->aliases();
        $kind = $request->field('kind');
        $old = $request->field('old');
        if (!in_array($kind, self::KINDS, true)) {
            return Outcome::error('form');
        }
        unset($aliases[$kind][$old]);
        $name = $request->field('name', 300);
        if (!$isDeleted) {
            $variants = self::lines($request->form['variants'] ?? '');
            if ($name === '' || !$variants) {
                return Outcome::error('required', field: $name === '' ? 'name' : 'variants');
            }
            $aliases[$kind][$name] = array_unique([...$aliases[$kind][$name] ?? [], ...$variants]);
        }
        $rows = [];
        foreach ($aliases as $itsKind => $names) {
            foreach ($names as $canonical => $variants) {
                foreach ([(string) $canonical, ...$variants] as $variant) {
                    $rows[] = [
                        'kind' => $itsKind, 'key' => Text::fold($variant), 'variant' => $variant,
                        'canonical' => (string) $canonical,
                    ];
                }
            }
        }
        $this->desk->db->transaction(function () use ($rows): void {
            $this->desk->library->replaceAliases($rows);
            $this->desk->settings->edit(Importer::OWN_ALIASES, true);
            $this->desk->rebuild();
        });
        return $isDeleted ? Outcome::done('deleted', ['name' => $old]) : Outcome::done();
    }

    private function credit(Request $request, bool $isDeleted): Outcome
    {
        $credits = (new PanelStore($this->desk->db))->credits();
        $old = $request->field('old');
        unset($credits[$old]);
        if (!$isDeleted) {
            $name = $request->field('name', 300);
            $members = self::lines($request->form['members'] ?? '');
            if ($name === '' || !$members) {
                return Outcome::error('required', field: $name === '' ? 'name' : 'members');
            }
            $credits[$name] = $members;
        }
        $this->desk->db->transaction(function () use ($credits): void {
            $keys = [];
            foreach ($credits as $joint => $members) {
                foreach ([(string) $joint, ...$members] as $name) {
                    // A new artist: the ones that exist keep their name.
                    if (!(new PanelStore($this->desk->db))->artist(Text::artistKey($name))) {
                        $this->desk->library->saveArtist([
                            'key' => Text::artistKey($name), 'name' => $name, 'sort' => Text::sortKey($name),
                        ]);
                    }
                }
                $keys[Text::artistKey((string) $joint)] = array_map(Text::artistKey(...), $members);
            }
            $this->desk->library->replaceCredits($keys);
            $this->desk->settings->edit(Importer::OWN_CREDITS, true);
            $this->desk->rebuild();
        });
        return $isDeleted ? Outcome::done('deleted', ['name' => $old]) : Outcome::done();
    }

    private function country(Request $request, bool $isDeleted): Outcome
    {
        $store = new PanelStore($this->desk->db);
        $name = $request->field('artist', 300);
        $artist = $store->artist(Text::artistKey($name));
        if ($name === '' || $artist === null) {
            return Outcome::error('artist', field: 'artist');
        }
        $country = TermNames::countryCalled($request->field('country', 100));
        if (!$isDeleted && $country === null) {
            return Outcome::error('country_unknown', field: 'country');
        }
        $this->desk->db->transaction(function () use ($store, $artist, $country, $isDeleted): void {
            $store->setCountry($artist['id'], $isDeleted ? null : $country);
            $this->desk->rebuild();
        });
        return $isDeleted ? Outcome::done('deleted', ['name' => $artist['name']])
            : Outcome::done('country_saved', ['name' => $artist['name'], 'country' => $this->desk->view->text->term('country', $country)]);
    }

    /** Corrects the genres that are written in several ways, now and each time that the Mac sends songs, or stops doing it. */
    private function genres(bool $isAutomatic): Outcome
    {
        $count = $this->desk->db->transaction(function () use ($isAutomatic): int {
            $this->desk->settings->edit(Genres::AUTOMATIC, $isAutomatic ?: null);
            $count = $isAutomatic ? (new Genres($this->desk->db))->correct($this->desk->now) : 0;
            if ($count) {
                $this->desk->rebuild();
            }
            return $count;
        });
        return $isAutomatic
            ? Outcome::done('genres_on', ['songs' => $this->desk->view->text->n('units.song', $count)])
            : Outcome::done('genres_off');
    }

    /** @return list<string> */
    private static function lines(mixed $text): array
    {
        $lines = array_map(Text::squeeze(...), preg_split('/\R/u', is_string($text) ? $text : '') ?: []);
        return array_values(array_unique(array_filter($lines, static fn (string $line): bool => $line !== '')));
    }
}
