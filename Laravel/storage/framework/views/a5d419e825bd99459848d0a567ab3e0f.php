<?php $__env->startSection('content'); ?>
<div class="card education-head-card">
    <h1 class="title">Edukasi Diabetes</h1>
    <p class="subtitle">Artikel diambil dari API dengan fallback offline agar tetap tersedia saat jaringan bermasalah.</p>
    <div class="education-head-actions">
        <span class="badge badge-success"><?php echo e($articleCount); ?> artikel tersedia</span>
        <?php if($isRefreshed): ?>
            <span class="badge badge-warning">Daftar baru disinkronkan</span>
        <?php endif; ?>
        <a href="<?php echo e(route('education.index', ['refresh' => 1])); ?>" class="btn btn-secondary">Update dari API</a>
    </div>
</div>

<div class="grid grid-3 education-grid">
    <?php $__empty_1 = true; $__currentLoopData = $articles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $article): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
        <a href="<?php echo e(route('education.show', $article['slug'])); ?>" class="menu-card">
            <span class="menu-icon">E</span>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <span class="badge badge-success"><?php echo e($article['category']); ?></span>
                <?php if(!empty($article['is_offline'])): ?>
                    <span class="badge badge-warning">Offline</span>
                <?php else: ?>
                    <span class="badge badge-success">API</span>
                <?php endif; ?>
            </div>
            <h3 style="margin-top:10px;"><?php echo e($article['title']); ?></h3>
            <p><?php echo e(\Illuminate\Support\Str::limit($article['summary'] ?? $article['content'] ?? '', 130)); ?></p>
            <?php if(!empty($article['source'])): ?>
                <p class="subtitle" style="font-size:12px; margin-top:8px;">Sumber: <?php echo e($article['source']); ?></p>
            <?php endif; ?>
        </a>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
        <div class="card">
            <h3 style="margin-top:0;">Belum ada artikel</h3>
            <p class="subtitle">Saat ini artikel belum tersedia. Silakan refresh beberapa saat lagi.</p>
        </div>
    <?php endif; ?>
</div>

<?php if($articles->hasPages()): ?>
    <div class="pagination-wrap"><?php echo e($articles->links('vendor.pagination.diabetcheck')); ?></div>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Edukasi'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/education/index.blade.php ENDPATH**/ ?>