<?php $__env->startSection('content'); ?>
<div class="card" style="margin-bottom:16px;">
    <h1 class="title">Profil Pengguna</h1>
    <p class="subtitle">Lengkapi profil agar saran dari DrAI lebih akurat dan personal.</p>
</div>

<div class="card">
    <form method="POST" action="<?php echo e(route('profile.update')); ?>">
        <?php echo csrf_field(); ?>
        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="name">Nama</label>
                <input class="input" id="name" name="name" value="<?php echo e(old('name', $user->name)); ?>" required>
            </div>
            <div class="field">
                <label class="label" for="phone">No. HP</label>
                <input class="input" id="phone" name="phone" value="<?php echo e(old('phone', $user->phone)); ?>">
            </div>
        </div>

        <div class="grid grid-3">
            <div class="field">
                <label class="label" for="age">Usia</label>
                <input class="input" id="age" type="number" name="age" value="<?php echo e(old('age', $profile?->age)); ?>">
            </div>
            <div class="field">
                <label class="label" for="gender">Jenis Kelamin</label>
                <select id="gender" name="gender">
                    <option value="">Pilih</option>
                    <option value="Laki-laki" <?php if(old('gender', $profile?->gender) === 'Laki-laki'): echo 'selected'; endif; ?>>Laki-laki</option>
                    <option value="Perempuan" <?php if(old('gender', $profile?->gender) === 'Perempuan'): echo 'selected'; endif; ?>>Perempuan</option>
                    <option value="Tidak ditentukan" <?php if(old('gender', $profile?->gender) === 'Tidak ditentukan'): echo 'selected'; endif; ?>>Tidak ditentukan</option>
                </select>
            </div>
            <div class="field">
                <label class="label" for="blood_type">Golongan Darah</label>
                <input class="input" id="blood_type" name="blood_type" value="<?php echo e(old('blood_type', $profile?->blood_type)); ?>" placeholder="A/B/AB/O">
            </div>
        </div>

        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="weight">Berat Badan (kg)</label>
                <input class="input" id="weight" type="number" step="0.1" name="weight" value="<?php echo e(old('weight', $profile?->weight)); ?>">
            </div>
            <div class="field">
                <label class="label" for="height">Tinggi Badan (cm)</label>
                <input class="input" id="height" type="number" step="0.1" name="height" value="<?php echo e(old('height', $profile?->height)); ?>">
            </div>
        </div>

        <div class="field">
            <label class="label" for="medical_history">Riwayat Penyakit (pisahkan koma)</label>
            <textarea class="input" id="medical_history" name="medical_history" rows="2"><?php echo e(old('medical_history', implode(', ', $profile?->medical_history ?? []))); ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="current_medications">Obat Saat Ini (pisahkan koma)</label>
            <textarea class="input" id="current_medications" name="current_medications" rows="2"><?php echo e(old('current_medications', implode(', ', $profile?->current_medications ?? []))); ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="allergies">Alergi (pisahkan koma)</label>
            <textarea class="input" id="allergies" name="allergies" rows="2"><?php echo e(old('allergies', implode(', ', $profile?->allergies ?? []))); ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="family_diabetes_history">Riwayat Diabetes Keluarga</label>
            <textarea class="input" id="family_diabetes_history" name="family_diabetes_history" rows="2"><?php echo e(old('family_diabetes_history', $profile?->family_diabetes_history)); ?></textarea>
        </div>

        <?php if($profile?->last_detection_result): ?>
            <div class="card" style="margin:12px 0; border-radius:14px;">
                <strong>Deteksi Terakhir:</strong> <?php echo e($profile->last_detection_result); ?><br>
                <strong>Risk:</strong> <?php echo e($profile->risk_level ?? '-'); ?><br>
                <strong>Tanggal:</strong> <?php echo e($profile->last_detection_date?->format('d M Y H:i') ?? '-'); ?>

            </div>
        <?php endif; ?>

        <button class="btn btn-primary" type="submit">Simpan Profil</button>
    </form>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Profil'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/profile/index.blade.php ENDPATH**/ ?>