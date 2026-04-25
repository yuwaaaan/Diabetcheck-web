param(
    [string]$PythonCommand = "py -3.12",
    [switch]$SkipNpmInstall,
    [switch]$SkipBuild,
    [switch]$SkipModelSetup,
    [switch]$StartServer,
    [switch]$DryRun
)

$ErrorActionPreference = "Stop"

function Write-Step([string]$message) {
    Write-Host "`n==> $message" -ForegroundColor Cyan
}

function Require-Command([string]$commandName, [string]$installHint) {
    if (-not (Get-Command $commandName -ErrorAction SilentlyContinue)) {
        throw "Perintah '$commandName' tidak ditemukan. $installHint"
    }
}

function Invoke-Step([scriptblock]$script, [string]$preview) {
    if ($DryRun) {
        Write-Host "[DRY RUN] $preview" -ForegroundColor Yellow
        return
    }

    & $script
}

function Ensure-Directory([string]$path) {
    if (-not (Test-Path $path)) {
        New-Item -ItemType Directory -Path $path -Force | Out-Null
    }
}

function Get-EnvValue([string]$envFilePath, [string]$key) {
    if (-not (Test-Path $envFilePath)) {
        return $null
    }

    $text = Get-Content $envFilePath -Raw
    $match = [regex]::Match($text, "(?m)^" + [regex]::Escape($key) + "=(.*)$")
    if (-not $match.Success) {
        return $null
    }

    return $match.Groups[1].Value.Trim()
}

$projectRoot = Resolve-Path (Join-Path $PSScriptRoot "..")
Set-Location $projectRoot

Write-Host "Project root: $projectRoot" -ForegroundColor Gray

Write-Step "Validasi tools utama"
Require-Command "php" "Install PHP 8.3+ lalu pastikan masuk PATH."
Require-Command "composer" "Install Composer lalu pastikan masuk PATH."
Require-Command "powershell" "PowerShell harus tersedia di Windows."

$needsNpm = (-not $SkipNpmInstall) -or (-not $SkipBuild)
if ($needsNpm) {
    Require-Command "npm" "Install Node.js (npm) lalu pastikan masuk PATH, atau jalankan dengan -SkipNpmInstall -SkipBuild."
}

Write-Step "Menyiapkan file .env"
Invoke-Step {
    if (-not (Test-Path ".env")) {
        Copy-Item ".env.example" ".env"
    }
} "Copy .env.example ke .env jika belum ada"

Write-Step "Menyiapkan direktori runtime Laravel"
Invoke-Step {
    $runtimeDirs = @(
        "bootstrap/cache",
        "storage/framework",
        "storage/framework/cache",
        "storage/framework/cache/data",
        "storage/framework/sessions",
        "storage/framework/views",
        "storage/logs"
    )

    foreach ($dir in $runtimeDirs) {
        Ensure-Directory $dir
    }
} "Buat direktori runtime: bootstrap/cache, storage/framework/*, storage/logs"

$envPath = Join-Path $projectRoot ".env"
$dbConnection = (Get-EnvValue $envPath "DB_CONNECTION")
if ([string]::IsNullOrWhiteSpace($dbConnection)) {
    $dbConnection = "sqlite"
}

Write-Step "Install dependency backend (Composer)"
Invoke-Step {
    composer install
} "composer install"

if (-not $SkipNpmInstall) {
    Write-Step "Install dependency frontend (npm)"
    Invoke-Step {
        npm install
    } "npm install"
} else {
    Write-Host "Skip npm install sesuai parameter." -ForegroundColor DarkYellow
}

Write-Step "Generate APP_KEY jika belum ada"
Invoke-Step {
    $appKey = Get-EnvValue $envPath "APP_KEY"
    if ([string]::IsNullOrWhiteSpace($appKey)) {
        php artisan key:generate
    } else {
        Write-Host "APP_KEY sudah ada, tidak di-generate ulang." -ForegroundColor Gray
    }
} "Cek APP_KEY lalu php artisan key:generate bila kosong"

if ($dbConnection -eq "sqlite") {
    Write-Step "Menyiapkan file SQLite"
    Invoke-Step {
        if (-not (Test-Path "database/database.sqlite")) {
            New-Item "database/database.sqlite" -ItemType File | Out-Null
        }
    } "Buat database/database.sqlite jika belum ada"
}

Write-Step "Menjalankan migration database"
Invoke-Step {
    php artisan migrate --force
} "php artisan migrate --force"

if (-not $SkipModelSetup) {
    Write-Step "Setup environment deteksi model (Python + venv + package)"
    Invoke-Step {
        & powershell -ExecutionPolicy Bypass -File "scripts/setup-detection-windows.ps1" -PythonCommand $PythonCommand

        if ($LASTEXITCODE -ne 0) {
            throw "setup-detection-windows.ps1 gagal dengan exit code $LASTEXITCODE"
        }
    } "powershell -ExecutionPolicy Bypass -File scripts/setup-detection-windows.ps1 -PythonCommand `"$PythonCommand`""
} else {
    Write-Host "Skip setup model sesuai parameter." -ForegroundColor DarkYellow
}

if (-not $SkipBuild) {
    Write-Step "Build asset frontend"
    Invoke-Step {
        npm run build
    } "npm run build"
} else {
    Write-Host "Skip npm run build sesuai parameter." -ForegroundColor DarkYellow
}

Write-Step "Membersihkan cache Laravel"
Invoke-Step {
    php artisan config:clear
    php artisan view:clear
    php artisan route:clear
} "php artisan config:clear && view:clear && route:clear"

Write-Host "`nSetup selesai. Project siap dijalankan." -ForegroundColor Green
Write-Host "Jalankan: php artisan serve" -ForegroundColor Green

if ($StartServer) {
    Write-Step "Menjalankan server Laravel"
    Invoke-Step {
        php artisan serve
    } "php artisan serve"
}