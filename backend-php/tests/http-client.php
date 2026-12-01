<?php

declare(strict_types=1);

function ensure(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        throw new RuntimeException($message);
    }
    $checks++;
}

/** Each browser has an independent cookie jar and an in-memory CSRF header. */
function request(array &$browser, string $method, string $path, mixed $body = null, array $extra = []): array
{
    global $base;
    $headers = ['Content-Type: application/json'];
    if (($browser['cookies'] ?? []) !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(
            static fn ($key, $value) => $key . '=' . rawurlencode($value),
            array_keys($browser['cookies']), array_values($browser['cookies']),
        ));
    }
    if (isset($browser['csrf'])) {
        $headers[] = 'X-CSRF-Token: ' . $browser['csrf'];
    }
    foreach ($extra as $key => $value) {
        $headers[] = $key . ': ' . $value;
    }
    $options = ['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers),
        'ignore_errors' => true, 'timeout' => 10,
    ]];
    if ($body !== null) {
        $options['http']['content'] = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR);
    }
    $stream = fopen($base . $path, 'rb', false, stream_context_create($options));
    if ($stream === false) {
        throw new RuntimeException('Test server did not respond.');
    }
    $metadata = stream_get_meta_data($stream);
    $content = stream_get_contents($stream);
    fclose($stream);
    $responseHeaders = $metadata['wrapper_data'];
    preg_match('/\s(\d{3})\s/', $responseHeaders[0], $match);
    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*);/i', $header, $cookie)) {
            if ($cookie[2] === '') {
                unset($browser['cookies'][$cookie[1]]);
            } else {
                $browser['cookies'][$cookie[1]] = rawurldecode($cookie[2]);
            }
        }
    }
    $decoded = $content === '' ? null : json_decode($content, true, 64, JSON_THROW_ON_ERROR);
    if (isset($decoded['data']['csrf_token'])) {
        $browser['csrf'] = $decoded['data']['csrf_token'];
    }
    return ['status' => (int) $match[1], 'body' => $decoded, 'headers' => $responseHeaders, 'raw' => $content];
}

