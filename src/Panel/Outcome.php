<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/** Result of an action of the panel. */
final class Outcome
{
    /**
     * @param string $key of the message, without "panel."
     * @param array<string, string|int|float> $values of the message
     * @param string|null $page to go to next, inside the panel. Null: the same one
     * @param string|null $field with the error, by the name it has in the form
     * @param array<string, mixed>|null $show page to answer with, instead of a redirect
     */
    private function __construct(
        public readonly bool $isError,
        public readonly string $key,
        public readonly array $values = [],
        public readonly ?string $page = null,
        public readonly ?string $field = null,
        public readonly ?array $show = null,
    ) {
    }

    /** @param array<string, string|int|float> $values */
    public static function done(string $key = 'saved', array $values = [], ?string $page = null): self
    {
        return new self(false, "done.$key", $values, $page);
    }

    /** @param array<string, string|int|float> $values */
    public static function error(string $key, array $values = [], ?string $field = null): self
    {
        return new self(true, "errors.$key", $values, field: $field);
    }

    public static function invalid(InvalidValue $error, string $field): self
    {
        return self::error($error->key, $error->values, $field);
    }

    /** @param array<string, mixed> $page as in Section::show() */
    public static function show(string $key, array $page): self
    {
        return new self(false, "done.$key", show: $page);
    }
}
