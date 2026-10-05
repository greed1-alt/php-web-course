<?php

declare(strict_types=1);

namespace App\Http;

/** Минимальный HTML-шаблон + экранирование (защита от XSS). */
final class View
{
    public static function e(string|int $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function page(string $title, string $content): string
    {
        $t = self::e($title);

        return <<<HTML
        <!doctype html>
        <html lang="ru">
        <head><meta charset="utf-8"><title>{$t}</title></head>
        <body>
          <nav><a href="/">Главная</a> | <a href="/about">О проекте</a> | <a href="/health">Health</a> |
               <a href="/quote?qty=10&amp;price=1250&amp;discount=7">Пример расчёта</a></nav>
          <h1>{$t}</h1>
          {$content}
        </body>
        </html>
        HTML;
    }
}
