<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class ImageDetectionService
{
    public function analyze(string $absoluteImagePath): array
    {
        if (! is_file($absoluteImagePath)) {
            throw new \RuntimeException('File gambar deteksi tidak ditemukan.');
        }

        $config = (array) config('services.diabetes_model', []);
        $configuredPython = (string) ($config['python_bin'] ?? 'python');
        $scriptPath = $this->resolveFilePath((string) ($config['script_path'] ?? ''), base_path('scripts/detect_tflite.py'));
        $modelPath = $this->resolveFilePath((string) ($config['model_path'] ?? ''), storage_path('app/models/model.tflite'));
        $labelsPath = $this->resolveFilePath((string) ($config['labels_path'] ?? ''), storage_path('app/models/labels.txt'));
        $timeout = max(5.0, (float) ($config['timeout'] ?? 45));
        $isKerasModel = $this->isKerasModelPath($modelPath);

        if (! is_file($scriptPath)) {
            throw new \RuntimeException('Script inferensi model tidak ditemukan di Laravel.');
        }

        if (! is_file($modelPath)) {
            throw new \RuntimeException('File model TFLite tidak ditemukan di Laravel.');
        }

        $baseArgs = [$scriptPath, '--image', $absoluteImagePath, '--model', $modelPath];
        if ($labelsPath !== '' && is_file($labelsPath)) {
            $baseArgs[] = '--labels';
            $baseArgs[] = $labelsPath;
        }

        $attemptErrors = [];
        $payload = null;

        $pythonCandidates = $this->pythonCandidates($configuredPython, $isKerasModel);
        $perCandidateTimeout = $timeout;

        foreach ($pythonCandidates as $pythonBin) {
            if ($isKerasModel && ! $this->supportsTensorFlow($pythonBin, $timeout)) {
                $attemptErrors[] = [
                    'python' => $pythonBin,
                    'error' => 'Interpreter ini tidak memiliki TensorFlow/Keras untuk model .keras.',
                ];
                continue;
            }

            $command = array_merge([$pythonBin], $baseArgs);
            $process = new Process($command, base_path(), $this->pythonProcessEnvironment());
            $process->setTimeout($perCandidateTimeout);

            try {
                $process->run();
            } catch (ProcessTimedOutException $timeoutException) {
                $attemptErrors[] = [
                    'python' => $pythonBin,
                    'stdout' => trim($process->getOutput()),
                    'stderr' => trim($process->getErrorOutput()),
                    'exit_code' => $process->getExitCode(),
                    'error' => 'Proses inferensi melebihi timeout ' . $perCandidateTimeout . ' detik.',
                    'timed_out' => true,
                    'timeout_type' => method_exists($timeoutException, 'isGeneralTimeout') && $timeoutException->isGeneralTimeout()
                        ? 'general'
                        : 'idle',
                ];
                continue;
            }

            if (! $process->isSuccessful()) {
                $attemptErrors[] = [
                    'python' => $pythonBin,
                    'stdout' => trim($process->getOutput()),
                    'stderr' => trim($process->getErrorOutput()),
                    'exit_code' => $process->getExitCode(),
                ];
                continue;
            }

            $decoded = json_decode((string) $process->getOutput(), true);
            if (! is_array($decoded)) {
                $attemptErrors[] = [
                    'python' => $pythonBin,
                    'stdout' => trim($process->getOutput()),
                    'stderr' => trim($process->getErrorOutput()),
                    'exit_code' => $process->getExitCode(),
                    'error' => 'Output model tidak valid (bukan JSON).',
                ];
                continue;
            }

            if (! empty($decoded['error'])) {
                $attemptErrors[] = [
                    'python' => $pythonBin,
                    'stdout' => trim($process->getOutput()),
                    'stderr' => trim($process->getErrorOutput()),
                    'exit_code' => $process->getExitCode(),
                    'error' => (string) $decoded['error'],
                ];
                continue;
            }

            $payload = $decoded;
            break;
        }

        if (! is_array($payload)) {
            Log::error('Deteksi model TFLite gagal.', [
                'attempts' => $attemptErrors,
                'configured_python' => $configuredPython,
                'script_path' => $scriptPath,
                'model_path' => $modelPath,
                'labels_path' => $labelsPath,
                'process_env_debug' => $this->pythonProcessEnvDebug(),
            ]);

            $summaries = [];
            foreach ($attemptErrors as $attempt) {
                if (! is_array($attempt)) {
                    continue;
                }

                $errorText = (string) ($attempt['error'] ?? ($attempt['stdout'] !== '' ? $attempt['stdout'] : ($attempt['stderr'] ?? '')));
                $errorText = trim(preg_replace('/\s+/u', ' ', $errorText) ?? $errorText);
                if ($errorText === '') {
                    $errorText = 'tanpa output error';
                }

                $summaries[] = '[' . ($attempt['python'] ?? 'unknown') . '] ' . $errorText;
            }

            $detail = $summaries !== []
                ? implode(' | ', $summaries)
                : 'Tidak ada output error dari proses inferensi.';

            throw new \RuntimeException('Inferensi model gagal. ' . trim($detail));
        }

        $className = $this->normalizeClassName((string) ($payload['class_name'] ?? ''));
        $probabilities = $this->normalizeProbabilities(
            probabilities: (array) ($payload['all_probabilities'] ?? []),
            className: $className,
            confidence: (float) ($payload['confidence'] ?? 0.5)
        );

        $confidence = (float) ($probabilities[$className] ?? 0.5);
        $riskLevel = $this->riskLevel($className, $confidence);

        return [
            'class_name' => $className,
            'confidence' => round($confidence, 4),
            'risk_level' => $riskLevel,
            'risk_factors' => $this->riskFactors($className, $confidence),
            'model_backend' => isset($payload['backend']) ? (string) $payload['backend'] : null,
            'inference_ms' => isset($payload['inference_ms']) ? (float) $payload['inference_ms'] : null,
            'all_probabilities' => [
                'diabetes' => round((float) $probabilities['diabetes'], 4),
                'non_diabetes' => round((float) $probabilities['non_diabetes'], 4),
            ],
            'recommendations' => $this->recommendations($className, $confidence),
        ];
    }

    private function resolvePythonExecutable(string $configured): string
    {
        $value = trim($configured);
        if ($value === '') {
            return 'python';
        }

        if ($this->isAbsolutePath($value)) {
            return $value;
        }

        $normalizedValue = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $value);
        $relativeCandidate = base_path($normalizedValue);
        if (is_file($relativeCandidate)) {
            return $relativeCandidate;
        }

        return $normalizedValue;
    }

    private function pythonCandidates(string $configured, bool $preferAbsoluteCandidatesOnly = false): array
    {
        $absoluteCandidates = [];
        $commandCandidates = [];

        $venvPython = base_path('.venv/Scripts/python.exe');
        if (is_file($venvPython)) {
            $absoluteCandidates[] = $venvPython;
        }

        $workspaceRootVenv = dirname(base_path()) . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe';
        if (is_file($workspaceRootVenv)) {
            $absoluteCandidates[] = $workspaceRootVenv;
        }

        $configuredResolved = $this->resolvePythonExecutable($configured);
        if ($configuredResolved !== '' && $this->shouldUseConfiguredPythonCandidate($configuredResolved)) {
            if ($this->isAbsolutePath($configuredResolved) || str_contains($configuredResolved, '\\') || str_contains($configuredResolved, '/')) {
                $absoluteCandidates[] = $configuredResolved;
            } else {
                $commandCandidates[] = $configuredResolved;
            }
        }

        if (! $preferAbsoluteCandidatesOnly || $absoluteCandidates === []) {
            $commandCandidates[] = 'python';
            $commandCandidates[] = 'python3';
            $commandCandidates[] = 'py';
        }

        $candidates = [...$absoluteCandidates, ...$commandCandidates];

        $unique = [];
        foreach ($candidates as $candidate) {
            $normalized = str_replace('/', '\\', trim($candidate));
            $key = mb_strtolower($normalized);
            if ($key === '' || isset($unique[$key])) {
                continue;
            }

            $unique[$key] = $candidate;
        }

        return array_values($unique);
    }

    private function supportsTensorFlow(string $pythonBin, float $timeout): bool
    {
        $check = new Process(
            [$pythonBin, '-c', 'import tensorflow as tf; print("tf-ok")'],
            base_path(),
            $this->pythonProcessEnvironment()
        );
        $check->setTimeout(max(5.0, $timeout));

        try {
            $check->run();
        } catch (\Throwable) {
            return false;
        }

        return $check->isSuccessful();
    }

    private function isKerasModelPath(string $modelPath): bool
    {
        $extension = mb_strtolower((string) pathinfo($modelPath, PATHINFO_EXTENSION));

        return in_array($extension, ['keras', 'h5', 'hdf5'], true);
    }

    private function resolveFilePath(string $configured, string $fallback): string
    {
        $value = trim($configured);
        if ($value === '') {
            return $fallback;
        }

        if ($this->isAbsolutePath($value)) {
            return $value;
        }

        return base_path(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $value));
    }

    private function isAbsolutePath(string $path): bool
    {
        if ($path === '') {
            return false;
        }

        return preg_match('#^[A-Za-z]:[\\/]#', $path) === 1 || str_starts_with($path, '/') || str_starts_with($path, '\\\\');
    }

    private function pythonProcessEnvironment(): array
    {
        $systemRoot = $this->envValue(['SystemRoot', 'SYSTEMROOT']) ?: 'C:\\Windows';
        $winDir = $this->envValue(['WINDIR']) ?: $systemRoot;
        $temp = $this->envValue(['TEMP', 'TMP']) ?: sys_get_temp_dir();

        $path = $this->envValue(['PATH']) ?: '';
        $venvScripts = base_path('.venv/Scripts');
        if (is_dir($venvScripts) && stripos($path, $venvScripts) === false) {
            $path = $venvScripts . ($path !== '' ? PATH_SEPARATOR . $path : '');
        }

        $env = [
            'PATH' => $path,
            'SystemRoot' => $systemRoot,
            'SYSTEMROOT' => $systemRoot,
            'WINDIR' => $winDir,
            'TEMP' => $temp,
            'TMP' => $temp,
            'PYTHONIOENCODING' => 'utf-8',
            'PYTHONUTF8' => '1',
        ];

        // Prevent inherited values from forcing a broken Python runtime context.
        $env['PYTHONHOME'] = false;
        $env['PYTHONPATH'] = false;

        return $env;
    }

    private function pythonProcessEnvDebug(): array
    {
        $env = $this->pythonProcessEnvironment();

        return [
            'PATH_has_venv' => str_contains((string) ($env['PATH'] ?? ''), base_path('.venv/Scripts')),
            'SystemRoot' => (string) ($env['SystemRoot'] ?? ''),
            'WINDIR' => (string) ($env['WINDIR'] ?? ''),
            'TEMP' => (string) ($env['TEMP'] ?? ''),
            'PYTHONHOME_unset' => $env['PYTHONHOME'] === false,
            'PYTHONPATH_unset' => $env['PYTHONPATH'] === false,
        ];
    }

    private function envValue(array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = getenv($key);
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }

            $server = $_SERVER[$key] ?? null;
            if (is_string($server) && trim($server) !== '') {
                return $server;
            }
        }

        return null;
    }

    private function shouldUseConfiguredPythonCandidate(string $candidate): bool
    {
        $trimmed = trim($candidate);
        if ($trimmed === '') {
            return false;
        }

        if ($this->isAbsolutePath($trimmed)) {
            return is_file($trimmed);
        }

        $looksLikePath = str_contains($trimmed, '/') || str_contains($trimmed, '\\');
        if (! $looksLikePath) {
            return true;
        }

        return is_file(base_path(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $trimmed)));
    }

    private function normalizeClassName(string $className): string
    {
        $value = str_replace([' ', '-'], '_', mb_strtolower(trim($className)));
        if (in_array($value, ['diabetes', 'positive', 'positif'], true)) {
            return 'diabetes';
        }

        if (in_array($value, ['non_diabetes', 'nondiabetes', 'normal', 'negative', 'negatif', 'healthy'], true)) {
            return 'non_diabetes';
        }

        return 'non_diabetes';
    }

    private function normalizeProbabilities(array $probabilities, string $className, float $confidence): array
    {
        $diabetes = isset($probabilities['diabetes']) ? (float) $probabilities['diabetes'] : null;
        $nonDiabetes = isset($probabilities['non_diabetes']) ? (float) $probabilities['non_diabetes'] : null;

        if ($diabetes === null || $nonDiabetes === null) {
            $safeConfidence = $this->clamp($confidence);
            if ($className === 'diabetes') {
                $diabetes = $safeConfidence;
                $nonDiabetes = 1.0 - $safeConfidence;
            } else {
                $nonDiabetes = $safeConfidence;
                $diabetes = 1.0 - $safeConfidence;
            }
        }

        $diabetes = $this->clamp($diabetes);
        $nonDiabetes = $this->clamp($nonDiabetes);

        $total = $diabetes + $nonDiabetes;
        if ($total > 0) {
            $diabetes = $diabetes / $total;
            $nonDiabetes = $nonDiabetes / $total;
        }

        return [
            'diabetes' => $diabetes,
            'non_diabetes' => $nonDiabetes,
        ];
    }

    private function clamp(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }

    private function riskLevel(string $className, float $confidence): string
    {
        if ($className === 'diabetes') {
            if ($confidence >= 0.8) {
                return 'TINGGI';
            }
            if ($confidence >= 0.6) {
                return 'SEDANG-TINGGI';
            }

            return 'PERLU KONFIRMASI';
        }

        if ($confidence >= 0.8) {
            return 'RENDAH';
        }
        if ($confidence >= 0.6) {
            return 'SEDANG-RENDAH';
        }

        return 'PERLU KONFIRMASI';
    }

    private function riskFactors(string $className, float $confidence): array
    {
        $factors = [];

        if ($className === 'diabetes') {
            $factors[] = 'Pola warna lidah mengarah ke indikasi diabetes';
        }
        if ($confidence < 0.7) {
            $factors[] = 'Kepercayaan model belum tinggi, perlu verifikasi medis';
        }

        if (empty($factors)) {
            $factors[] = 'Tidak ada faktor visual dominan pada screening ini';
        }

        return $factors;
    }

    private function recommendations(string $className, float $confidence): array
    {
        if ($className === 'diabetes') {
            $items = [
                'Konsultasikan segera ke dokter untuk pemeriksaan lanjut (GDP/HbA1c).',
                'Kurangi gula tambahan dan karbohidrat olahan.',
                'Lakukan aktivitas fisik rutin minimal 150 menit per minggu.',
                'Pantau tekanan darah, berat badan, dan pola tidur.',
            ];
        } else {
            $items = [
                'Pertahankan pola makan sehat dan aktivitas fisik rutin.',
                'Lakukan screening berkala sesuai rekomendasi tenaga kesehatan.',
                'Batasi minuman manis dan jaga kualitas tidur.',
            ];
        }

        if ($confidence < 0.7) {
            array_unshift($items, 'Tingkat kepercayaan model masih sedang/rendah, hasil ini hanya screening awal.');
        }

        $items[] = 'Hasil AI bukan diagnosis final. Tetap konsultasikan dengan tenaga medis.';

        return $items;
    }
}
