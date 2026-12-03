<?php
declare(strict_types=1);

namespace GF\Core;

final class Response
{
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = ['Content-Type' => 'text/html; charset=utf-8'],
        public bool $cacheable = false,
    ) {
    }

    public static function html(string $body, int $status = 200, bool $cacheable = false): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8'], $cacheable);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    public static function text(string $body, string $type = 'text/plain', bool $cacheable = true): self
    {
        return new self($body, 200, ['Content-Type' => $type . '; charset=utf-8'], $cacheable);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header($k . ': ' . $v);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            echo $this->body;
        }
    }
}
