<?php $__env->startSection('content'); ?>
<div class="card education-article-card">
    <?php
        $rawContent = trim((string) ($article['content'] ?? ''));
        $contentBlocks = preg_split('/\R{2,}/u', $rawContent) ?: [];
        $contentBlocks = array_values(array_filter(array_map(static fn ($block) => trim((string) $block), $contentBlocks), static fn ($block) => $block !== ''));
        $coverImage = trim((string) ($article['image_url'] ?? ''));
    ?>

    <a class="btn btn-secondary education-back-btn" href="<?php echo e(route('education.index')); ?>">Kembali ke Edukasi</a>
    <div><span class="badge badge-success"><?php echo e($article['category']); ?></span></div>
    <h1 class="title education-title"><?php echo e($article['title']); ?></h1>

    <div class="education-meta-row">
        <?php if(!empty($article['source'])): ?>
            <span class="badge badge-success">Sumber: <?php echo e($article['source']); ?></span>
        <?php endif; ?>
        <?php if(!empty($article['published_at'])): ?>
            <span class="badge badge-warning"><?php echo e(\Carbon\Carbon::parse($article['published_at'])->format('d M Y H:i')); ?></span>
        <?php endif; ?>
        <?php if(!empty($article['is_offline'])): ?>
            <span class="badge badge-warning">Konten Offline</span>
        <?php endif; ?>
    </div>

    <?php if($coverImage !== ''): ?>
        <figure class="article-cover">
            <img src="<?php echo e($coverImage); ?>" alt="Gambar artikel <?php echo e($article['title']); ?>" loading="lazy" referrerpolicy="no-referrer" />
        </figure>
    <?php endif; ?>

    <div class="article-content">
        <?php $__empty_1 = true; $__currentLoopData = $contentBlocks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $block): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <?php
                $lines = preg_split('/\R/u', $block) ?: [];
                $isList = count($lines) >= 2;

                if ($isList) {
                    foreach ($lines as $line) {
                        if (!preg_match('/^(?:\-|\*|•|\d+[\.|\)])\s+/u', trim((string) $line))) {
                            $isList = false;
                            break;
                        }
                    }
                }
            ?>

            <?php if($isList): ?>
                <ul class="article-list">
                    <?php $__currentLoopData = $lines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $line): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li><?php echo e(preg_replace('/^(?:\-|\*|•|\d+[\.|\)])\s+/u', '', trim((string) $line))); ?></li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ul>
            <?php else: ?>
                <p class="article-body"><?php echo e($block); ?></p>
            <?php endif; ?>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <p class="article-body">Konten artikel belum tersedia.</p>
        <?php endif; ?>
    </div>

    <?php if(!empty($article['url'])): ?>
        <div class="cta-row">
            <a class="btn btn-primary" href="<?php echo e($article['url']); ?>" target="_blank" rel="noopener noreferrer">Buka Artikel Asli</a>
        </div>
    <?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Artikel'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/education/show.blade.php ENDPATH**/ ?>