<?php

declare(strict_types=1);

namespace App\Http;

final class JsonResponse
{
    public function __construct(
        public readonly array $body = [],
        public readonly int $status = 200,
        public readonly array $headers = [],
    ) {
    }

    public function send(): void
    {
        $json = $this->status === 204 ? '' : json_encode($this->body, JSON_THROW_ON_ERROR);
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        foreach ($this->headers as $name => $value) {
            foreach ((array) $value as $item) {
                header($name . ': ' . $item, strtolower($name) !== 'set-cookie');
            }
        }
        echo $json;
    }
}
