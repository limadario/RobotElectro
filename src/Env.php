<?php

final class Env
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        if ($value !== false && trim($value) !== '') {
            return trim($value);
        }

        $envPath = dirname(__DIR__) . '/.env';
        if (is_file($envPath)) {
            $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#')) {
                        continue;
                    }

                    $parts = explode('=', $line, 2);
                    if (count($parts) !== 2) {
                        continue;
                    }

                    $name = trim($parts[0]);
                    if ($name !== $key) {
                        continue;
                    }

                    $value = trim($parts[1]);
                    $value = trim($value, "\"'");
                    if ($value !== '') {
                        return $value;
                    }
                }
            }
        }

        return $default;
    }
}
