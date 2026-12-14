<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    private int $status;
    private array $headers;
    private array $cookies = [];
    private mixed $body;
    private bool $isRaw = false;

    public function __construct(mixed $body = null, int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = $headers;
    }

    public static function ok(mixed $data = null, array $meta = [], int $status = 200): self
    {
        $payload = ['success' => true, 'data' => $data];
        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }
        return new self($payload, $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function created(mixed $data = null, array $meta = []): self
    {
        return self::ok($data, $meta, 201);
    }

    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $details = []
    ): self {
        $error = ['code' => $code, 'message' => $message];
        if (!empty($details)) {
            $error['details'] = $details;
        }
        return new self(
            ['success' => false, 'error' => $error],
            $status,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }

    public static function raw(string $content, string $contentType, int $status = 200, array $headers = []): self
    {
        $res = new self($content, $status, array_merge(['Content-Type' => $contentType], $headers));
        $res->isRaw = true;
        return $res;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function withCookie(
        string $name,
        string $value,
        int $expires,
        string $path = '/',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        $clone = clone $this;
        $clone->cookies[] = [
            'name' => $name,
            'value' => $value,
            'options' => [
                'expires' => $expires,
                'path' => $path,
                'secure' => $secure,
                'httponly' => $httpOnly,
                'samesite' => $sameSite,
            ],
        ];
        return $clone;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getBody(): mixed
    {
        return $this->body;
    }

    public function getCookies(): array
    {
        return $this->cookies;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
            foreach ($this->cookies as $cookie) {
                setcookie($cookie['name'], $cookie['value'], $cookie['options']);
            }
        }

        if ($this->status === 204) {
            return;
        }

        if ($this->isRaw) {
            echo (string) $this->body;
            return;
        }

        echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
