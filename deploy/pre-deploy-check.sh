#!/usr/bin/env bash
# Что это: Скрипт проверок перед развёртыванием (ЛР 11).
# Что делает: Проверяет APP_ENV=prod и APP_DEBUG=0, composer validate и audit, YAML, Twig, схему Doctrine и
#   запускает тесты; при любой ошибке возвращает код 1 и останавливает развёртывание.
# Проверки перед production-развёртыванием Parsimony (ЛР 11).
# Любая неудачная проверка → код возврата 1, и deploy.sh не переключает сайт на новую версию.
#
# Использование:
#   deploy/pre-deploy-check.sh [каталог bizflow] [файл production-окружения]
# По умолчанию: bizflow рядом с каталогом deploy/ и его .env.local.
#
# Нужны dev-зависимости (composer install без --no-dev) и тестовая БД в .env.test.local:
# тесты — обязательный шлюз (gate) развёртывания.

set -Euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP="${1:-$SCRIPT_DIR/../bizflow}"
ENV_FILE="${2:-$APP/.env.local}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"

failed=()

check() {
    local name="$1"
    shift
    printf '\n--- %s\n' "$name"
    if "$@"; then
        printf '    OK: %s\n' "$name"
    else
        printf '    FAIL: %s\n' "$name" >&2
        failed+=("$name")
    fi
}

env_is_prod() {
    grep -Eq "^[[:space:]]*APP_ENV=[\"']?prod[\"']?[[:space:]]*$" "$ENV_FILE"
}

env_has_no_debug() {
    # APP_DEBUG=1 / true / on запрещены; разрешено только APP_DEBUG=0 (или отсутствие — тогда в prod debug выключен)
    ! grep -Eiq "^[[:space:]]*APP_DEBUG=[\"']?(1|true|on|yes)[\"']?[[:space:]]*$" "$ENV_FILE"
}

cd "$APP" || { echo "Нет каталога $APP" >&2; exit 1; }
[ -f "$ENV_FILE" ] || { echo "Нет файла окружения $ENV_FILE" >&2; exit 1; }

echo "Проверка: $(pwd), окружение: $ENV_FILE"

# 1. Окружение
check "APP_ENV=prod в $ENV_FILE"            env_is_prod
check "нет APP_DEBUG=1 в $ENV_FILE"         env_has_no_debug

# 2. Зависимости
check "composer validate"                   "$COMPOSER" validate --no-check-publish
check "composer audit (уязвимые пакеты)"    "$COMPOSER" audit --no-interaction

# 3. Конфигурация и шаблоны (окружение test: dev-бандлы не нужны, а БД — тестовая)
check "YAML"                                "$PHP" bin/console lint:yaml config --parse-tags --env=test
check "Twig"                                "$PHP" bin/console lint:twig templates --env=test
check "контейнер сервисов"                  "$PHP" bin/console lint:container --env=test

# 4. Doctrine: соответствие сущностей и схемы на тестовой БД после миграций
check "миграции тестовой БД"                "$PHP" bin/console doctrine:migrations:migrate -n --allow-no-migration --env=test
check "фикстуры тестовой БД"                "$PHP" bin/console doctrine:fixtures:load -n --env=test
check "Doctrine schema"                     "$PHP" bin/console doctrine:schema:validate --env=test

# 5. Тесты — deployment gate
check "PHPUnit"                             "$PHP" bin/phpunit

echo
if [ "${#failed[@]}" -gt 0 ]; then
    echo "РАЗВЁРТЫВАНИЕ ЗАПРЕЩЕНО. Не пройдено проверок: ${#failed[@]}" >&2
    printf '  - %s\n' "${failed[@]}" >&2
    exit 1
fi

echo "Все проверки пройдены — можно развёртывать."
