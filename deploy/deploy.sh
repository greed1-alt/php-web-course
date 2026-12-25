#!/usr/bin/env bash
# Что это: Скрипт развёртывания на сервер Nginx + PHP-FPM (ЛР 11).
# Что делает: Получает версию из Git, запускает проверки и тесты, ставит production-зависимости, делает копию
#   БД, выполняет миграции, чистит кэш, переключает сайт и проверяет /health; при сбое откатывает.
# Развёртывание Parsimony на сервер Nginx + PHP-FPM (ЛР 11).
#
# Структура на сервере (стратегия «релизы + символьная ссылка»):
#   /var/www/parsimony/
#   ├── releases/20261214103000/   ← каждая версия в своём каталоге (git clone)
#   ├── shared/                    ← общее для всех версий: .env.local, .env.test.local, загрузки, логи
#   ├── backups/                   ← дампы БД перед миграциями
#   └── current -> releases/…      ← Nginx смотрит сюда (root …/current/bizflow/public)
#
# Использование:  deploy/deploy.sh [ветка или тег]       например: deploy/deploy.sh lab-12
# Переменные (необязательно): APP_ROOT, REPO_URL, PHP_FPM_SERVICE, HEALTH_URL, HEALTH_HOST, DB_NAME, KEEP_RELEASES

set -Eeuo pipefail

REF="${1:-main}"
APP_ROOT="${APP_ROOT:-/var/www/parsimony}"
REPO_URL="${REPO_URL:-https://github.com/greed1-alt/php-web-course.git}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1/health}"
HEALTH_HOST="${HEALTH_HOST:-parsimony.example.com}"   # server_name из nginx/parsimony.conf
DB_NAME="${DB_NAME:-parsimony_prod}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"

RELEASE="$(date +%Y%m%d%H%M%S)"
RELEASE_DIR="$APP_ROOT/releases/$RELEASE"
APP="$RELEASE_DIR/bizflow"
SHARED="$APP_ROOT/shared"
PREVIOUS="$(readlink -f "$APP_ROOT/current" 2>/dev/null || true)"

# Неудачный релиз удаляется, если сайт на него не переключён — пользователи его не видели
cleanup_failed_release() {
    if [ "$(readlink -f "$APP_ROOT/current" 2>/dev/null || true)" != "$RELEASE_DIR" ]; then
        rm -rf "$RELEASE_DIR"
    fi
}
trap 'cleanup_failed_release' ERR

step() { printf '\n==> %s\n' "$*"; }
fail() { printf '\nОШИБКА: %s\n' "$*" >&2; cleanup_failed_release; exit 1; }
console() { (cd "$APP" && APP_ENV=prod APP_DEBUG=0 "$PHP" bin/console "$@"); }

[ -f "$SHARED/.env.local" ] || fail "нет $SHARED/.env.local (шаблон: deploy/env.prod.example)"
mkdir -p "$APP_ROOT/releases" "$APP_ROOT/backups" "$SHARED/var/storage/media" "$SHARED/var/log"

step "1/8 Получение новой версии: $REF"
git clone --quiet --depth 1 --branch "$REF" "$REPO_URL" "$RELEASE_DIR"
git -C "$RELEASE_DIR" log -1 --format='    коммит %h: %s'

step "2/8 Общие файлы: окружение, загруженные изображения, логи"
ln -sfn "$SHARED/.env.local" "$APP/.env.local"
[ -f "$SHARED/.env.test.local" ] && ln -sfn "$SHARED/.env.test.local" "$APP/.env.test.local"
mkdir -p "$APP/var"
ln -sfn "$SHARED/var/storage" "$APP/var/storage"
ln -sfn "$SHARED/var/log" "$APP/var/log"

step "3/8 Проверки перед развёртыванием (тесты — обязательны)"
(cd "$APP" && "$COMPOSER" install --no-interaction --no-progress)   # с dev-пакетами: нужен PHPUnit
"$RELEASE_DIR/deploy/pre-deploy-check.sh" "$APP" "$SHARED/.env.local" \
    || fail "pre-deploy-check не пройден — развёртывание остановлено, сайт не изменён"

step "4/8 Production-зависимости"
(cd "$APP" && APP_ENV=prod "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress)
(cd "$APP" && "$COMPOSER" dump-env prod)   # .env* → .env.local.php: без разбора .env на каждом запросе

step "5/8 Резервная копия БД перед миграциями"
BACKUP="$APP_ROOT/backups/$DB_NAME-$RELEASE.sql.gz"
mysqldump --defaults-extra-file="$SHARED/mysql-backup.cnf" --single-transaction --routines --triggers "$DB_NAME" | gzip > "$BACKUP"
chmod 600 "$BACKUP"
echo "    $BACKUP"

step "6/8 Миграции"
console doctrine:migrations:migrate --no-interaction --allow-no-migration

step "7/8 Кэш: очистка и прогрев"
console cache:clear --no-warmup
console cache:warmup
chmod -R g+w "$APP/var/cache"

step "8/8 Переключение и проверка /health"
ln -sfn "$RELEASE_DIR" "$APP_ROOT/current.new"
mv -Tf "$APP_ROOT/current.new" "$APP_ROOT/current"     # атомарная замена ссылки
sudo systemctl reload "$PHP_FPM_SERVICE"                # сброс OPcache и realpath-кэша

healthy=0
for attempt in 1 2 3 4 5; do
    if curl -fsS --max-time 5 -H "Host: $HEALTH_HOST" "$HEALTH_URL" | grep -q '"status":"ok"'; then
        healthy=1
        break
    fi
    echo "    /health не ответил ok (попытка $attempt), жду…"
    sleep 3
done

if [ "$healthy" -ne 1 ]; then
    if [ -n "$PREVIOUS" ] && [ -d "$PREVIOUS" ]; then
        ln -sfn "$PREVIOUS" "$APP_ROOT/current.new"
        mv -Tf "$APP_ROOT/current.new" "$APP_ROOT/current"
        sudo systemctl reload "$PHP_FPM_SERVICE"
        fail "health check не пройден — сайт возвращён на $PREVIOUS. БД: см. docs/deployment/rollback.md, дамп $BACKUP"
    fi
    fail "health check не пройден, предыдущей версии нет"
fi

echo "    /health: ok"

# Старые релизы: оставляем последние $KEEP_RELEASES (для быстрого отката)
ls -1dt "$APP_ROOT"/releases/*/ | tail -n +"$((KEEP_RELEASES + 1))" | xargs -r rm -rf

printf '\nГотово: релиз %s (%s) работает.\n' "$RELEASE" "$REF"
