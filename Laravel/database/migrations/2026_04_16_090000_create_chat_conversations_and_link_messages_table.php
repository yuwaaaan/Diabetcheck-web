<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('conversation_id')
                ->nullable()
                ->after('user_id')
                ->constrained('chat_conversations')
                ->cascadeOnDelete();
            $table->index(['conversation_id', 'sent_at']);
        });

        $this->backfillConversations();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
        });

        Schema::dropIfExists('chat_conversations');
    }

    private function backfillConversations(): void
    {
        $userIds = DB::table('chat_messages')
            ->select('user_id')
            ->distinct()
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            $firstMessage = DB::table('chat_messages')
                ->where('user_id', $userId)
                ->whereNull('conversation_id')
                ->orderBy('sent_at')
                ->first(['message', 'sent_at']);

            if (! $firstMessage) {
                continue;
            }

            $firstText = trim((string) ($firstMessage->message ?? ''));
            $title = $firstText !== '' ? Str::limit($firstText, 54, '...') : 'Chat lama';

            $conversationId = DB::table('chat_conversations')->insertGetId([
                'user_id' => $userId,
                'title' => $title,
                'last_message_at' => $firstMessage->sent_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('chat_messages')
                ->where('user_id', $userId)
                ->whereNull('conversation_id')
                ->update(['conversation_id' => $conversationId]);

            $latestMessageAt = DB::table('chat_messages')
                ->where('conversation_id', $conversationId)
                ->max('sent_at');

            DB::table('chat_conversations')
                ->where('id', $conversationId)
                ->update([
                    'last_message_at' => $latestMessageAt,
                    'updated_at' => now(),
                ]);
        }
    }
};
