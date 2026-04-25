<?php $__env->startSection('content'); ?>
<div class="card">
    <div class="section-head">
        <h1 class="title">Riwayat Deteksi</h1>
        <p class="subtitle">Seluruh hasil screening tersimpan otomatis dan siap ditinjau kembali kapan saja.</p>
    </div>

    <?php if($results->isEmpty()): ?>
        <p class="subtitle">Belum ada data. Silakan lakukan deteksi pertama Anda.</p>
        <a class="btn btn-primary" href="<?php echo e(route('detection.index')); ?>">Mulai Deteksi</a>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Confidence</th>
                    <th>Risk</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $results; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr>
                        <td><?php echo e($row->detected_at?->format('d M Y H:i')); ?></td>
                        <td><?php echo e($row->class_name === 'diabetes' ? 'Indikasi Diabetes' : 'Non-Diabetes'); ?></td>
                        <td><?php echo e(number_format($row->confidence * 100, 3)); ?>%</td>
                        <td><?php echo e($row->risk_level); ?></td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-secondary" href="<?php echo e(route('detection.result', $row)); ?>">Detail</a>
                                <a class="btn btn-primary" href="<?php echo e(route('chat.fromDetection', $row)); ?>">Chat AI Baru</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>

        <div class="pagination-wrap"><?php echo e($results->links('vendor.pagination.diabetcheck')); ?></div>
    <?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Riwayat'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/history/index.blade.php ENDPATH**/ ?>