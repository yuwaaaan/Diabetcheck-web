<?php $__env->startSection('content'); ?>
<div class="split">
    <div class="card">
        <h1 class="title">Deteksi Gambar Lidah</h1>
        <p class="subtitle">Upload gambar yang jelas, lalu sistem akan melakukan screening dan langsung meminta AI menjelaskan hasil Anda.</p>

        <ul class="hero-list">
            <li>Gunakan pencahayaan alami atau lampu putih.</li>
            <li>Pastikan gambar fokus dan tidak blur.</li>
            <li>Hindari filter agar hasil analisis lebih stabil.</li>
        </ul>

        <div class="kpis">
            <span class="badge badge-success">Image screening</span>
            <span class="badge badge-warning">Auto AI interpretation</span>
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top:0; font-family:'Sora', sans-serif;">Upload Gambar</h2>
        <p class="subtitle" style="margin-bottom:16px;">Gunakan kamera langsung atau pilih file dari perangkat. Format: JPG, PNG, WEBP (maks 5 MB).</p>

        <form method="POST" action="<?php echo e(route('detection.store')); ?>" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <div class="field">
                <label class="label" for="image">Pilih Gambar</label>
                <input class="input" id="image" name="image" type="file" accept="image/*" capture="environment" required>
                <small class="subtitle" style="display:block; margin-top:6px;">Pada mobile, tombol ini bisa langsung membuka kamera belakang.</small>
            </div>

            <div class="camera-panel" id="cameraPanel" style="display:none;">
                <video id="cameraVideo" class="camera-video" playsinline autoplay muted></video>
                <canvas id="cameraCanvas" style="display:none;"></canvas>
                <img id="capturedPreview" class="preview" style="display:none; margin-top:10px;" alt="Preview hasil kamera">
                <div class="cta-row">
                    <button type="button" class="btn btn-secondary" id="captureButton">Ambil Foto</button>
                    <button type="button" class="btn btn-secondary" id="closeCameraButton">Tutup Kamera</button>
                </div>
            </div>

            <div class="cta-row">
                <button class="btn btn-primary" type="submit">Analisis Sekarang</button>
                <button class="btn btn-secondary" type="button" id="openCameraButton">Gunakan Kamera Langsung</button>
                <a class="btn btn-secondary" href="<?php echo e(route('menu')); ?>">Kembali ke Menu</a>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const panel = document.getElementById('cameraPanel');
    const video = document.getElementById('cameraVideo');
    const canvas = document.getElementById('cameraCanvas');
    const preview = document.getElementById('capturedPreview');
    const fileInput = document.getElementById('image');
    const openButton = document.getElementById('openCameraButton');
    const captureButton = document.getElementById('captureButton');
    const closeButton = document.getElementById('closeCameraButton');

    let stream = null;

    const stopStream = () => {
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        if (video) {
            video.srcObject = null;
        }
    };

    const openCamera = async () => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('Browser tidak mendukung kamera langsung. Gunakan pilih file.');
            return;
        }

        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });
            panel.style.display = 'block';
            video.srcObject = stream;
            await video.play();
        } catch (error) {
            alert('Izin kamera ditolak atau kamera tidak tersedia.');
            stopStream();
        }
    };

    const captureFromCamera = () => {
        if (!video.videoWidth || !video.videoHeight) {
            return;
        }

        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const context = canvas.getContext('2d');
        context.drawImage(video, 0, 0, canvas.width, canvas.height);

        canvas.toBlob((blob) => {
            if (!blob) {
                return;
            }

            const imageFile = new File([blob], `capture_${Date.now()}.jpg`, {
                type: 'image/jpeg',
            });

            const dataTransfer = new DataTransfer();
            dataTransfer.items.add(imageFile);
            fileInput.files = dataTransfer.files;

            preview.src = URL.createObjectURL(imageFile);
            preview.style.display = 'block';
        }, 'image/jpeg', 0.92);
    };

    openButton?.addEventListener('click', openCamera);
    captureButton?.addEventListener('click', captureFromCamera);
    closeButton?.addEventListener('click', () => {
        stopStream();
        panel.style.display = 'none';
    });

    window.addEventListener('beforeunload', stopStream);
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Deteksi'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/detection/index.blade.php ENDPATH**/ ?>