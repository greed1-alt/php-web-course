# Что это: скрипт запуска ЛР 12 на локальном хосте (Windows, PowerShell).
# Что делает: при первом запуске готовит проект (при необходимости создаёт базовый Symfony 7.4, пакеты, .env.local,
#   база bizflow_lab12, миграции, фикстуры),
#   затем запускает встроенный сервер PHP на http://127.0.0.1:8000 и открывает браузер.
#   Повторный запуск только стартует сервер. Флаг -Reset заново создаёт базу и загружает демо-данные.
# Запуск из папки лабы:  powershell -ExecutionPolicy Bypass -File .\start-lab12.ps1
param(
    [string]$Source = "C:\Projects\php-web-course\bizflow",   # рабочий Symfony-проект с vendor; если его нет — скрипт создаст свой
    [int]$Port = 8000,
    [switch]$Reset
)
$ErrorActionPreference = "Stop"
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$root = $PSScriptRoot
$app  = Join-Path $root "bizflow"
$utf8 = New-Object System.Text.UTF8Encoding($false)   # без BOM: Symfony не любит BOM в .env

function Step($t) { Write-Host "`n==> $t" -ForegroundColor Cyan }
function Fail($t) { Write-Host "`nОШИБКА: $t" -ForegroundColor Red; exit 1 }
function Run($exe, [string[]]$argv) {
    & $exe @argv
    if ($LASTEXITCODE -ne 0) { Fail "команда не выполнилась: $exe $($argv -join ' ')" }
}
function Sf([string[]]$argv) { Push-Location $app; try { Run "php" (@("bin/console") + $argv) } finally { Pop-Location } }
function PortOpen([int]$p) {
    $c = New-Object Net.Sockets.TcpClient
    try { return $c.ConnectAsync("127.0.0.1", $p).Wait(700) -and $c.Connected } catch { return $false } finally { $c.Dispose() }
}
function SetDbUrl([string]$file, [string]$line) {
    $keep = @()
    if (Test-Path $file) { $keep = @(Get-Content $file -Encoding UTF8 | Where-Object { $_ -notmatch '^\s*DATABASE_URL\s*=' }) }
    [IO.File]::WriteAllText($file, ((@($keep) + $line) -join "`n") + "`n", $utf8)
}

Step "1. Проверка PHP, Composer и MySQL"
if (-not (Get-Command php -ErrorAction SilentlyContinue)) { Fail "php не найден. Добавь C:\php в PATH." }
if (-not (Get-Command composer -ErrorAction SilentlyContinue)) { Fail "composer не найден." }
php -r "echo 'PHP ', PHP_VERSION, PHP_EOL;"
$ext = php -r "echo implode(',', array_filter(['pdo_mysql','intl','mbstring','fileinfo','gd'], fn(`$e) => !extension_loaded(`$e)));"
if ($ext) { Fail "в php.ini не включены расширения: $ext (раскомментируй extension=... в C:\php\php.ini)" }
if (-not (PortOpen 3306)) { Fail "MySQL не отвечает на 127.0.0.1:3306. Запусти службу MySQL (services.msc → MySQL80 → Запустить)." }

