param(
    [string]$PythonCommand = "py -3.12"
)

$ErrorActionPreference = "Stop"

$projectRoot = Resolve-Path (Join-Path $PSScriptRoot "..")
Set-Location $projectRoot

function Get-EnvValue([string]$envFilePath, [string]$key) {
    if (-not (Test-Path $envFilePath)) {
        return $null
    }

    $text = Get-Content $envFilePath -Raw
    $match = [regex]::Match($text, "(?m)^" + [regex]::Escape($key) + "=(.*)$")
    if (-not $match.Success) {
        return $null
    }

    $value = $match.Groups[1].Value.Trim()
    $value = $value.Trim("'")
    $value = $value.Trim('"')

    return $value
}

function To-ProjectRelativePath([string]$absolutePath) {
    $resolvedRoot = (Resolve-Path $projectRoot).Path.TrimEnd('\','/')
    $resolvedPath = (Resolve-Path $absolutePath).Path

    if ($resolvedPath.StartsWith($resolvedRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
        $relative = $resolvedPath.Substring($resolvedRoot.Length).TrimStart('\','/')
        return ($relative -replace '\\', '/')
    }

    return ($resolvedPath -replace '\\', '/')
}
function Resolve-ModelPath([string]$projectRootPath, [string]$envFilePath) {
    $configuredModel = Get-EnvValue $envFilePath "DIABETES_MODEL_PATH"
    if (-not [string]::IsNullOrWhiteSpace($configuredModel)) {
        $candidate = $configuredModel
        if (-not [System.IO.Path]::IsPathRooted($candidate)) {
            $candidate = Join-Path $projectRootPath ($candidate -replace '/', '\\')
        }

        if (Test-Path $candidate) {
            return (Resolve-Path $candidate).Path
        }

        throw "DIABETES_MODEL_PATH di .env mengarah ke path yang tidak ditemukan: $configuredModel. Perbaiki path atau salin file model yang benar agar hasil konsisten lintas perangkat."
    }

    $fallbackModels = @(
        "storage/app/models/model.keras",
        "storage/app/models/model.h5",
        "storage/app/models/model.hdf5",
        "storage/app/models/model.tflite"
    )

    foreach ($relativePath in $fallbackModels) {
        $candidate = Join-Path $projectRootPath ($relativePath -replace '/', '\\')
        if (Test-Path $candidate) {
            return (Resolve-Path $candidate).Path
        }
    }

    throw "Model tidak ditemukan. Simpan model di storage/app/models (contoh: model.keras atau model.tflite), atau isi DIABETES_MODEL_PATH di .env dengan path yang valid."
}

function Get-FileSha256([string]$path) {
    if (-not (Test-Path $path)) {
        return $null
    }

    $hash = Get-FileHash -Path $path -Algorithm SHA256
    return $hash.Hash
}

function Is-KerasModelFile([string]$path) {
    if ([string]::IsNullOrWhiteSpace($path)) {
        return $false
    }

    $extension = [System.IO.Path]::GetExtension($path)
    if ([string]::IsNullOrWhiteSpace($extension)) {
        return $false
    }

    $ext = $extension.ToLowerInvariant()
    return $ext -eq ".keras" -or $ext -eq ".h5" -or $ext -eq ".hdf5"
}

function Test-PythonCommand([string]$command) {
    if ([string]::IsNullOrWhiteSpace($command)) {
        return $false
    }

    $originalErrorPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = "Continue"
        cmd /c "$command --version" 1> $null 2> $null
        return $LASTEXITCODE -eq 0
    }
    catch {
        return $false
    }
    finally {
        $ErrorActionPreference = $originalErrorPreference
    }
}

function Get-PythonExecutablePath([string]$command) {
    if ([string]::IsNullOrWhiteSpace($command)) {
        return $null
    }

    $originalErrorPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = "Continue"
        $output = cmd /c "$command -c ""import sys; print(sys.executable)""" 2> $null
        if ($LASTEXITCODE -ne 0) {
            return $null
        }

        $line = ($output | Select-Object -Last 1)
        if ($null -eq $line) {
            return $null
        }

        return $line.ToString().Trim()
    }
    catch {
        return $null
    }
    finally {
        $ErrorActionPreference = $originalErrorPreference
    }
}

function Test-PythonCanCreateVenv([string]$command) {
    if ([string]::IsNullOrWhiteSpace($command)) {
        return $false
    }

    $originalErrorPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = "Continue"
        cmd /c "$command -c ""import ensurepip, venv; print('ok')""" 1> $null 2> $null
        return $LASTEXITCODE -eq 0
    }
    catch {
        return $false
    }
    finally {
        $ErrorActionPreference = $originalErrorPreference
    }
}

