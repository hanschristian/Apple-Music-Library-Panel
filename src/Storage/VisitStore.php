<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Writes the visits. The database is described in sql/analytics/, and Analytics\Reports reads it. */
final class VisitStore
{
    // Kinds of the texts in the table dict.
    public const PATH = 1;
    public const REFERRER = 2;
    public const BROWSER = 3;
    public const SYSTEM = 4;
    public const BOT = 5;
    public const DEVICE = 6;

    // Kinds of known visitors.
    public const PERSON = 1;
    public const OWNER = 2;

    /** Name, among the bots, of the ones that say that they are the browser of a person. */
    public const DISGUISED = 'disguised';

    /** @var array<int, array<string, int>> */
    private array $texts = [];

    public function __construct(private readonly Db $db)
    {
        // What is deleted cannot be recovered from the file: the salts, above all.
        $this->db->value('PRAGMA secure_delete = ON');
    }

    public function transaction(callable $work): mixed
    {
        // After an error, the numbers of the new texts are not in the database.
        $this->texts = [];
        return $this->db->transaction($work);
    }

    /**
     * The pages of a visitor who is not known to be a person yet wait apart.
     *
     * @param array{path: string, referrer: ?string, country: ?string, device: string, browser: string, system: string} $page
     */
    public function addPage(int $time, int $day, int $visitor, int $session, array $page, bool $isPerson): void
    {
        $table = $isPerson ? 'pageview' : 'waiting';
        $this->db->run("INSERT INTO $table VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [
            $time, $day, $visitor, $session,
            $this->text(self::PATH, $page['path']),
            $page['referrer'] === null ? null : $this->text(self::REFERRER, $page['referrer']),
            $page['country'],
            $this->text(self::DEVICE, $page['device']),
            $this->text(self::BROWSER, $page['browser']),
            $this->text(self::SYSTEM, $page['system']),
        ]);
    }

    public function addSearch(int $time, int $day, string $query, int $results, ?string $language): void
    {
        $this->db->run('INSERT INTO search VALUES (?, ?, ?, ?, ?)', [$time, $day, $query, $results, $language]);
    }

    public function addBot(int $day, string $name): void
    {
        $this->db->run(
            'INSERT INTO bot VALUES (?, ?, 1) ON CONFLICT (day, name) DO UPDATE SET hits = hits + 1',
            [$day, $this->text(self::BOT, $name)]
        );
    }

    public function addNotFound(int $day, string $path): void
    {
        $this->db->run(
            'INSERT INTO notfound VALUES (?, ?, 1) ON CONFLICT (day, path) DO UPDATE SET hits = hits + 1',
            [$day, $this->text(self::PATH, $path)]
        );
    }

    /** The last language that a visitor uses in a day is the one that counts. */
    public function setLanguage(int $day, int $visitor, string $language): void
    {
        $this->db->upsert('visitor_lang', ['day' => $day, 'visitor' => $visitor, 'lang' => $language], ['day', 'visitor']);
    }

    /** @return array{int, int}|null time and session of the last page of a visitor */
    public function lastPage(int $visitor): ?array
    {
        $row = $this->db->rows('SELECT ts, session FROM pageview WHERE visitor = ? UNION ALL
            SELECT ts, session FROM waiting WHERE visitor = ? ORDER BY ts DESC LIMIT 1', [$visitor, $visitor]);
        return $row ? [$row[0]['ts'], $row[0]['session']] : null;
    }

    /** @return int|null PERSON, OWNER, or null when it is not known */
    public function kind(int $visitor): ?int
    {
        return ((int) $this->db->value('SELECT kind FROM known WHERE visitor = ?', [$visitor])) ?: null;
    }

    /** @return int how many pages that were waiting count now */
    public function setPerson(int $day, int $visitor): int
    {
        if ($this->kind($visitor) !== null) {
            return 0;
        }
        $this->db->run('INSERT INTO known VALUES (?, ?, ?)', [$visitor, $day, self::PERSON]);
        $moved = $this->db->run('INSERT INTO pageview SELECT * FROM waiting WHERE visitor = ?', [$visitor])->rowCount();
        $this->db->run('DELETE FROM waiting WHERE visitor = ?', [$visitor]);
        return $moved;
    }

    /** The owner of the website does not count. */
    public function setOwner(int $day, int $visitor): void
    {
        if ($this->kind($visitor) !== self::OWNER) {
            $this->db->upsert('known', ['visitor' => $visitor, 'day' => $day, 'kind' => self::OWNER], ['visitor']);
            $this->db->run('DELETE FROM waiting WHERE visitor = ?', [$visitor]);
            $this->db->run('DELETE FROM pageview WHERE visitor = ?', [$visitor]);
        }
    }

    /** Works out the totals of a day again, while it is not over. */
    public function addUp(int $day): void
    {
        $this->db->run(
            'DELETE FROM visitor_lang WHERE day = ? AND visitor NOT IN (SELECT visitor FROM known WHERE kind = ?)',
            [$day, self::PERSON]
        );
        $bot = $this->text(self::BOT, self::DISGUISED);
        $this->db->run('DELETE FROM bot WHERE day = ? AND name = ?', [$day, $bot]);
        $this->db->run('INSERT INTO bot SELECT day, ?, COUNT(*) FROM waiting WHERE day = ? GROUP BY day', [$bot, $day]);
        $this->db->run('INSERT OR REPLACE INTO daily
            SELECT ?, COUNT(*), COUNT(DISTINCT visitor), COUNT(DISTINCT session),
                (SELECT COALESCE(SUM(hits), 0) FROM bot WHERE day = ?),
                (SELECT COALESCE(SUM(hits), 0) FROM notfound WHERE day = ?)
            FROM pageview WHERE day = ?', [$day, $day, $day, $day]);
    }

    /** Deletes what is older than a day, and the texts that nothing uses any more. */
    public function forgetBefore(int $day): void
    {
        $deleted = 0;
        foreach (['pageview', 'search', 'visitor_lang', 'notfound', 'bot', 'daily'] as $table) {
            $deleted += $this->db->run("DELETE FROM $table WHERE day < ?", [$day])->rowCount();
        }
        if ($deleted > 0) {
            $this->forgetTexts();
        }
    }

    /** Deletes what is only needed until a day is over: who is who, and the pages of the bots. */
    public function closeBefore(int $day): void
    {
        $this->db->run("DELETE FROM state WHERE name LIKE 'salt.%' AND CAST(SUBSTR(name, 6) AS INTEGER) < ?", [$day]);
        $this->db->run('DELETE FROM known WHERE day < ?', [$day]);
        if ($this->db->run('DELETE FROM waiting WHERE day < ?', [$day])->rowCount() > 0) {
            $this->forgetTexts();
        }
    }

    private function forgetTexts(): void
    {
        $used = ['SELECT path FROM notfound', 'SELECT name FROM bot'];
        foreach (['pageview', 'waiting'] as $table) {
            foreach (['path', 'referrer', 'device', 'browser', 'os'] as $column) {
                $used[] = "SELECT $column FROM $table WHERE $column IS NOT NULL";
            }
        }
        $this->db->run('DELETE FROM dict WHERE id NOT IN (' . implode(' UNION ', $used) . ')');
        $this->texts = [];
    }

    // State

    public function get(string $name): ?string
    {
        $value = $this->db->value('SELECT value FROM state WHERE name = ?', [$name]);
        return $value === false ? null : (string) $value;
    }

    public function set(string $name, string|int $value): void
    {
        $this->db->upsert('state', ['name' => $name, 'value' => (string) $value], ['name']);
    }

    /** Random value of a day. Without it, nobody can tell which address and browser a visitor was. */
    public function salt(int $day): string
    {
        $salt = $this->get("salt.$day");
        if ($salt === null) {
            $salt = bin2hex(random_bytes(16));
            $this->set("salt.$day", $salt);
        }
        return $salt;
    }

    private function text(int $kind, string $value): int
    {
        if (!isset($this->texts[$kind][$value])) {
            $this->db->run('INSERT OR IGNORE INTO dict (kind, value) VALUES (?, ?)', [$kind, $value]);
            $this->texts[$kind][$value] = (int) $this->db->value(
                'SELECT id FROM dict WHERE kind = ? AND value = ?',
                [$kind, $value]
            );
        }
        return $this->texts[$kind][$value];
    }
}