Step "2. Проект Symfony"
if (-not (Test-Path (Join-Path $app "vendor"))) {
    if (-not (Test-Path (Join-Path $Source "vendor"))) {
        # Рабочего проекта нет — создаём чистый Symfony 7.4 со всеми пакетами проекта (один раз, 3–10 минут)
        $Source = Join-Path $root "_symfony-base"
        if (-not (Test-Path (Join-Path $Source "vendor"))) {
            Write-Host "    Рабочего Symfony-проекта нет. Создаю базовый проект в $Source (нужен интернет)..."
            if (Test-Path $Source) { Remove-Item $Source -Recurse -Force }
            Run "composer" @("create-project", "symfony/skeleton:7.4.*", $Source, "--no-interaction")
            Push-Location $Source
            try {
                Run "composer" @("config", "--json", "extra.symfony.docker", "false")
                Run "composer" @("require", "webapp", "--no-interaction")
                Run "composer" @("require", "--no-interaction", "symfony/monolog-bundle", "friendsofsymfony/rest-bundle", "nelmio/api-doc-bundle", "league/flysystem-bundle")
                Run "composer" @("require", "--dev", "--no-interaction", "doctrine/doctrine-fixtures-bundle", "league/flysystem-memory")
            } finally { Pop-Location }
        }
    }
    if (Test-Path (Join-Path $root "prepare-bizflow.ps1")) {
        & (Join-Path $root "prepare-bizflow.ps1") -Source $Source
        if (-not (Test-Path (Join-Path $app "vendor"))) { Fail "не удалось подготовить bizflow (см. сообщение выше)." }
    } else {
        Push-Location $app; try { Run "composer" @("install", "--no-interaction") } finally { Pop-Location }
    }
}
Push-Location $app
try {
    $need = @()
    if (-not (Test-Path "vendor\friendsofsymfony\rest-bundle")) { $need += "friendsofsymfony/rest-bundle" }
    if (-not (Test-Path "vendor\nelmio\api-doc-bundle"))        { $need += "nelmio/api-doc-bundle" }
    if (-not (Test-Path "vendor\league\flysystem-bundle"))      { $need += "league/flysystem-bundle" }
    if ($need) { Run "composer" (@("require", "--no-interaction") + $need) }
    if (-not (Test-Path "vendor\league\flysystem-memory"))      { Run "composer" @("require", "--dev", "--no-interaction", "league/flysystem-memory") }
    # Сторонние (contrib) recipes Composer без вопросов не применяет — подключаем бандлы сами
    $bundles = [IO.File]::ReadAllText((Join-Path $app "config\bundles.php"))
    foreach ($cls in "FOS\RestBundle\FOSRestBundle", "Nelmio\ApiDocBundle\NelmioApiDocBundle", "League\FlysystemBundle\FlysystemBundle", "Symfony\Bundle\MonologBundle\MonologBundle") {
        if ($bundles -notlike "*$cls*") { $bundles = $bundles -replace '\];\s*$', "    ${cls}::class => ['all' => true],`r`n];`r`n" }
    }
    [IO.File]::WriteAllText((Join-Path $app "config\bundles.php"), $bundles, $utf8)
    $cj = Get-Content composer.json -Raw
    if ($cj -notmatch '"check"') { Run "composer" @("config", "scripts.check", "@php bin/check.php"); Run "composer" @("config", "process-timeout", "0") }
} finally { Pop-Location }

Step "3. Подключение к базе (.env.local)"
$envLocal = Join-Path $app ".env.local"
if (-not (Test-Path $envLocal) -or -not (Select-String -Path $envLocal -Pattern "bizflow_lab12" -Quiet)) {
    $user = Read-Host "Пользователь MySQL [root]"; if (-not $user) { $user = "root" }
    $sec  = Read-Host "Пароль MySQL для $user" -AsSecureString
    $pass = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec))
    $url  = "mysql://$([uri]::EscapeDataString($user)):$([uri]::EscapeDataString($pass))@127.0.0.1:3306/bizflow_lab12?serverVersion=8.0.36&charset=utf8mb4"
    $line = "DATABASE_URL=`"$url`""
    SetDbUrl $envLocal $line
    SetDbUrl (Join-Path $app ".env.test.local") $line
    Write-Host "    записано в .env.local и .env.test.local (в Git не попадают)"
    $Reset = $true
}

$marker = Join-Path $app "var\.lab12-ready"
if ($Reset -or -not (Test-Path $marker)) {
    Step "4. База bizflow_lab12: схема и демо-данные"
    if ($Reset) { Sf @("doctrine:database:drop", "--force", "--if-exists") }
    Sf @("doctrine:database:create", "--if-not-exists")
    $mig = Join-Path $app "migrations"
    if (-not (Test-Path $mig) -or -not (Get-ChildItem $mig -Filter *.php -ErrorAction SilentlyContinue)) {
        New-Item -ItemType Directory -Force $mig | Out-Null
        Sf @("make:migration", "--no-interaction")
    }
    Sf @("doctrine:migrations:migrate", "-n", "--allow-no-migration")
    Sf @("doctrine:schema:validate")
    Sf @("doctrine:fixtures:load", "-n")
    Sf @("assets:install", "public")
    Sf @("cache:clear")
    New-Item -ItemType File -Force $marker | Out-Null
} else {
    Write-Host "`n==> 4. База уже готова (заново: .\start-lab12.ps1 -Reset)"
}

Step "5. Запуск сервера"
while (PortOpen $Port) { $Port++ }
$urlSite = "http://127.0.0.1:$Port"
Write-Host ""
Write-Host "  Сайт:          $urlSite" -ForegroundColor Green
Write-Host "  Swagger (API): $urlSite/api/doc"
Write-Host "  Вход: sales@parsimony.test / manager@parsimony.test / admin@parsimony.test, пароль Parsimony-2026"
Write-Host "  Остановить сервер: Ctrl+C в этом окне"
Write-Host ""
Start-Process $urlSite
Push-Location $app
try { php -S "127.0.0.1:$Port" -t public } finally { Pop-Location }
