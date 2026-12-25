<?php

/*
 * Что это: Загрузчик файла .env.
 * Что делает: Читает строки KEY=VALUE и возвращает их массивом, чтобы пароль не хранился в коде.
 */

declare(strict_types=1);

namespace App\Config;

/** Простой загрузчик файла .env (KEY=VALUE). */
final class Env
{
    /** @return array<string, string> */
    public static function load(string $file): array
    {
        if (!is_file($file)) {
            throw new \RuntimeException('Файл .env не найден. Скопируйте .env.example в .env.');
        }

        $vars = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $vars[trim($key)] = trim(trim($value), "\"'");
        }

        return $vars;
    }
}
