<?php $__env->startSection('content'); ?>
<div class="split">
    <div class="card">
        <h2 style="margin-top:0;">Gambar</h2>
        <img class="preview" src="/<?php echo e($result->image_path); ?>" alt="Hasil deteksi">
    </div>

    <div class="card">
        <h2 style="margin-top:0;">Hasil Analisis</h2>
        <div class="result-stat">
            <div class="result-pill"><strong>Status</strong><br><?php echo e($result->class_name === 'diabetes' ? 'Indikasi Diabetes Terdeteksi' : 'Tidak Ada Indikasi Diabetes'); ?></div>
            <div class="result-pill"><strong>Confidence</strong><br><?php echo e(number_format($result->confidence * 100, 3)); ?>%</div>
            <div class="result-pill"><strong>Risk Level</strong><br><?php echo e($result->risk_level); ?></div>
            <div class="result-pill"><strong>Waktu</strong><br><?php echo e($result->detected_at?->format('d M Y H:i')); ?></div>
        </div>

        <h3>Probabilitas</h3>
        <ul>
            <li>Diabetes: <?php echo e(number_format((data_get($result->all_probabilities, 'diabetes', 0) * 100), 3)); ?>%</li>
            <li>Non-Diabetes: <?php echo e(number_format((data_get($result->all_probabilities, 'non_diabetes', 0) * 100), 3)); ?>%</li>
        </ul>

        <h3>Rekomendasi</h3>
        <ul>
            <?php $__currentLoopData = ($result->recommendations ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <li><?php echo e($item); ?></li>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </ul>

        <?php if($result->ai_explanation): ?>
            <div class="ai-summary">
                <strong>Penjelasan AI Otomatis</strong>
                <div class="subtitle" style="margin-top:6px;">
                    Sumber: <?php echo e($result->ai_provider ?? 'n/a'); ?>

                </div>
                <p style="margin:10px 0 0; white-space:pre-line;"><?php echo e($result->ai_explanation); ?></p>
            </div>
        <?php endif; ?>

        <div class="cta-row">
            <a class="btn btn-primary" href="<?php echo e(route('chat.fromDetection', $result)); ?>">Buat Chat AI dari Hasil Ini</a>
            <a class="btn btn-secondary" href="<?php echo e(route('chat.index')); ?>">Buka Chat Terakhir</a>
            <a class="btn btn-secondary" href="<?php echo e(route('history.index')); ?>">Lihat Riwayat</a>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Hasil Deteksi'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/detection/result.blade.php ENDPATH**/ ?>