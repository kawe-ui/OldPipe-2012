<?php
declare(strict_types=1);

namespace OldPipe\Network;

final class Response
{
    private int $statusCode;
    private string $body;
    private array $headers;
    private ?string $error;

    public function __construct(
        int $statusCode,
        string $body,
        array $headers = [],
        ?string $error = null
    ) {
        $this->statusCode = $statusCode;
        $this->body = $body;
        $this->headers = $headers;
        $this->error = $error;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function isSuccess(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300 && $this->error === null;
    }

    public function isClientError(): bool
    {
        return $this->statusCode >= 400 && $this->statusCode < 500;
    }

    public function isServerError(): bool
    {
        return $this->statusCode >= 500;
    }

    public function json(): ?array
    {
        if ($this->body === '') {
            return null;
        }

        $decoded = json_decode($this->body, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function jsonWithXssiStrip(): ?array
    {
        $raw = $this->body;
        if (str_starts_with($raw, ")]}'")) {
            $raw = substr($raw, 4);
        }
        $decoded = json_decode(ltrim($raw), true);
        return is_array($decoded) ? $decoded : null;
    }
}