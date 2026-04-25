<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DetectionAiExplanationService
{
    public function generate(string $absoluteImagePath, array $analysis, array $profileContext = []): array
    {
        $apiKey = (string) config('services.gemini.api_key', '');
        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');

        if ($apiKey !== '') {
            $text = $this->fromGemini($apiKey, $absoluteImagePath, $analysis, $profileContext);
            if ($text !== null && trim($text) !== '') {
                return [
                    'text' => trim($text),
                    'provider' => $model,
                ];
            }
        }

        return [
            'text' => $this->fallbackSummary($analysis),
            'provider' => 'local-fallback',
        ];
    }

    private function fromGemini(string $apiKey, string $absoluteImagePath, array $analysis, array $profileContext): ?string
    {
        $bytes = @file_get_contents($absoluteImagePath);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $mimeType = $this->detectMimeType($absoluteImagePath);
        $prompt = $this->buildPrompt($analysis, $profileContext);
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/'), '/');
        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');

        try {
            $response = Http::timeout(45)
                ->retry(1, 300)
                ->post($baseUrl . '/v1beta/models/' . $model . ':generateContent?key=' . $apiKey, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                                [
                                    'inline_data' => [
                                        'mime_type' => $mimeType,
                                        'data' => base64_encode($bytes),
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'maxOutputTokens' => 500,
                    ],
                ]);

            if (! $response->ok()) {
                Log::warning('Gemini request failed for detection explanation.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
            return is_string($text) ? $text : null;
        } catch (\Throwable $exception) {
            Log::warning('Gemini exception for detection explanation.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function detectMimeType(string $path): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $path) : false;

        if ($finfo) {
            finfo_close($finfo);
        }

        return is_string($mime) && $mime !== '' ? $mime : 'image/jpeg';
    }

    private function buildPrompt(array $analysis, array $profileContext): string
    {
        $classText = $analysis['class_name'] === 'diabetes'
            ? 'Indikasi diabetes terdeteksi'
            : 'Tidak ada indikasi diabetes';

        $contextLines = [
            'Ringkasan hasil screening sistem:',
            '- Status: ' . $classText,
            '- Confidence: ' . number_format(((float) ($analysis['confidence'] ?? 0)) * 100, 1) . '%',
            '- Risk level: ' . ($analysis['risk_level'] ?? '-'),
            '- Probabilitas diabetes: ' . number_format(((float) data_get($analysis, 'all_probabilities.diabetes', 0)) * 100, 1) . '%',
            '- Probabilitas non-diabetes: ' . number_format(((float) data_get($analysis, 'all_probabilities.non_diabetes', 0)) * 100, 1) . '%',
        ];

        if (! empty($profileContext)) {
            $contextLines[] = 'Konteks profil pengguna (jika ada):';
            foreach ($profileContext as $key => $value) {
                if (is_array($value)) {
                    $value = implode(', ', array_filter($value, static fn ($item) => is_scalar($item)));
                }

                if (is_scalar($value) && (string) $value !== '') {
                    $contextLines[] = '- ' . $key . ': ' . $value;
                }
            }
        }

        $contextLines[] = 'Instruksi jawaban:';
        $contextLines[] = '1) Beri penjelasan singkat hasil dari gambar ini dengan bahasa Indonesia yang mudah dipahami.';
        $contextLines[] = '2) Jelaskan alasan kemungkinan visual yang relevan tanpa klaim diagnosis pasti.';
        $contextLines[] = '3) Berikan 3 langkah tindakan praktis yang aman.';
        $contextLines[] = '4) Tambahkan disclaimer bahwa ini bukan diagnosis final dan perlu verifikasi medis.';
        $contextLines[] = 'Batas jawaban maksimal 180 kata.';

        return implode("\n", $contextLines);
    }

    private function fallbackSummary(array $analysis): string
    {
        $status = ($analysis['class_name'] ?? 'non_diabetes') === 'diabetes'
            ? 'indikasi diabetes terdeteksi'
            : 'tidak ada indikasi diabetes yang dominan';

        $confidence = number_format(((float) ($analysis['confidence'] ?? 0)) * 100, 1);
        $risk = (string) ($analysis['risk_level'] ?? 'PERLU KONFIRMASI');

        return "Ringkasan AI: Berdasarkan analisis gambar, sistem mendeteksi {$status} dengan tingkat kepercayaan {$confidence}% dan level risiko {$risk}. "
            . 'Hasil ini digunakan sebagai screening awal, bukan diagnosis final. '
            . 'Disarankan melakukan pemeriksaan gula darah lanjutan, menjaga pola makan seimbang, serta berkonsultasi dengan tenaga medis untuk evaluasi klinis yang lebih akurat.';
    }
}
