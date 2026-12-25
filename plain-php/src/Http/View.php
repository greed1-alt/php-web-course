<?php

/*
 * Что это: Простые HTML-шаблоны.
 * Что делает: Строит HTML-страницу с меню и логотипом, форму расчёта и экранирует пользовательские данные
 *   (защита от XSS).
 */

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
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$t}</title>
            <link rel="stylesheet" href="/css/style.css">
            <link rel="icon" href="/img/parsimony-mark.svg" type="image/svg+xml">
        </head>
        <body>
          <header class="site-header">
            <div class="container">
              <a class="brand" href="/"><img src="/img/parsimony-mark.svg" alt="" width="32" height="32"><span>Parsimony</span></a>
              <nav aria-label="Главное меню">
                <ul class="menu">
                  <li><a href="/">Главная</a></li>
                  <li><a href="/about">О проекте</a></li>
                  <li><a href="/health">Health</a></li>
                  <li><a href="/quote?qty=10&amp;price=1250&amp;discount=7">Расчёт подписки</a></li>
                </ul>
              </nav>
            </div>
          </header>
          <main class="container">
            <section class="card">
              <h1>{$t}</h1>
              {$content}
            </section>
          </main>
        </body>
        </html>
        HTML;
    }

    /**
     * Форма расчёта (ЛР 4, п. 1.7). Отправляется на /quote методом GET.
     * Цена в рублях: так её понимает Money::fromString (допускаются копейки после точки).
     */
    public static function quoteForm(string $qty = '10', string $price = '1250', string $discount = '7'): string
    {
        [$q, $p, $d] = [self::e($qty), self::e($price), self::e($discount)];

        return <<<HTML
        <form class="form-grid" action="/quote" method="get">
          <div class="field">
            <label for="qty">Количество мест (лицензий)</label>
            <input id="qty" name="qty" type="number" min="1" step="1" value="{$q}" required>
          </div>
          <div class="field">
            <label for="price">Цена за место, руб.</label>
            <input id="price" name="price" type="number" min="0.01" step="0.01" value="{$p}" required>
          </div>
          <div class="field">
            <label for="discount">Скидка, %</label>
            <input id="discount" name="discount" type="number" min="0" max="50" step="1" value="{$d}" required>
          </div>
          <div class="actions">
            <button type="submit">Рассчитать</button>
          </div>
        </form>
        HTML;
    }
}
