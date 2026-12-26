<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use InvalidArgumentException;

/** What is wrong with a field, as the last part of a key of panel.errors. */
final class InvalidValue extends InvalidArgumentException
{
    /**
     * @param array<string, string|int|float> $values of the text
     * @param string $field name in the form, when it is known
     */
    public function __construct(
        public readonly string $key,
        public readonly array $values = [],
        public readonly string $field = '',
    ) {
        parent::__construct($key);
    }
}
