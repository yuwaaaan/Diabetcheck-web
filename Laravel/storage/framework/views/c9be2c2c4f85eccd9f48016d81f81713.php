<?php $__env->startSection('content'); ?>
<div class="card" style="max-width:760px; margin:0 auto;">
    <div class="section-head">
        <h1 class="title">Buat Akun Baru</h1>
        <p class="subtitle">Daftar sekali untuk akses deteksi, riwayat, profil kesehatan, dan chat AI secara terpadu.</p>
    </div>

    <form method="POST" action="<?php echo e(route('register.post')); ?>">
        <?php echo csrf_field(); ?>
        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="name">Nama</label>
                <input class="input" id="name" name="name" type="text" value="<?php echo e(old('name')); ?>" required>
            </div>
            <div class="field">
                <label class="label" for="phone">No. HP</label>
                <input class="input" id="phone" name="phone" type="text" value="<?php echo e(old('phone')); ?>">
            </div>
        </div>

        <div class="field">
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="<?php echo e(old('email')); ?>" required>
        </div>

        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="password">Password</label>
                <input class="input" id="password" name="password" type="password" required>
            </div>
            <div class="field">
                <label class="label" for="password_confirmation">Konfirmasi Password</label>
                <input class="input" id="password_confirmation" name="password_confirmation" type="password" required>
            </div>
        </div>

        <div class="cta-row">
            <button class="btn btn-primary" type="submit">Daftar Sekarang</button>
            <a class="btn btn-secondary" href="<?php echo e(route('login')); ?>">Sudah punya akun?</a>
        </div>
    </form>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Register'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/auth/register.blade.php ENDPATH**/ ?>