# php-web-course

Репозиторий лабораторных работ по курсу PHP.

| Каталог | Содержимое |
|---|---|
| `plain-php/` | ЛР 1 — приложение без фреймворка |
| `docs/ai/` | AI-логи по каждой лабораторной |

## ЛР 1: запуск

```bash
cd plain-php
composer install
composer validate
php -S localhost:8000 -t public
vendor/bin/phpunit
```
