<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class Console
{
    public static function prompt(string $label): string
    {
        fwrite(STDERR, $label . ': ');
        $line = fgets(STDIN);
        if ($line === false) {
            throw new RuntimeException('Input cancelled.');
        }
        return rtrim($line, "\r\n");
    }

    public static function password(string $label = 'Password (at least 12 characters, hidden)'): string
    {
        if (!stream_isatty(STDIN)) {
            throw new RuntimeException('Use an interactive terminal or provide ADMIN_PASSWORD.');
        }
        fwrite(STDERR, $label . ': ');
        if (PHP_OS_FAMILY === 'Windows') {
            // PHP has no native Windows console echo control. Read keys through
            // the OS console without a separate script or password arguments.
            $script = <<<'POWERSHELL'
            $ErrorActionPreference = 'Stop'
            [Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
            $password = [Text.StringBuilder]::new()
            while ($true) {
                $key = [Console]::ReadKey($true)
                if ($key.Key -eq [ConsoleKey]::Enter) { break }
                if ($key.Key -eq [ConsoleKey]::Backspace) {
                    if ($password.Length -gt 0) { $password.Length-- }
                } elseif ($key.KeyChar -ne [char]0) {
                    [void]$password.Append($key.KeyChar)
                }
            }
            [Console]::Out.Write($password.ToString())
            POWERSHELL;
            $encoded = base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'));
            try {
                return self::command(['powershell.exe', '-NoProfile', '-EncodedCommand', $encoded]);
            } finally {
                fwrite(STDERR, PHP_EOL);
            }
        }

        $mode = trim(self::command(['stty', '-g']));
        self::command(['stty', '-echo']);
        try {
            $line = fgets(STDIN);
            if ($line === false) {
                throw new RuntimeException('Input cancelled.');
            }
            return rtrim($line, "\r\n");
        } finally {
            self::command(['stty', $mode]);
            fwrite(STDERR, PHP_EOL);
        }
    }

    private static function command(array $command): string
    {
        $process = proc_open($command, [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start secure terminal input.');
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || $output === false) {
            throw new RuntimeException('Secure terminal input failed.');
        }
        return $output;
    }
}
