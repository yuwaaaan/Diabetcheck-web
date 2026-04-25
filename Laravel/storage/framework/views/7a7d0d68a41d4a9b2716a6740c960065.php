<?php if($paginator->hasPages()): ?>
    <nav class="pager" role="navigation" aria-label="Navigasi halaman">
        <p class="pager-meta">
            Menampilkan <?php echo e($paginator->firstItem() ?? 0); ?>-<?php echo e($paginator->lastItem() ?? $paginator->count()); ?> dari <?php echo e($paginator->total()); ?> hasil
        </p>

        <div class="pager-list">
            <?php if($paginator->onFirstPage()): ?>
                <span class="pager-link is-disabled" aria-disabled="true">Sebelumnya</span>
            <?php else: ?>
                <a class="pager-link" href="<?php echo e($paginator->previousPageUrl()); ?>" rel="prev">Sebelumnya</a>
            <?php endif; ?>

            <?php $__currentLoopData = $elements; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $element): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if(is_string($element)): ?>
                    <span class="pager-ellipsis"><?php echo e($element); ?></span>
                <?php endif; ?>

                <?php if(is_array($element)): ?>
                    <?php $__currentLoopData = $element; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $page => $url): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if($page == $paginator->currentPage()): ?>
                            <span class="pager-link is-current" aria-current="page"><?php echo e($page); ?></span>
                        <?php else: ?>
                            <a class="pager-link" href="<?php echo e($url); ?>"><?php echo e($page); ?></a>
                        <?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php endif; ?>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

            <?php if($paginator->hasMorePages()): ?>
                <a class="pager-link" href="<?php echo e($paginator->nextPageUrl()); ?>" rel="next">Berikutnya</a>
            <?php else: ?>
                <span class="pager-link is-disabled" aria-disabled="true">Berikutnya</span>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
<?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/vendor/pagination/diabetcheck.blade.php ENDPATH**/ ?>