function Is-UnsupportedEmbeddedPython([string]$pythonExecutablePath) {
    if ([string]::IsNullOrWhiteSpace($pythonExecutablePath)) {
        return $false
    }

    $normalized = $pythonExecutablePath.Replace('/', '\\').ToLowerInvariant()
    return $normalized.Contains('\\inkscape\\')
}

function Resolve-PythonCommand([string]$preferred) {
    $candidates = @($preferred, 'py -3.12', 'py -3.10', 'py -3', 'py', 'python', 'python3') |
        Where-Object { -not [string]::IsNullOrWhiteSpace($_) }

    $seen = @{}
    $rejections = @()

    foreach ($candidate in $candidates) {
        $trimmed = $candidate.Trim()
        $key = $trimmed.ToLowerInvariant()
        if ($seen.ContainsKey($key)) {
            continue
        }

        $seen[$key] = $true
        if (-not (Test-PythonCommand $trimmed)) {
            $rejections += "[$trimmed] tidak dapat dijalankan"
            continue
        }

        $pythonExecutable = Get-PythonExecutablePath $trimmed
        if (Is-UnsupportedEmbeddedPython $pythonExecutable) {
            $rejections += "[$trimmed] mengarah ke Python embedded tidak didukung: $pythonExecutable"
            continue
        }

        if (-not (Test-PythonCanCreateVenv $trimmed)) {
            $detail = if ([string]::IsNullOrWhiteSpace($pythonExecutable)) { $trimmed } else { $pythonExecutable }
            $rejections += "[$trimmed] tidak mendukung pembuatan virtual environment (ensurepip/venv): $detail"
            continue
        }

        return $trimmed
    }

    $reasonText = if ($rejections.Count -gt 0) { " Detail kandidat: " + ($rejections -join " | ") } else { "" }
    throw "Python yang cocok untuk membuat virtual environment tidak ditemukan.$reasonText Install Python resmi dari python.org (3.12+) dengan opsi 'Add Python to PATH', lalu jalankan ulang script dengan -PythonCommand python atau path absolut python.exe."
}

$ResolvedPythonCommand = Resolve-PythonCommand $PythonCommand
Write-Host "Python command terdeteksi: $ResolvedPythonCommand"

Write-Host "[1/8] Menyiapkan file .env..."
if (-not (Test-Path ".env")) {
    Copy-Item ".env.example" ".env"
}

$envPath = Join-Path $projectRoot ".env"

Write-Host "[2/8] Memastikan model deteksi tersedia..."
$resolvedModelPath = Resolve-ModelPath $projectRoot $envPath
$modelPathForEnv = To-ProjectRelativePath $resolvedModelPath
Write-Host "Model terdeteksi: $modelPathForEnv" -ForegroundColor Gray
$modelHash = Get-FileSha256 $resolvedModelPath
if (-not [string]::IsNullOrWhiteSpace($modelHash)) {
    Write-Host "Model SHA256: $modelHash" -ForegroundColor Gray
}

$labelsPath = Join-Path $projectRoot "storage/app/models/labels.txt"
if (-not (Test-Path $labelsPath)) {
    Write-Host "labels.txt belum ada. Sistem akan memakai label default (diabetes/non_diabetes)." -ForegroundColor DarkYellow
} else {
    $labelsHash = Get-FileSha256 $labelsPath
    if (-not [string]::IsNullOrWhiteSpace($labelsHash)) {
        Write-Host "Labels SHA256: $labelsHash" -ForegroundColor Gray
    }
}

