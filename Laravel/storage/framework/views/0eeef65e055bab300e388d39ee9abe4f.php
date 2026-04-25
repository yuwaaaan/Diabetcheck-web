<?php $__env->startSection('content'); ?>
<div class="chatgpt-shell">
    <aside class="chatgpt-side card">
        <div class="chatgpt-side-head">
            <div class="chatgpt-side-logo">Dr</div>
            <div>
                <h1>DrAI Assistant</h1>
                <p>AI bisa melakukan kesalahan</p>
            </div>
        </div>

        <div class="chatgpt-side-actions">
            <form method="POST" action="<?php echo e(route('chat.conversations.store')); ?>">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn btn-primary chatgpt-new-chat">+ New Chat</button>
            </form>
        </div>

        <div class="chatgpt-list-title">Riwayat Percakapan</div>

        <div class="chat-conversation-list" id="conversationList">
            <?php $__empty_1 = true; $__currentLoopData = $conversations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $conversation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="chat-conversation-item <?php echo e($activeConversation->id === $conversation->id ? 'is-active' : ''); ?>" data-conversation-item="<?php echo e($conversation->id); ?>">
                    <a class="chat-conversation-link" href="<?php echo e(route('chat.index', ['c' => $conversation->id])); ?>">
                        <div class="chat-conversation-title"><?php echo e($conversation->title); ?></div>
                        <div class="chat-conversation-time">
                            <?php echo e($conversation->last_message_at?->format('d M H:i') ?? $conversation->updated_at?->format('d M H:i')); ?>

                        </div>
                    </a>
                    <form method="POST" action="<?php echo e(route('chat.conversations.destroy', $conversation)); ?>" class="chat-conversation-delete" onsubmit="return confirm('Hapus chat ini?');">
                        <?php echo csrf_field(); ?>
                        <?php echo method_field('DELETE'); ?>
                        <button type="submit" class="btn btn-secondary chat-delete-btn" title="Hapus chat">Hapus</button>
                    </form>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p class="chat-empty-text">Belum ada percakapan.</p>
            <?php endif; ?>
        </div>

        <div class="chatgpt-side-footer">
            <form method="POST" action="<?php echo e(route('chat.clear')); ?>">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn btn-danger chatgpt-clear-chat" onclick="return confirm('Hapus semua chat?');">Hapus Semua Chat</button>
            </form>
        </div>
    </aside>

    <section class="chatgpt-main card">
        <header class="chatgpt-topbar">
            <div>
                <h2 id="activeConversationTitle"><?php echo e($activeConversation->title); ?></h2>
                <p>Respons menyesuaikan konteks profil, hasil deteksi, dan riwayat percakapan aktif.</p>
            </div>
            <div class="chatgpt-top-meta">
                <span class="badge badge-success">Percakapan Aktif</span>
                <span class="badge badge-warning">Asisten: DrAI</span>
            </div>
        </header>

        <div id="chatThread" class="chatgpt-thread" aria-live="polite">
            <?php $__empty_1 = true; $__currentLoopData = $messages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $message): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <article class="chat-row <?php echo e($message->role === 'user' ? 'chat-row-user' : 'chat-row-ai'); ?>">
                    <div class="chat-avatar <?php echo e($message->role === 'user' ? 'chat-avatar-user' : 'chat-avatar-ai'); ?>"><?php echo e($message->role === 'user' ? 'U' : 'Dr'); ?></div>
                    <div class="chat-bubble <?php echo e($message->role === 'user' ? 'chat-bubble-user' : 'chat-bubble-ai'); ?>">
                        <div class="chat-text"><?php echo nl2br(e($message->message)); ?></div>
                        <div class="chat-time"><?php echo e($message->sent_at?->format('H:i')); ?></div>
                    </div>
                </article>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <article class="chat-row chat-row-ai">
                    <div class="chat-avatar chat-avatar-ai">Dr</div>
                    <div class="chat-bubble chat-bubble-ai">
                        <div class="chat-text">Halo, saya DrAI. Tanyakan apa saja tentang diabetes, pola makan, olahraga, atau hasil deteksi Anda.</div>
                        <div class="chat-time">sekarang</div>
                    </div>
                </article>
            <?php endif; ?>
        </div>

        <div class="chatgpt-composer-wrap">
            <form method="POST" action="<?php echo e(route('chat.store')); ?>" id="chatComposer" class="chatgpt-composer">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="conversation_id" id="conversationId" value="<?php echo e($activeConversation->id); ?>">
                <textarea id="message" name="message" class="input chatgpt-input" rows="1" maxlength="1200" placeholder="Ketik pertanyaan Anda ke DrAI..."></textarea>
                <button type="submit" class="btn btn-primary" id="chatSubmitButton">Kirim</button>
            </form>
            <p class="chatgpt-composer-note">DrAI dapat melakukan kesalahan. Tetap konsultasikan kondisi kesehatan Anda ke tenaga medis.</p>
        </div>
    </section>
