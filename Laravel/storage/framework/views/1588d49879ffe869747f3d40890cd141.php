<?php $__env->startSection('content'); ?>
<section class="hero menu-hero">
    <div class="card menu-hero-main">
        <div class="menu-eyebrow">Dashboard Screening Kesehatan</div>
        <h1 class="title">Halo, <?php echo e($user->name); ?>!</h1>
        <p class="subtitle">Semua alur utama sudah siap: mulai dari deteksi, membaca hasil, sampai lanjut konsultasi dan edukasi secara terstruktur.</p>

        <div class="kpis menu-kpis">
            <span class="badge badge-success"><?php echo e($historyCount); ?> riwayat tersimpan</span>
            <?php if($latest): ?>
                <span class="badge badge-warning">Risiko terakhir: <?php echo e($latest->risk_level); ?></span>
            <?php endif; ?>
            <span class="badge badge-success">AI chat siap pakai</span>
        </div>

        <div class="menu-kpi-grid">
            <article class="menu-kpi-item">
                <h4>Deteksi Cepat</h4>
                <p>Upload foto lidah untuk screening awal dalam beberapa langkah.</p>
            </article>
            <article class="menu-kpi-item">
                <h4>Interpretasi Jelas</h4>
                <p>Hasil disajikan dengan confidence dan penjelasan yang mudah dipahami.</p>
            </article>
            <article class="menu-kpi-item">
                <h4>Tindak Lanjut</h4>
                <p>Lanjutkan konsultasi AI dan baca edukasi tanpa pindah aplikasi.</p>
            </article>
        </div>

        <div class="cta-row">
            <a href="<?php echo e(route('detection.index')); ?>" class="btn btn-primary">Mulai Deteksi Baru</a>
            <a href="<?php echo e(route('chat.index')); ?>" class="btn btn-secondary">Buka Chat Konsultasi</a>
        </div>
    </div>

    <div class="hero-panel menu-hero-panel">
        <h3>Alur kerja</h3>
        <ol class="menu-flow-list">
            <li><strong>Mulai deteksi.</strong> Unggah gambar dan jalankan analisis AI.</li>
            <li><strong>Baca hasil.</strong> Cek tingkat risiko dan confidence prediksi.</li>
            <li><strong>Lanjutkan aksi.</strong> Simpan riwayat lalu konsultasi atau baca edukasi.</li>
        </ol>

        <div class="menu-hero-note">
            Cocok dipakai sebagai pusat monitoring awal sebelum rujukan lanjutan ke fasilitas kesehatan.
        </div>
    </div>
</section>

<section class="menu-section-head">
    <h2>Fitur Utama</h2>
    <p>Pilih modul sesuai kebutuhan Anda hari ini.</p>
</section>

<div class="grid grid-3 menu-grid">
    <a href="<?php echo e(route('detection.index')); ?>" class="menu-card menu-card-feature">
        <span class="menu-icon">D</span>
        <h3>Deteksi Diabetes</h3>
        <p>Upload gambar lidah dan jalankan analisis AI.</p>
        <span class="menu-link-hint">Buka deteksi</span>
    </a>

    <a href="<?php echo e(route('profile.index')); ?>" class="menu-card menu-card-feature">
        <span class="menu-icon">P</span>
        <h3>Setup Profil</h3>
        <p>Lengkapi data kesehatan untuk hasil konsultasi lebih personal.</p>
        <span class="menu-link-hint">Atur profil</span>
    </a>

    <a href="<?php echo e(route('chat.index')); ?>" class="menu-card menu-card-feature">
        <span class="menu-icon">A</span>
        <h3>Chat AI</h3>
        <p>Konsultasi dengan DrAI tentang hasil deteksi dan pencegahan.</p>
        <span class="menu-link-hint">Mulai chat</span>
    </a>

    <a href="<?php echo e(route('history.index')); ?>" class="menu-card menu-card-feature">
        <span class="menu-icon">R</span>
        <h3>Riwayat</h3>
        <p>Lihat hasil deteksi sebelumnya lengkap dengan confidence.</p>
        <span class="menu-link-hint">Lihat riwayat</span>
    </a>

    <a href="<?php echo e(route('education.index')); ?>" class="menu-card menu-card-feature">
        <span class="menu-icon">E</span>
        <h3>Edukasi</h3>
        <p>Baca artikel kesehatan diabetes dalam Bahasa Indonesia.</p>
        <span class="menu-link-hint">Baca artikel</span>
    </a>

    <a href="<?php echo e(route('hospitals.index')); ?>" class="menu-card menu-card-feature">
        <span class="menu-icon">H</span>
        <h3>Peta Rumah Sakit</h3>
        <p>Lihat referensi rumah sakit dan buka petunjuk arah di maps.</p>
        <span class="menu-link-hint">Cari rumah sakit</span>
    </a>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Menu Utama'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/menu.blade.php ENDPATH**/ ?>