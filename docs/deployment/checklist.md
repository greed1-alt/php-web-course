# Production checklist — Parsimony

Отмечать перед каждым развёртыванием. **Блокирующие** пункты (Б): если не выполнен хотя бы один — не развёртывать.

## Код и зависимости

1. [ ] (Б) `deploy/pre-deploy-check.sh` завершился с кодом 0: все тесты PHPUnit прошли.
2. [ ] (Б) `composer validate` — без ошибок, `composer.lock` закоммичен и соответствует `composer.json`.
3. [ ] (Б) `composer audit` — нет известных уязвимостей в пакетах.
4. [ ] Установка: `composer install --no-dev --optimize-autoloader` — dev-пакетов (PHPUnit, maker, profiler) на сервере нет.
5. [ ] Развёртывается тег или ветка из Git, а не файлы с ноутбука; в релизе нет незакоммиченных изменений.

## Окружение и секреты

6. [ ] (Б) В `shared/.env.local` стоит `APP_ENV=prod`.
7. [ ] (Б) `APP_DEBUG=0` (нет `APP_DEBUG=1`): иначе пользователи увидят stack trace и Profiler.
8. [ ] (Б) `APP_SECRET` — своё случайное значение (64 hex-символа), не из примера и не из `.env`.
9. [ ] (Б) Пароли БД и `APP_SECRET` не лежат в Git: `git grep -nE "DATABASE_URL=.*:[^@]+@" -- ':!*.example'` ничего не находит.
10. [ ] `shared/.env.local`, `mysql-backup.cnf` — права `600`, владелец — пользователь развёртывания.
11. [ ] У приложения свой пользователь MySQL с правами только на `parsimony_prod` (не `root`).

## Веб-сервер

12. [ ] (Б) Корень сайта — только `bizflow/public` (`root …/current/bizflow/public` в `deploy/nginx/parsimony.conf`).
13. [ ] (Б) `/.env`, `/.env.local`, `/composer.json`, `/composer.lock`, `/src/Kernel.php`, `/config/services.yaml`,
    `/var/log/prod.log`, `/vendor/autoload.php` отвечают 404 (проверка `curl -I`).
14. [ ] Выполняется только `public/index.php`; любой другой `*.php` — 404; листинг каталогов выключен (`autoindex off`).
15. [ ] HTTPS с действующим сертификатом, HTTP перенаправляет на HTTPS; cookie сессии с флагом `Secure`.
16. [ ] `server_tokens off`, `expose_php = Off` — версии Nginx и PHP не видны в заголовках.
17. [ ] `client_max_body_size 10m`, `upload_max_filesize = 8M`, `post_max_size = 10M` — загрузка изображений до 5 MB работает.

## Права на файлы

18. [ ] Код релиза принадлежит пользователю развёртывания и **недоступен для записи** PHP-FPM (`www-data`).
19. [ ] Писать PHP-FPM может только в `var/cache`, `var/log` и `var/storage/media` (группа `www-data`, права `775`/`664`).
20. [ ] Загруженные файлы — в `shared/var/storage/media`, вне `public/`; отдаются только через `/media/{id}` с проверкой прав.

## База данных

21. [ ] (Б) Перед миграциями сделана резервная копия (`backups/…sql.gz`), её размер не нулевой.
22. [ ] Миграции просмотрены: нет удаления колонок, которые использует текущая версия (стратегия expand → contract).
23. [ ] `doctrine:migrations:migrate` выполнился без ошибок; `doctrine:migrations:status` — «Already at latest version».

## Кэш, логи, мониторинг

24. [ ] `cache:clear` и `cache:warmup` в `APP_ENV=prod` выполнены, после переключения PHP-FPM перезагружен (сброс OPcache).
25. [ ] Логи пишутся в `var/log/prod-ГГГГ-ММ-ДД.log` (JSON, 14 дней) и `security-*.log`; место на диске контролируется.
26. [ ] (Б) `GET /health` → `200 {"status":"ok"}`; при недоступной БД → `503`, без DSN, паролей, путей и trace.
27. [ ] Страница ошибки 404/500 — своя, без stack trace (`templates/bundles/TwigBundle/Exception/error.html.twig`).

## После развёртывания

28. [ ] Ручная проверка: вход `sales@`, список заказов, создание заказа, `/api/doc`, загрузка изображения менеджером.
29. [ ] План отката (`docs/deployment/rollback.md`) актуален, предыдущий релиз есть в `releases/`.
30. [ ] В журнал развёртываний записаны: время, тег, коммит, кто развёртывал, результат `/health`.