</div>

<script>
(() => {
    const composer = document.getElementById('chatComposer');
    const thread = document.getElementById('chatThread');
    const messageInput = document.getElementById('message');
    const submitButton = document.getElementById('chatSubmitButton');
    const conversationIdInput = document.getElementById('conversationId');
    const activeConversationTitle = document.getElementById('activeConversationTitle');

    if (!composer || !thread || !messageInput || !submitButton || !conversationIdInput) {
        return;
    }

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const nl2br = (value) => escapeHtml(value).replace(/\n/g, '<br>');

    const scrollToBottom = () => {
        thread.scrollTop = thread.scrollHeight;
    };

    const autoResize = () => {
        messageInput.style.height = 'auto';
        messageInput.style.height = `${Math.min(messageInput.scrollHeight, 160)}px`;
    };

    const createRow = ({ role, message, sentAt, isTyping = false }) => {
        const row = document.createElement('article');
        row.className = `chat-row ${role === 'user' ? 'chat-row-user' : 'chat-row-ai'}`;

        const avatar = role === 'user' ? 'U' : 'Dr';
        row.innerHTML = `
            <div class="chat-avatar ${role === 'user' ? 'chat-avatar-user' : 'chat-avatar-ai'}">${avatar}</div>
            <div class="chat-bubble ${role === 'user' ? 'chat-bubble-user' : 'chat-bubble-ai'} ${isTyping ? 'chat-bubble-typing' : ''}">
                <div class="chat-text">${isTyping ? '<span class="typing-dot"></span><span class="typing-dot"></span><span class="typing-dot"></span>' : nl2br(message)}</div>
                <div class="chat-time">${escapeHtml(sentAt || 'sekarang')}</div>
            </div>
        `;

        return row;
    };

    const submitWithAjax = async (formData) => {
        const response = await fetch(composer.action, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: formData,
        });

        const data = await response.json();
        if (!response.ok || !data.assistant) {
            throw new Error(data.message || 'Gagal memproses chat. Coba lagi.');
        }

        return data;
    };

    const syncConversationMeta = (conversation) => {
        if (!conversation || !conversation.id) {
            return;
        }

        conversationIdInput.value = conversation.id;

        if (activeConversationTitle && conversation.title) {
            activeConversationTitle.textContent = conversation.title;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('c', String(conversation.id));
        window.history.replaceState({}, '', url.toString());

        const activeItem = document.querySelector(`[data-conversation-item="${conversation.id}"]`);
        if (activeItem) {
            document.querySelectorAll('.chat-conversation-item').forEach((item) => item.classList.remove('is-active'));
            activeItem.classList.add('is-active');

            const titleEl = activeItem.querySelector('.chat-conversation-title');
            if (titleEl && conversation.title) {
                titleEl.textContent = conversation.title;
            }
        }
    };

    composer.addEventListener('submit', async (event) => {
        event.preventDefault();

        const message = messageInput.value.trim();
        if (!message) {
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'Mengirim...';

        const userRow = createRow({ role: 'user', message, sentAt: 'sekarang' });
        thread.appendChild(userRow);

        const typingRow = createRow({ role: 'assistant', message: '', sentAt: 'mengetik...', isTyping: true });
        thread.appendChild(typingRow);

        messageInput.value = '';
        autoResize();
        scrollToBottom();

        try {
            const formData = new FormData(composer);
            formData.set('message', message);
            formData.set('conversation_id', conversationIdInput.value);

            const data = await submitWithAjax(formData);
            typingRow.remove();
            syncConversationMeta(data.conversation || null);

            const assistantRow = createRow({
                role: 'assistant',
                message: data.assistant.message,
                sentAt: data.assistant.sent_at || 'sekarang',
            });
            thread.appendChild(assistantRow);
        } catch (error) {
            typingRow.remove();
            const errorRow = createRow({
                role: 'assistant',
                message: error.message || 'Terjadi kesalahan saat memproses chat.',
                sentAt: 'gagal',
            });
            thread.appendChild(errorRow);
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = 'Kirim';
            messageInput.focus();
            scrollToBottom();
        }
    });

    messageInput.addEventListener('input', autoResize);
    messageInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            composer.requestSubmit();
        }
    });

    autoResize();
    scrollToBottom();
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Chat AI'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/chat/index.blade.php ENDPATH**/ ?>