<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use InvalidArgumentException;

/** What is wrong with a field, as the last part of a key of panel.errors. */
final class InvalidValue extends InvalidArgumentException
{
    /** @param array<string, string|int|float> $values of the text */
    public function __construct(public readonly string $key, public readonly array $values = [])
    {
        parent::__construct($key);
    }
}
