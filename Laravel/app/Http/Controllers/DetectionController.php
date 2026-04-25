<?php

namespace App\Http\Controllers;

use App\Models\DetectionResult;
use App\Models\UserProfile;
use App\Services\DetectionAiExplanationService;
use App\Services\ImageDetectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class DetectionController extends Controller
{
    public function __construct(
        private readonly ImageDetectionService $detector,
        private readonly DetectionAiExplanationService $aiExplainer
    )
    {
    }

    public function index(): View
    {
        return view('detection.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:5120'],
        ]);

        $user = Auth::user();
        $file = $request->file('image');

        $folder = public_path('uploads/detections');
        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $filename = 'det_' . $user->id . '_' . now()->format('Ymd_His') . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $file->move($folder, $filename);
        $path = 'uploads/detections/' . $filename;
        $absolutePath = public_path($path);

        $uploadedHash = @hash_file('sha256', $absolutePath) ?: null;
        $previousResult = DetectionResult::query()
            ->where('user_id', $user->id)
            ->latest('detected_at')
            ->first();
        $isSameAsPreviousImage = false;
        $isNearIdenticalResultWithDifferentImage = false;
        if ($uploadedHash && $previousResult && is_string($previousResult->image_path)) {
            $previousPath = public_path($previousResult->image_path);
            if (is_file($previousPath)) {
                $previousHash = @hash_file('sha256', $previousPath) ?: null;
                if ($previousHash && hash_equals($uploadedHash, $previousHash)) {
                    $isSameAsPreviousImage = true;
                }
            }
        }

        try {
            $analysis = $this->detector->analyze($absolutePath);
            $aiExplanation = $this->aiExplainer->generate(
                absoluteImagePath: $absolutePath,
                analysis: $analysis,
                profileContext: $this->profileContext($user->profile)
            );

            Log::info('Deteksi model berhasil diproses.', [
                'user_id' => $user->id,
                'image_path' => $path,
                'image_sha256' => $uploadedHash,
                'is_same_as_previous_image' => $isSameAsPreviousImage,
                'class_name' => $analysis['class_name'] ?? null,
                'confidence' => $analysis['confidence'] ?? null,
                'all_probabilities' => $analysis['all_probabilities'] ?? null,
                'model_backend' => $analysis['model_backend'] ?? null,
                'inference_ms' => $analysis['inference_ms'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }

            Log::error('Deteksi model gagal dijalankan.', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);

            $message = 'Deteksi dari model gagal dijalankan. Periksa konfigurasi Python/TFLite di server.';
            if (config('app.debug')) {
                $message .= ' Detail: ' . $exception->getMessage();
            }

            return back()
                ->withErrors(['image' => $message])
                ->withInput();
        }

        $result = DetectionResult::create([
            'user_id' => $user->id,
            'class_name' => $analysis['class_name'],
            'confidence' => $analysis['confidence'],
            'image_path' => $path,
            'risk_level' => $analysis['risk_level'],
            'all_probabilities' => $analysis['all_probabilities'],
            'recommendations' => $analysis['recommendations'],
            'ai_explanation' => $aiExplanation['text'],
            'ai_provider' => $aiExplanation['provider'],
            'detected_at' => now(),
        ]);

        if ($user->profile) {
            $user->profile->update([
                'last_detection_result' => $analysis['class_name'] === 'diabetes'
                    ? 'Indikasi diabetes terdeteksi'
                    : 'Tidak ada indikasi diabetes',
                'risk_level' => $analysis['risk_level'],
                'risk_factors' => implode(', ', $analysis['risk_factors']),
                'last_detection_date' => now(),
            ]);
        }

        $statusMessage = 'Analisis berhasil dibuat.';
        if ($isSameAsPreviousImage) {
            $statusMessage .= ' Catatan: gambar ini identik dengan unggahan sebelumnya, jadi hasil bisa sangat mirip/sama.';
        }

        if (! $isSameAsPreviousImage && $previousResult) {
            $previousConfidence = (float) ($previousResult->confidence ?? 0);
            $currentConfidence = (float) ($analysis['confidence'] ?? 0);
            $sameClass = (string) $previousResult->class_name === (string) ($analysis['class_name'] ?? '');
            $confidenceGap = abs($currentConfidence - $previousConfidence);

            if ($sameClass && $confidenceGap <= 0.001) {
                $isNearIdenticalResultWithDifferentImage = true;
            }
        }

        if ($isNearIdenticalResultWithDifferentImage) {
            $statusMessage .= ' Catatan: file gambar berbeda, tetapi skor model sangat mirip dengan deteksi sebelumnya. Ini menandakan model saat ini kurang sensitif terhadap perbedaan gambar.';
        }

        if (! empty($analysis['model_backend'])) {
            $statusMessage .= ' Model aktif: ' . $analysis['model_backend'];
            if (isset($analysis['inference_ms']) && is_numeric($analysis['inference_ms'])) {
                $statusMessage .= ' (' . number_format((float) $analysis['inference_ms'], 1) . ' ms).';
            } else {
                $statusMessage .= '.';
            }
        }

        return redirect()->route('detection.result', $result)
            ->with('status', $statusMessage);
    }

    public function result(DetectionResult $result): View
    {
        abort_unless($result->user_id === Auth::id(), 403);

        return view('detection.result', [
            'result' => $result,
        ]);
    }

    private function profileContext(?UserProfile $profile): array
    {
        if (! $profile) {
            return [];
        }

        return array_filter([
            'age' => $profile->age,
            'gender' => $profile->gender,
            'weight' => $profile->weight,
            'height' => $profile->height,
            'blood_type' => $profile->blood_type,
            'medical_history' => $profile->medical_history,
            'current_medications' => $profile->current_medications,
            'allergies' => $profile->allergies,
            'family_diabetes_history' => $profile->family_diabetes_history,
            'last_detection_result' => $profile->last_detection_result,
            'risk_level' => $profile->risk_level,
        ], static fn ($value) => $value !== null && $value !== '' && $value !== []);
    }
}
