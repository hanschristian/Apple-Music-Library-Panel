<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use PDO;
use PDOStatement;
use RuntimeException;

/** The only class that knows the database engine. */
final class Db
{
    private PDO $pdo;

    /** @var array<string, PDOStatement> */
    private array $statements = [];

    private bool $isInTransaction = false;

    public function __construct(string $file)
    {
        if ($file === '') {
            throw new RuntimeException('No database file is set.');
        }
        $isNew = $file !== ':memory:' && !file_exists($file);
        $this->pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($isNew) {
            chmod($file, 0600);
        }
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec('PRAGMA busy_timeout = 15000');
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec('PRAGMA synchronous = NORMAL');
    }

    /**
     * Applies, in order, the schema files that the database does not have yet.
     *
     * @return list<string> Names of the files applied
     */
    public function migrate(string $folder): array
    {
        $applied = [];
        $version = (int) $this->value('PRAGMA user_version');
        $files = glob($folder . '/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $number = (int) basename($file);
            if ($number <= $version) {
                continue;
            }
            // Two visits can arrive at the same time: the second one waits here, and finds it done.
            $this->pdo->exec('BEGIN IMMEDIATE');
            try {
                $isDone = (int) $this->value('PRAGMA user_version') >= $number;
                if (!$isDone) {
                    $this->pdo->exec((string) file_get_contents($file));
                    $this->pdo->exec('PRAGMA user_version = ' . $number);
                    $applied[] = basename($file);
                }
                $this->pdo->exec('COMMIT');
            } catch (\Throwable $error) {
                $this->pdo->exec('ROLLBACK');
                throw $error;
            }
        }
        return $applied;
    }

    /** Writes a whole copy in a new file, also while the database is in use. */
    public function copyTo(string $file): void
    {
        $this->run('VACUUM INTO ?', [$file]);
        chmod($file, 0600);
    }

    /** Whether the file has no damage. */
    public function isSound(): bool
    {
        return $this->value('PRAGMA integrity_check') === 'ok';
    }

    /** @param array<int|string, scalar|null> $values */
    public function run(string $sql, array $values = []): PDOStatement
    {
        $statement = $this->statements[$sql] ??= $this->pdo->prepare($sql);
        $statement->closeCursor();
        $statement->execute($values);
        return $statement;
    }

    /**
     * @param array<int|string, scalar|null> $values
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $values = []): array
    {
        return $this->run($sql, $values)->fetchAll();
    }

    /**
     * One row at a time, for tables that are too large to hold in memory.
     *
     * @return iterable<array<string, mixed>>
     */
    public function each(string $sql): iterable
    {
        $statement = $this->pdo->query($sql);
        while ($row = $statement->fetch()) {
            yield $row;
        }
    }

    /** A text inside an instruction, for each(). */
    public function quote(string $text): string
    {
        return $this->pdo->quote($text);
    }

    /** @param array<int|string, scalar|null> $values */
    public function value(string $sql, array $values = []): mixed
    {
        $statement = $this->run($sql, $values);
        $value = $statement->fetchColumn();
        $statement->closeCursor();
        return $value;
    }

    /**
     * First column as key and second column as value.
     *
     * @param array<int|string, scalar|null> $values
     * @return array<int|string, mixed>
     */
    public function pairs(string $sql, array $values = []): array
    {
        return $this->run($sql, $values)->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * Inserts a row, or updates the given columns when the key already exists. A row that has those values
     * already is not written.
     *
     * @param array<string, scalar|null> $row
     * @param list<string> $key
     */
    public function upsert(string $table, array $row, array $key): void
    {
        $columns = array_keys($row);
        $others = array_values(array_diff($columns, $key));
        $changes = array_map(static fn (string $c): string => "$c = excluded.$c", $others);
        $isOther = sprintf('(%s.%s) IS NOT (excluded.%s)', $table, implode(", $table.", $others), implode(', excluded.', $others));
        $this->run(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s) ON CONFLICT (%s) DO %s',
                $table,
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
                implode(', ', $key),
                $changes ? 'UPDATE SET ' . implode(', ', $changes) . " WHERE $isOther" : 'NOTHING'
            ),
            array_values($row)
        );
    }

    /**
     * It takes its turn to write from the start. One that reads first and writes later fails at once, without
     * waiting, when another visit has written in between.
     */
    public function transaction(callable $work): mixed
    {
        if ($this->isInTransaction) {
            return $work();
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->isInTransaction = true;
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $error) {
            $this->pdo->exec('ROLLBACK');
            throw $error;
        } finally {
            $this->isInTransaction = false;
        }
    }
}
