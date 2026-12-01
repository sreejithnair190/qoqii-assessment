<?php

declare(strict_types=1);

namespace App\Http;

use Throwable;

final class ErrorHandler
{
    public static function register(): void
    {
        set_exception_handler(static function (Throwable $error): void {
            $expected = $error instanceof HttpException;
            if (!$expected) {
                // Avoid logging exception messages that may include SQL or credentials.
                error_log(sprintf('%s in %s:%d', $error::class, $error->getFile(), $error->getLine()));
            }
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, "Command failed. Check configuration and storage/logs/app.log.\n");
                exit(1);
            }
            (new JsonResponse(['error' => [
                'code' => $expected ? $error->errorCode : 'INTERNAL_ERROR',
                'message' => $expected ? $error->getMessage() : 'An unexpected error occurred.',
            ]], $expected ? $error->status : 500, $expected ? $error->headers : []))->send();
        });
    }
}
