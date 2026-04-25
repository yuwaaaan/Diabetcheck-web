<?php $__env->startSection('content'); ?>
<div class="split" style="max-width:980px; margin:0 auto;">
    <div class="card">
        <h1 class="title">Masuk ke Dashboard</h1>
        <p class="subtitle">Kelola deteksi terbaru, riwayat kesehatan, dan konsultasi AI Anda dalam satu tempat.</p>

        <div class="kpis">
            <span class="badge badge-success">Riwayat tersimpan otomatis</span>
            <span class="badge badge-warning">Rekomendasi AI pasca deteksi</span>
        </div>

        <div class="card" style="margin-top:14px; border-radius:14px;">
            <strong>Tips cepat</strong>
            <p class="subtitle">Gunakan akun yang sama agar data profil dan hasil deteksi terhubung dengan chat AI.</p>
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top:0; font-family:'Sora', sans-serif;">Login</h2>
        <p class="subtitle" style="margin-bottom:18px;">Masukkan email dan password Anda.</p>

        <form method="POST" action="<?php echo e(route('login.post')); ?>">
            <?php echo csrf_field(); ?>
            <div class="field">
                <label class="label" for="email">Email</label>
                <input class="input" id="email" name="email" type="email" value="<?php echo e(old('email')); ?>" required>
            </div>

            <div class="field">
                <label class="label" for="password">Password</label>
                <input class="input" id="password" name="password" type="password" required>
            </div>

            <div class="field" style="display:flex; align-items:center; gap:8px;">
                <input id="remember" name="remember" type="checkbox">
                <label for="remember">Ingat saya</label>
            </div>

            <div class="cta-row">
                <button class="btn btn-primary" type="submit">Login</button>
                <a class="btn btn-secondary" href="<?php echo e(route('register')); ?>">Belum punya akun?</a>
            </div>
        </form>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Login'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/auth/login.blade.php ENDPATH**/ ?>