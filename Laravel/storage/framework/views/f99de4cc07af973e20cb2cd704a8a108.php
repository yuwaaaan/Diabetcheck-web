<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($title ?? 'Deteksi Diabetes'); ?></title>
    <script>
        (() => {
            try {
                const key = 'diabetcheck-theme';
                const saved = localStorage.getItem(key);
                const theme = (saved === 'dark' || saved === 'light')
                    ? saved
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');

                document.documentElement.setAttribute('data-theme', theme);
                document.documentElement.style.colorScheme = theme === 'dark' ? 'dark' : 'light';
            } catch (_) {
                document.documentElement.setAttribute('data-theme', 'light');
                document.documentElement.style.colorScheme = 'light';
            }
        })();
    </script>
    <link rel="icon" type="image/jpeg" href="<?php echo e(asset('images/app-logo.jpeg')); ?>?v=20260417">
    <link rel="shortcut icon" type="image/jpeg" href="<?php echo e(asset('images/app-logo.jpeg')); ?>?v=20260417">
    <link rel="apple-touch-icon" href="<?php echo e(asset('images/app-logo.jpeg')); ?>?v=20260417">
    <link rel="stylesheet" href="<?php echo e(asset('app.css')); ?>?v=20260418f">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-row">
            <a href="<?php echo e(route('splash')); ?>" class="brand">
                <img src="<?php echo e(asset('images/app-logo.jpeg')); ?>" alt="Logo DeteksiDiabetes" class="brand-logo">
                <span class="brand-copy">
                    <strong>DiabetCheck</strong>
                    <small>AI Health Screening</small>
                </span>
            </a>

            <nav class="nav-links" aria-label="Navigasi utama">
                <?php if(auth()->guard()->check()): ?>
                    <div class="nav-primary">
                        <a class="nav-link <?php echo e(request()->routeIs('menu') ? 'is-active' : ''); ?>" href="<?php echo e(route('menu')); ?>">Menu</a>
                        <a class="nav-link <?php echo e(request()->routeIs('detection.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('detection.index')); ?>">Deteksi</a>
                        <a class="nav-link <?php echo e(request()->routeIs('chat.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('chat.index')); ?>">Chat AI</a>
                        <a class="nav-link <?php echo e(request()->routeIs('history.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('history.index')); ?>">Riwayat</a>
                        <a class="nav-link <?php echo e(request()->routeIs('education.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('education.index')); ?>">Edukasi</a>
                        <a class="nav-link <?php echo e(request()->routeIs('hospitals.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('hospitals.index')); ?>">Rumah Sakit</a>
                        <a class="nav-link <?php echo e(request()->routeIs('profile.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('profile.index')); ?>">Profil</a>
                    </div>
                    <div class="nav-actions">
                        <button type="button" class="nav-link nav-link-ghost theme-toggle" id="themeToggle" aria-label="Ganti tema" aria-pressed="false">
                            <span class="theme-toggle-icon" aria-hidden="true"></span>
                        </button>
                        <form method="POST" action="<?php echo e(route('logout')); ?>">
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="nav-link nav-link-ghost">Logout</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="nav-actions">
                        <button type="button" class="nav-link nav-link-ghost theme-toggle" id="themeToggle" aria-label="Ganti tema" aria-pressed="false">
                            <span class="theme-toggle-icon" aria-hidden="true"></span>
                        </button>
                        <a class="nav-link nav-link-ghost <?php echo e(request()->routeIs('login') ? 'is-active' : ''); ?>" href="<?php echo e(route('login')); ?>">Masuk</a>
                        <a class="nav-link nav-link-solid <?php echo e(request()->routeIs('register') ? 'is-active' : ''); ?>" href="<?php echo e(route('register')); ?>">Daftar</a>
                    </div>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="page-main">
        <div class="container app-content">
            <?php if(session('status')): ?>
                <div class="status status-ok"><?php echo e(session('status')); ?></div>
            <?php endif; ?>

            <?php if($errors->any()): ?>
                <div class="status status-err">
                    <strong>Terjadi kesalahan:</strong>
                    <ul class="status-list">
                        <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><?php echo e($error); ?></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php echo $__env->yieldContent('content'); ?>
        </div>
    </main>

    <footer class="app-footer">
        <div class="container app-footer-grid">
            <div class="footer-brand">
                <span class="footer-title">DiabetCheck</span>
                <p>Platform skrining awal berbasis AI untuk membantu pemantauan risiko diabetes secara lebih cepat.</p>
            </div>

            <nav class="footer-links" aria-label="Navigasi footer">
                <a href="<?php echo e(route('splash')); ?>">Beranda</a>
                <?php if(auth()->guard()->check()): ?>
                    <a href="<?php echo e(route('detection.index')); ?>">Deteksi</a>
                    <a href="<?php echo e(route('education.index')); ?>">Edukasi</a>
                    <a href="<?php echo e(route('hospitals.index')); ?>">Rumah Sakit</a>
                <?php else: ?>
                    <a href="<?php echo e(route('login')); ?>">Masuk</a>
                    <a href="<?php echo e(route('register')); ?>">Daftar</a>
                <?php endif; ?>
            </nav>

            <div class="footer-meta">
                <span>&copy; <?php echo e(date('Y')); ?> DiabetCheck</span>
                <span>AI-assisted screening platform</span>
            </div>
        </div>
    </footer>

    <script>
        (() => {
            const button = document.getElementById('themeToggle');
            if (!button) {
                return;
            }

            const root = document.documentElement;
            const key = 'diabetcheck-theme';

            const getTheme = () => root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';

            const applyTheme = (theme) => {
                root.setAttribute('data-theme', theme);
                root.style.colorScheme = theme === 'dark' ? 'dark' : 'light';
                button.classList.toggle('is-dark', theme === 'dark');
                button.classList.toggle('is-light', theme !== 'dark');
                button.setAttribute('aria-label', theme === 'dark' ? 'Aktifkan mode terang' : 'Aktifkan mode gelap');
                button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
            };

            applyTheme(getTheme());

            button.addEventListener('click', () => {
                const next = getTheme() === 'dark' ? 'light' : 'dark';
                applyTheme(next);
                try {
                    localStorage.setItem(key, next);
                } catch (_) {
                    // Ignore storage failures silently.
                }
            });
        })();
    </script>
</body>
</html>
<?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/layouts/app.blade.php ENDPATH**/ ?>