Write-Host "[3/8] Membuat virtual environment Python (.venv)..."
if (-not (Test-Path ".venv/Scripts/python.exe")) {
    cmd /c "$ResolvedPythonCommand -m venv .venv"

    if (-not (Test-Path ".venv/Scripts/python.exe")) {
        throw "Gagal membuat virtual environment .venv. Pastikan Python terinstall benar."
    }
}

Write-Host "[4/8] Install dependency inferensi model..."
& .\.venv\Scripts\python.exe -m pip install --upgrade pip
& .\.venv\Scripts\python.exe -m pip install -r scripts/requirements-detection.txt

Write-Host "[5/8] Validasi TensorFlow/Keras di .venv..."
$env:TF_CPP_MIN_LOG_LEVEL = "3"
$tfVersion = & .\.venv\Scripts\python.exe -c "import tensorflow as tf; print(tf.__version__)" 2>$null
if ($LASTEXITCODE -ne 0) {
    throw "TensorFlow gagal diimport dari .venv. Pastikan paket tensorflow berhasil diinstal dan CPU mendukung TensorFlow."
}
Write-Host ("TensorFlow version: " + ($tfVersion | Select-Object -Last 1)) -ForegroundColor Gray

if (Is-KerasModelFile $resolvedModelPath) {
    Write-Host "[6/8] Validasi load model Keras..."
    $kerasCheckScript = Join-Path $projectRoot "tmp_check_keras_load.py"
    @'
from pathlib import Path
import sys

project_root = Path(__file__).resolve().parent
sys.path.insert(0, str(project_root / "scripts"))

import detect_tflite as detector

model_path = Path(sys.argv[1])
detector.load_keras_model(model_path)
print("keras-load-ok")
'@ | Set-Content -Path $kerasCheckScript -Encoding UTF8

    try {
        & .\.venv\Scripts\python.exe $kerasCheckScript $resolvedModelPath | Out-Null
    }
    catch {
        throw "TensorFlow terpasang, tetapi model .keras gagal diload di laptop ini. Kemungkinan: versi TensorFlow tidak kompatibel, RAM tidak cukup, atau CPU tidak mendukung instruksi yang dibutuhkan TensorFlow."
    }
    finally {
        Remove-Item $kerasCheckScript -Force -ErrorAction SilentlyContinue
    }
} else {
    Write-Host "[6/8] Model bukan .keras/.h5/.hdf5, skip validasi load model Keras." -ForegroundColor DarkGray
}

Write-Host "[7/8] Sinkronkan konfigurasi DIABETES_MODEL_* di .env..."
$envText = Get-Content $envPath -Raw

function Set-OrAppendEnv([string]$text, [string]$key, [string]$value) {
    $pattern = "(?m)^" + [regex]::Escape($key) + "=.*$"
    $replacement = "$key=$value"
    if ([regex]::IsMatch($text, $pattern)) {
        return [regex]::Replace($text, $pattern, [System.Text.RegularExpressions.MatchEvaluator]{ param($m) $replacement })
    }

    if (-not $text.EndsWith("`n")) {
        $text += "`n"
    }

    return $text + $replacement + "`n"
}

$envText = Set-OrAppendEnv $envText "DIABETES_MODEL_PYTHON" ".venv/Scripts/python.exe"
$envText = Set-OrAppendEnv $envText "DIABETES_MODEL_SCRIPT" "scripts/detect_tflite.py"
$envText = Set-OrAppendEnv $envText "DIABETES_MODEL_PATH" $modelPathForEnv
$envText = Set-OrAppendEnv $envText "DIABETES_MODEL_LABELS_PATH" "storage/app/models/labels.txt"
$envText = Set-OrAppendEnv $envText "DIABETES_MODEL_TIMEOUT" "120"

Set-Content -Path $envPath -Value $envText -Encoding UTF8

Write-Host "[8/8] Membersihkan cache config Laravel..."
if (-not (Test-Path "vendor/autoload.php")) {
    throw "Dependency Laravel belum terpasang (vendor/autoload.php tidak ditemukan). Jalankan dulu: composer install, atau gunakan scripts/setup-project-windows.ps1."
}

php artisan config:clear | Out-Null

Write-Host "Selesai. Deteksi model siap dipakai di laptop ini." -ForegroundColor Green