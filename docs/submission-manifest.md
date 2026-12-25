# Опись электронного приложения

| Поле | Значение |
|---|---|
| Работа | Курсовая работа «Проектирование и разработка корпоративной информационной системы управления продажами подписок многофункционального задачника „Parsimony“ с панелью аналитики для руководителя» |
| Автор | Ярош Глеб Валерьевич, ХБИбд-01-25 |
| Репозиторий | https://github.com/greed1-alt/php-web-course |
| Защищаемая версия | тег `coursework-v1.0`, commit `__________` |
| Доступ | публичный репозиторий / приглашение руководителю (указать) |
| Архив (резерв) | `php-web-course-coursework.zip`, SHA-256 `__________` (`Get-FileHash … -Algorithm SHA256`) |

| Путь | Содержание |
|---|---|
| `bizflow/` | приложение Symfony: `src/`, `templates/`, `config/`, `public/`, `migrations/`, `tests/`, `composer.json`, `composer.lock`, `symfony.lock` |
| `plain-php/` | прототип без фреймворка (ЛР I–II): PDO и MySQLi, SQL-схема |
| `sandbox/` | учебные песочницы PHP, HTML/CSS, JavaScript |
| `deploy/` | конфигурация Nginx, PHP-FPM, скрипты развертывания и проверки |
| `docs/project-passport.md` | паспорт проекта |
| `docs/requirements.md` | FR, NFR, BR, сценарии, матрица прав |
| `docs/traceability.md` | матрица трассируемости |
| `docs/architecture/` | диаграммы: исходники `.mmd`, `.drawio` и изображения `.svg`, `.png` |
| `docs/api/` | каталог операций; `openapi.yaml` – выгрузка спецификации |
| `docs/testing/test-report.md` | протокол тестирования (+ `phpunit-testdox.txt`, `phpunit-junit.xml`) |
| `docs/deployment/` | протокол чистой установки, откат, чек-лист |
| `docs/user-guide.md` | руководство пользователя |
| `docs/ai-usage.md`, `docs/ai/` | использование ИИ |
| `docs/report/` | пояснительная записка (`coursework.docx`, `coursework.pdf`) |
| `docs/reports/` | доклады к лабораторным I–XII |

Секреты (`.env.local`, `.env.test.local`, пароли БД) в репозиторий не входят.
