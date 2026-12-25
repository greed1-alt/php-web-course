# План отката (rollback) — Parsimony

Сервер: Nginx + PHP-FPM, каталог `/var/www/parsimony`, развёртывание — `deploy/deploy.sh`
(релизы в `releases/`, активный — ссылка `current`). Ниже `$ROOT` = `/var/www/parsimony`.

## 1. Когда откатываться

- `deploy.sh` сам вернул предыдущий релиз, потому что `/health` не ответил `ok` — проверь, что сайт работает (п. 4), и разбери причину.
- После развёртывания: `/health` отвечает `fail` или 503, в `var/log/prod-*.log` поток ошибок уровня `error`/`critical`,
  ломается вход, оформление заказа или API.
- Решение об откате принимает дежурный разработчик; если ошибка не исправляется за 15 минут — откат.

## 2. Откат версии приложения

Предыдущие релизы (последние 5) лежат на сервере — откат занимает секунды и не требует сборки.

```bash
cd /var/www/parsimony
ls -1dt releases/*/                          # список релизов, первый — текущий
readlink -f current                          # какой релиз активен сейчас
PREV=releases/20261214093000                 # нужный предыдущий релиз
ln -sfn "$PREV" current.new && mv -Tf current.new current   # атомарное переключение
sudo systemctl reload php8.4-fpm             # сброс OPcache
```

Нужную версию из Git (если её уже нет в `releases/`) разворачивают обычным путём: `deploy/deploy.sh lab-11`.

## 3. Стратегия для базы данных

Правило: **миграции пишутся так, чтобы предыдущая версия кода работала с новой схемой** (expand → contract).
- Новые поля добавляются со значением по умолчанию или `NULL` (как `number` и `manual_discount_percent` в ЛР 7).
- Переименование и удаление колонок — только в **следующем** релизе, когда старый код уже не используется.
- Тогда при откате кода схему трогать не нужно — это основной и самый безопасный вариант.

Если миграция всё-таки несовместима:

| Ситуация | Действие |
|---|---|
| у миграции есть рабочий `down()` и данные не потеряются | `php bin/console doctrine:migrations:migrate prev -n` из каталога **нового** релиза, затем откат кода (п. 2) |
| `down()` удаляет данные или его нет | восстановление из резервной копии (п. 4) — только с остановкой записи |

Перед `migrate prev` посмотреть, что будет выполнено: `php bin/console doctrine:migrations:migrate prev --dry-run`.

## 4. Резервное копирование и восстановление

`deploy.sh` перед каждой миграцией делает дамп: `$ROOT/backups/parsimony_prod-<релиз>.sql.gz` (права 600).
Дополнительно — ежедневный дамп по cron (хранить 14 дней) и копия на другой сервер.

```cron
30 3 * * * mysqldump --defaults-extra-file=/var/www/parsimony/shared/mysql-backup.cnf --single-transaction parsimony_prod | gzip > /var/www/parsimony/backups/daily-$(date +\%F).sql.gz
0 4 * * * find /var/www/parsimony/backups -name 'daily-*.sql.gz' -mtime +14 -delete
```

Загруженные изображения (`shared/var/storage/media`) копируются отдельно, например `rsync` раз в сутки:
они не в Git и не в дампе БД.

Восстановление БД из дампа:

```bash
sudo touch /var/www/parsimony/shared/maintenance   # Nginx отдаёт 503 (если настроен), запись остановлена
gunzip < backups/parsimony_prod-20261214103000.sql.gz | mysql --defaults-extra-file=shared/mysql-backup.cnf parsimony_prod
# затем откат кода на релиз, который соответствует дампу (п. 2)
sudo rm /var/www/parsimony/shared/maintenance
```

Данные, записанные между дампом и восстановлением (новые заказы), будут потеряны — их нужно выгрузить
до восстановления (`SELECT … WHERE created_at > …`) и внести заново.

Восстановление проверяется заранее: раз в месяц дамп разворачивается в отдельную базу и проверяется
`doctrine:schema:validate` и выборочными запросами.

## 5. Проверка после отката

```bash
curl -fsS -H "Host: parsimony.example.com" http://127.0.0.1/health
# ожидается: {"status":"ok","checks":{"app":"ok","database":"ok"},...}
tail -n 50 /var/www/parsimony/shared/var/log/prod-$(date +%F).log
```

Затем вручную: вход `sales@`, список заказов, открыть заказ, `GET /api/orders` с сессией. Записать в журнал
инцидента: время, релиз до/после, причину, откатывалась ли БД.
