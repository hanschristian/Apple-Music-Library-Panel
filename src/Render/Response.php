<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

final class Response
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $cookies to keep for a year. An empty value deletes the cookie
     * @param string|null $file sent instead of the body
     */
    public function __construct(
        public readonly string $body,
        public readonly int $status = 200,
        public readonly array $headers = ['Content-Type' => 'text/html; charset=utf-8'],
        public readonly array $cookies = [],
        public readonly ?string $file = null,
    ) {
    }

    public static function redirect(string $address, int $status = 301): self
    {
        // Letters of other scripts and spaces are encoded. What is already an address stays as it is.
        $encoded = preg_replace_callback(
            '~[^\x21\x23-\x3B\x3D\x3F-\x5B\x5D\x5F\x61-\x7A\x7E]~',
            static fn (array $m): string => rawurlencode($m[0]),
            $address
        );
        return new self('', $status, ['Location' => (string) $encoded]);
    }

    public function send(string $cookiePath): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        foreach ($this->headers + ['X-Content-Type-Options' => 'nosniff'] as $name => $value) {
            header("$name: $value");
        }
        foreach ($this->cookies as $name => $value) {
            setcookie($name, $value, [
                'expires' => $value === '' ? 1 : time() + 31536000,
                'path' => $cookiePath,
                'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        if ($this->file !== null) {
            header('Content-Length: ' . filesize($this->file));
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
            return;
        }
        if ($this->file !== null) {
            readfile($this->file);
        } else {
            echo $this->body;
        }
    }
}
