<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly string $body = '',
        private readonly string $contentType = '',
        public readonly array $query = [],
        private readonly array $headers = [],
        private readonly array $cookies = [],
    ) {
    }

    public static function capture(): self
    {
        $stream = fopen('php://input', 'rb');
        $body = $stream === false ? '' : stream_get_contents($stream, 1048577);
        if (strlen($body ?: '') > 1048576) {
            throw new HttpException(413, 'PAYLOAD_TOO_LARGE', 'There is too much text to save. Please shorten it and try again.');
        }
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/',
            $body ?: '',
            $_SERVER['CONTENT_TYPE'] ?? '',
            $_GET,
            array_change_key_case(getallheaders(), CASE_LOWER),
            $_COOKIE,
        );
    }

    public function header(string $name): string
    {
        return (string) ($this->headers[strtolower($name)] ?? '');
    }

    public function cookie(string $name): string
    {
        $value = $this->cookies[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    public function json(): array
    {
        if (strtolower(trim(explode(';', $this->contentType)[0])) !== 'application/json') {
            throw new HttpException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Your changes could not be sent. Please refresh the page and try again.');
        }
        try {
            $decoded = json_decode($this->body, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'INVALID_JSON', 'Your changes could not be read. Please refresh the page and try again.');
        }
        if (!$decoded instanceof \stdClass) {
            throw new HttpException(400, 'INVALID_JSON', 'Your changes could not be read. Please refresh the page and try again.');
        }
        return get_object_vars($decoded);
    }
}
