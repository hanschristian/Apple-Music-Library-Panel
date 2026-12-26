<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

final class Request
{
    /**
     * @param string $path decoded, without the query
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     * @param array<string, mixed> $cookies
     * @param array<string, string> $headers names in lower case
     * @param array<string, array<string, mixed>> $files uploaded, as in $_FILES
     * @param string $address of the visitor
     * @param string|null $body null: that of this request
     * @param bool $isPlain it came with HTTP, as far as the server knows
     */
    public function __construct(
        public readonly string $path,
        public readonly array $query = [],
        public readonly string $method = 'GET',
        public readonly array $form = [],
        public readonly array $cookies = [],
        public readonly array $headers = [],
        public readonly array $files = [],
        public readonly string $address = '',
        private readonly ?string $body = null,
        public readonly bool $isPlain = false,
    ) {
    }

    public static function current(): self
    {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (str_starts_with($name, 'HTTP_')) {
                $headers[strtolower(strtr(substr($name, 5), '_', '-'))] = (string) $value;
            } elseif ($name === 'CONTENT_LENGTH') {
                $headers['content-length'] = (string) $value;
            }
        }
        $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);
        return new self(
            mb_check_encoding($path, 'UTF-8') ? $path : '',
            $_GET,
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $_POST,
            $_COOKIE,
            $headers,
            $_FILES,
            $_SERVER['REMOTE_ADDR'] ?? '',
            // A proxy in front of the server says what the browser used.
            isPlain: in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true)
                && ($headers['x-forwarded-proto'] ?? '') !== 'https'
        );
    }

    /** Text of a parameter, without control characters. Empty when there is none. */
    public function text(string $name, int $most = 100): string
    {
        return self::clean($this->query[$name] ?? '', $most);
    }

    /** The same, for a field of a form. */
    public function field(string $name, int $most = 500): string
    {
        return self::clean($this->form[$name] ?? '', $most);
    }

    private static function clean(mixed $value, int $most): string
    {
        $value = is_string($value) ? (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value) : '';
        return trim(mb_substr($value, 0, $most));
    }

    /** What was sent, when it is not a form. */
    public function body(): string
    {
        return $this->body ?? (string) file_get_contents('php://input');
    }

    public function header(string $name): string
    {
        return $this->headers[$name] ?? '';
    }
}
