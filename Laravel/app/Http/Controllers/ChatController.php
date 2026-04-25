<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\DetectionResult;
use App\Models\UserProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ChatController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) Auth::id();
        $conversations = ChatConversation::query()
            ->where('user_id', $userId)
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->get();

        $activeConversation = null;
        $requestedConversationId = (int) $request->query('c', 0);
        if ($requestedConversationId > 0) {
            $activeConversation = $conversations->firstWhere('id', $requestedConversationId);
        }

        if (! $activeConversation && $conversations->isNotEmpty()) {
            $activeConversation = $conversations->first();
        }

        if (! $activeConversation) {
            $activeConversation = $this->createInitialConversation($userId);
            $conversations = ChatConversation::query()
                ->where('user_id', $userId)
                ->orderByDesc('last_message_at')
                ->orderByDesc('updated_at')
                ->get();
        }

        $messages = ChatMessage::query()
            ->where('user_id', $userId)
            ->where('conversation_id', $activeConversation->id)
            ->latest('sent_at')
            ->limit(120)
            ->get()
            ->reverse()
            ->values();

        return view('chat.index', [
            'messages' => $messages,
            'conversations' => $conversations,
            'activeConversation' => $activeConversation,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1200'],
            'conversation_id' => ['nullable', 'integer', 'exists:chat_conversations,id'],
        ]);

        $user = Auth::user();

        $conversation = $this->resolveConversationForUser(
            userId: (int) $user->id,
            requestedConversationId: isset($data['conversation_id']) ? (int) $data['conversation_id'] : null
        );

        $sentAt = now();
        $userMessageText = trim((string) $data['message']);

        $userMessage = ChatMessage::create([
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'message' => $userMessageText,
            'sent_at' => $sentAt,
        ]);

        $assistant = $this->generateAssistantReply($userMessageText, $conversation, null);

        $assistantSentAt = now();
        $assistantMessage = ChatMessage::create([
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'message' => $assistant,
            'sent_at' => $assistantSentAt,
        ]);

        $this->updateConversationMetadata($conversation, $assistantSentAt, $userMessageText);

        if ($request->expectsJson()) {
            return response()->json([
                'conversation' => [
                    'id' => $conversation->id,
                    'title' => $conversation->fresh()->title,
                ],
                'user' => [
                    'id' => $userMessage->id,
                    'role' => 'user',
                    'message' => $userMessage->message,
                    'sent_at' => $sentAt->format('H:i'),
                ],
                'assistant' => [
                    'id' => $assistantMessage->id,
                    'role' => 'assistant',
                    'message' => $assistantMessage->message,
                    'sent_at' => $assistantSentAt->format('H:i'),
                ],
            ]);
        }

        return redirect()->route('chat.index', ['c' => $conversation->id]);
    }

    public function createFromDetection(DetectionResult $result): RedirectResponse
    {
        if ((int) $result->user_id !== (int) Auth::id()) {
            abort(403);
        }

        $title = 'Konsultasi hasil ' . ($result->detected_at?->format('d M H:i') ?? now()->format('d M H:i'));
        $conversation = ChatConversation::create([
            'user_id' => Auth::id(),
            'title' => $title,
            'last_message_at' => now(),
        ]);

        $seedPrompt = $this->buildDetectionSeedPrompt($result);
        $userSentAt = now();

        ChatMessage::create([
            'user_id' => Auth::id(),
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'message' => $seedPrompt,
            'sent_at' => $userSentAt,
        ]);

        $assistantReply = $this->generateAssistantReply($seedPrompt, $conversation, $result);
        $assistantSentAt = now();

        ChatMessage::create([
            'user_id' => Auth::id(),
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'message' => $assistantReply,
            'sent_at' => $assistantSentAt,
        ]);

        $conversation->forceFill([
            'last_message_at' => $assistantSentAt,
        ])->save();

        return redirect()
            ->route('chat.index', ['c' => $conversation->id])
            ->with('status', 'Chat baru dari hasil deteksi berhasil dibuat.');
    }

    public function createConversation(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
        ]);

        $title = trim((string) ($data['title'] ?? ''));
        $conversation = ChatConversation::create([
            'user_id' => Auth::id(),
            'title' => $title !== '' ? $title : 'Chat baru',
            'last_message_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'conversation' => [
                    'id' => $conversation->id,
                    'title' => $conversation->title,
                    'last_message_at' => optional($conversation->last_message_at)->format('Y-m-d H:i:s'),
                ],
            ], 201);
        }

        return redirect()->route('chat.index', ['c' => $conversation->id]);
    }

    public function destroyConversation(Request $request, ChatConversation $conversation): RedirectResponse|JsonResponse
    {
        if ((int) $conversation->user_id !== (int) Auth::id()) {
            abort(403);
        }

        $nextConversationId = ChatConversation::query()
            ->where('user_id', Auth::id())
            ->where('id', '!=', $conversation->id)
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->value('id');

        $conversation->messages()->delete();
        $conversation->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'next_conversation_id' => $nextConversationId,
            ]);
        }

        if ($nextConversationId) {
            return redirect()->route('chat.index', ['c' => $nextConversationId])->with('status', 'Chat dihapus.');
        }

        return redirect()->route('chat.index')->with('status', 'Chat dihapus.');
    }

    public function clear(Request $request): RedirectResponse|JsonResponse
    {
        ChatConversation::query()->where('user_id', Auth::id())->each(function (ChatConversation $conversation): void {
            $conversation->messages()->delete();
        });
        ChatConversation::query()->where('user_id', Auth::id())->delete();
        ChatMessage::query()->where('user_id', Auth::id())->whereNull('conversation_id')->delete();

        $newConversation = $this->createInitialConversation((int) Auth::id());

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'ok',
                'message' => 'Riwayat chat dibersihkan.',
                'conversation_id' => $newConversation->id,
            ]);
        }

        return redirect()->route('chat.index', ['c' => $newConversation->id])->with('status', 'Riwayat chat dibersihkan.');
    }

    private function generateAssistantReply(string $message, ChatConversation $conversation, ?DetectionResult $selectedDetection): string
    {
        $user = Auth::user()->loadMissing('profile');
        $includeDetectionContext = $selectedDetection !== null || $this->isDetectionRelatedMessage($message);

        $latestDetection = $selectedDetection;
        if (! $latestDetection && $includeDetectionContext) {
            $latestDetection = DetectionResult::query()
                ->where('user_id', Auth::id())
                ->latest('detected_at')
                ->first();
        }

        $conversationContext = $this->buildConversationContext($conversation, $includeDetectionContext);

        $apiKey = (string) config('services.gemini.api_key', '');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/'), '/');
        $models = $this->resolveGeminiModels();
        if ($apiKey !== '') {
            $prompt = $this->buildDrAiPrompt(
                userMessage: $message,
                profile: $user->profile,
                latestDetection: $latestDetection,
                conversationContext: $conversationContext,
                includeDetectionContext: $includeDetectionContext
            );

            $geminiReply = $this->requestGeminiReply($prompt, $apiKey, $baseUrl, $models);
            if ($geminiReply !== null) {
                return $geminiReply;
            }
        }

        $lower = mb_strtolower($message);
        if (str_contains($lower, 'gejala') || str_contains($lower, 'ciri') || str_contains($lower, 'tanda')) {
            return 'Gejala umum diabetes bisa meliputi sering haus, sering buang air kecil, cepat lapar, dan mudah lelah. Untuk kepastian, lakukan pemeriksaan gula darah di fasilitas kesehatan.';
        }
        if (str_contains($lower, 'makan') || str_contains($lower, 'diet')) {
            return 'Fokus pada pola makan seimbang: kurangi gula tambahan, pilih karbohidrat kompleks, perbanyak sayur, dan atur porsi. Konsultasikan menu personal dengan dokter atau ahli gizi.';
        }

        return 'Terima kasih. Saya siap membantu menjelaskan hasil deteksi dan langkah pencegahan diabetes. Jika Anda punya hasil terbaru, kirim pertanyaan spesifik agar saya bisa bantu lebih tepat.';
    }

    private function resolveGeminiModels(): array
    {
        $primaryModel = trim((string) config('services.gemini.model', 'gemini-2.5-flash'));
        $fallbackRaw = (string) config('services.gemini.fallback_models', '');
        $fallbackModels = array_filter(array_map(static fn ($item) => trim($item), explode(',', $fallbackRaw)), static fn ($item) => $item !== '');

        $allModels = array_values(array_unique(array_filter(array_merge([$primaryModel], $fallbackModels), static fn ($item) => $item !== '')));

        return $allModels !== [] ? $allModels : ['gemini-2.5-flash'];
    }

    private function requestGeminiReply(string $prompt, string $apiKey, string $baseUrl, array $models): ?string
    {
        $maxAttemptsPerModel = 2;

        foreach ($models as $model) {
            $modelName = trim((string) $model);
            if ($modelName === '') {
                continue;
            }

            for ($attempt = 1; $attempt <= $maxAttemptsPerModel; $attempt++) {
                try {
                    $response = Http::timeout(20)
                        ->withQueryParameters(['key' => $apiKey])
                        ->post($baseUrl . '/v1beta/models/' . $modelName . ':generateContent', [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $prompt],
                                    ],
                                ],
                            ],
                        ]);

                    if ($response->ok()) {
                        $text = $this->extractGeminiText((array) $response->json());
                        if ($text !== null) {
                            return $text;
                        }

                        Log::warning('Gemini chat response kosong meski HTTP OK.', [
                            'model' => $modelName,
                            'attempt' => $attempt,
                            'has_prompt_feedback' => data_get($response->json(), 'promptFeedback') !== null,
                        ]);
                    } else {
                        $status = $response->status();
                        Log::warning('Gemini chat request tidak OK.', [
                            'model' => $modelName,
                            'attempt' => $attempt,
                            'status' => $status,
                            'body' => Str::limit((string) $response->body(), 800, '...'),
                        ]);

                        $isRetriableStatus = in_array($status, [429, 500, 502, 503, 504], true);
                        if (! $isRetriableStatus) {
                            break;
                        }
                    }
                } catch (\Throwable $exception) {
                    Log::warning('Gemini chat request exception.', [
                        'model' => $modelName,
                        'attempt' => $attempt,
                        'error' => $exception->getMessage(),
                    ]);

                    $lowerError = mb_strtolower($exception->getMessage());
                    if (str_contains($lowerError, 'ssl certificate') || str_contains($lowerError, 'certificate')) {
                        return 'Koneksi AI eksternal sedang bermasalah pada sertifikat SSL di server ini. Untuk sementara saya bantu dengan mode lokal. Gejala umum diabetes meliputi sering haus, sering buang air kecil, cepat lapar, mudah lelah, luka lama sembuh, dan penglihatan kabur. Untuk kepastian, lakukan cek gula darah atau HbA1c di fasilitas kesehatan.';
                    }
                }

                if ($attempt < $maxAttemptsPerModel) {
                    usleep(250000);
                }
            }
        }

        Log::warning('Semua model Gemini gagal untuk chat, menggunakan fallback lokal.', [
            'models' => $models,
        ]);

        return null;
    }

    private function extractGeminiText(array $payload): ?string
    {
        $parts = data_get($payload, 'candidates.0.content.parts', []);
        if (is_array($parts) && $parts !== []) {
            $segments = [];
            foreach ($parts as $part) {
                $text = is_array($part) ? ($part['text'] ?? null) : null;
                if (is_string($text) && trim($text) !== '') {
                    $segments[] = trim($text);
                }
            }

            if ($segments !== []) {
                return trim(implode("\n", $segments));
            }
        }

        $singleText = data_get($payload, 'candidates.0.content.parts.0.text');

        return (is_string($singleText) && trim($singleText) !== '') ? trim($singleText) : null;
    }

    private function buildDrAiPrompt(
        string $userMessage,
        ?UserProfile $profile,
        ?DetectionResult $latestDetection,
        string $conversationContext,
        bool $includeDetectionContext
    ): string
    {
        $freshIdentityLines = $this->extractFreshIdentityContext($userMessage);

        $lines = [
            'Anda adalah DrAI, asisten konsultasi diabetes untuk aplikasi DeteksiDiabetes.',
            'Jawaban wajib: aman, empatik, ringkas, bukan diagnosis pasti, maksimal 220 kata.',
            'Gunakan bahasa Indonesia sederhana namun profesional.',
            'Format jawaban: 1) Jawaban inti, 2) Konteks medis singkat, 3) Langkah praktis, 4) Disclaimer konsultasi dokter.',
            'Prioritas utama adalah maksud pertanyaan terbaru pengguna.',
            'Jika ada konflik data antara pesan terbaru pengguna dengan profil/riwayat lama, ikuti data terbaru dari pesan pengguna.',
        ];

        if (! $includeDetectionContext) {
            $lines[] = 'Jangan sebut hasil deteksi, confidence, probabilitas, atau risk level kecuali pengguna secara eksplisit menanyakannya.';
        }

        if ($freshIdentityLines !== []) {
            $lines[] = 'Data terbaru dari pesan pengguna saat ini (prioritas):';
            foreach ($freshIdentityLines as $identityLine) {
                $lines[] = '- ' . $identityLine;
            }
        }

        if (trim($conversationContext) !== '') {
            $lines[] = 'Konteks percakapan sebelumnya (ringkas):';
            $lines[] = $conversationContext;
        }

        if ($profile) {
            $lines[] = 'Konteks profil pengguna:';
            $lines[] = '- Nama: ' . ($profile->user?->name ?? '-');
            $lines[] = '- Usia: ' . ($profile->age ?? '-');
            $lines[] = '- Gender: ' . ($profile->gender ?? '-');
            $lines[] = '- Berat/Tinggi: ' . ($profile->weight ?? '-') . 'kg / ' . ($profile->height ?? '-') . 'cm';
            $lines[] = '- Golongan darah: ' . ($profile->blood_type ?? '-');
            $lines[] = '- Riwayat diabetes keluarga: ' . ($profile->family_diabetes_history ?? '-');
            $lines[] = '- Riwayat medis: ' . $this->implodeProfileList($profile->medical_history);
            $lines[] = '- Obat saat ini: ' . $this->implodeProfileList($profile->current_medications);
            $lines[] = '- Alergi: ' . $this->implodeProfileList($profile->allergies);
        } else {
            $lines[] = 'Konteks profil pengguna: belum lengkap. Berikan saran umum dan ajak lengkapi profil.';
        }

        if ($includeDetectionContext && $latestDetection) {
            $lines[] = 'Konteks deteksi terbaru:';
            $lines[] = '- Status: ' . ($latestDetection->class_name === 'diabetes' ? 'Indikasi diabetes' : 'Non-diabetes');
            $lines[] = '- Confidence: ' . number_format($latestDetection->confidence * 100, 1) . '%';
            $lines[] = '- Risk level: ' . $latestDetection->risk_level;
            $lines[] = '- Probabilitas diabetes: ' . number_format(((float) data_get($latestDetection->all_probabilities, 'diabetes', 0)) * 100, 1) . '%';
            $lines[] = '- Probabilitas non-diabetes: ' . number_format(((float) data_get($latestDetection->all_probabilities, 'non_diabetes', 0)) * 100, 1) . '%';
            if (is_string($latestDetection->ai_explanation) && trim($latestDetection->ai_explanation) !== '') {
                $lines[] = '- Ringkasan AI sebelumnya: ' . trim($latestDetection->ai_explanation);
            }
        } elseif ($includeDetectionContext) {
            $lines[] = 'Konteks deteksi terbaru: belum ada. Arahkan pengguna untuk melakukan deteksi terlebih dahulu jika relevan.';
        }

        $lines[] = 'Safety rules:';
        $lines[] = '- Jangan memberi dosis obat spesifik.';
        $lines[] = '- Jangan memberi diagnosis final.';
        $lines[] = '- Jika risiko tinggi, minta pengguna segera konsultasi dokter dan tes gula darah/HbA1c.';
        $lines[] = 'Pertanyaan pengguna: ' . $userMessage;

        return implode("\n", $lines);
    }

    private function implodeProfileList(mixed $value): string
    {
        if (! is_array($value) || $value === []) {
            return '-';
        }

        return implode(', ', array_filter($value, static fn ($item) => is_scalar($item) && trim((string) $item) !== ''));
    }

    private function createInitialConversation(int $userId): ChatConversation
    {
        return ChatConversation::create([
            'user_id' => $userId,
            'title' => 'Chat baru',
            'last_message_at' => now(),
        ]);
    }

    private function resolveConversationForUser(int $userId, ?int $requestedConversationId): ChatConversation
    {
        if ($requestedConversationId) {
            $conversation = ChatConversation::query()
                ->where('id', $requestedConversationId)
                ->where('user_id', $userId)
                ->first();

            if (! $conversation) {
                abort(403);
            }

            return $conversation;
        }

        $latestConversation = ChatConversation::query()
            ->where('user_id', $userId)
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->first();

        return $latestConversation ?? $this->createInitialConversation($userId);
    }

    private function updateConversationMetadata(ChatConversation $conversation, \Carbon\CarbonInterface $lastMessageAt, string $userMessage): void
    {
        $shouldRename = mb_strtolower(trim($conversation->title)) === 'chat baru';
        $nextTitle = $conversation->title;

        if ($shouldRename) {
            $nextTitle = Str::limit(Str::squish($userMessage), 56, '...');
            if ($nextTitle === '') {
                $nextTitle = 'Chat baru';
            }
        }

        $conversation->forceFill([
            'title' => $nextTitle,
            'last_message_at' => $lastMessageAt,
        ])->save();
    }

    private function buildConversationContext(ChatConversation $conversation, bool $includeDetectionContext = true): string
    {
        $history = ChatMessage::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('sent_at')
            ->limit(8)
            ->get()
            ->reverse()
            ->values();

        if ($history->isEmpty()) {
            return '';
        }

        $lines = [];
        foreach ($history as $entry) {
            $speaker = $entry->role === 'user' ? 'Pengguna' : 'DrAI';
            $text = Str::limit(Str::squish((string) $entry->message), 180, '...');
            if (! $includeDetectionContext && $this->isDetectionRelatedMessage($text)) {
                continue;
            }
            if ($text !== '') {
                $lines[] = '- ' . $speaker . ': ' . $text;
            }
        }

        return implode("\n", $lines);
    }

    private function extractFreshIdentityContext(string $message): array
    {
        $lines = [];

        if (preg_match('/\b(?:umur|usia)\s*[:=]?\s*(\d{1,3})\b/iu', $message, $ageMatch) === 1) {
            $lines[] = 'Usia yang disebut pengguna: ' . $ageMatch[1] . ' tahun';
        }

        if (preg_match('/\bnama(?:\s+saya)?\s*[:=]?\s*([a-z][a-z\s\-]{1,40})/iu', $message, $nameMatch) === 1) {
            $rawName = trim($nameMatch[1]);
            $stopWords = ['umur', 'usia', 'bagaimana', 'tolong', 'dan', 'yang', 'saya', 'karena'];
            $nameTokens = preg_split('/\s+/u', $rawName) ?: [];
            $cleanTokens = [];

            foreach ($nameTokens as $token) {
                $normalizedToken = mb_strtolower(trim($token));
                if ($normalizedToken === '' || in_array($normalizedToken, $stopWords, true)) {
                    break;
                }

                $cleanTokens[] = $token;
            }

            $name = Str::title(trim(implode(' ', $cleanTokens)));
            if ($name !== '') {
                $lines[] = 'Nama yang disebut pengguna: ' . $name;
            }
        }

        return $lines;
    }

    private function isDetectionRelatedMessage(string $message): bool
    {
        $normalized = mb_strtolower(Str::squish($message));
        if ($normalized === '') {
            return false;
        }

        $keywords = [
            'hasil deteksi',
            'deteksi',
            'confidence',
            'probabilitas',
            'risk level',
            'risiko',
            'non-diabetes',
            'diabetes terdeteksi',
            'status:',
            'model tflite',
            'scan lidah',
            'foto lidah',
            'hasil scan',
        ];

        foreach ($keywords as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function buildDetectionSeedPrompt(DetectionResult $result): string
    {
        $status = $result->class_name === 'diabetes' ? 'Indikasi diabetes terdeteksi' : 'Tidak ada indikasi diabetes';
        $diabetesProb = number_format(((float) data_get($result->all_probabilities, 'diabetes', 0)) * 100, 1);
        $nonDiabetesProb = number_format(((float) data_get($result->all_probabilities, 'non_diabetes', 0)) * 100, 1);
        $recommendations = collect($result->recommendations ?? [])
            ->filter(fn ($item) => is_scalar($item) && trim((string) $item) !== '')
            ->map(fn ($item) => '- ' . trim((string) $item))
            ->implode("\n");

        if ($recommendations === '') {
            $recommendations = '- Belum ada rekomendasi tambahan.';
        }

        return implode("\n", [
            'Saya ingin konsultasi hasil deteksi saya berikut ini.',
            'Status: ' . $status,
            'Confidence: ' . number_format($result->confidence * 100, 1) . '%',
            'Risk level: ' . $result->risk_level,
            'Probabilitas diabetes: ' . $diabetesProb . '%',
            'Probabilitas non-diabetes: ' . $nonDiabetesProb . '%',
            'Waktu deteksi: ' . ($result->detected_at?->format('d M Y H:i') ?? '-'),
            'Rekomendasi awal:',
            $recommendations,
            'Tolong jelaskan arti hasil ini, prioritas tindakan saya, dan langkah harian yang praktis.',
        ]);
    }
}
