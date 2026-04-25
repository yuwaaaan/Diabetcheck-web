# PROGRAM DOCUMENTATION

Dokumen ini menjelaskan keseluruhan program web Deteksi Diabetes berbasis Laravel agar developer baru bisa memahami arsitektur, alur data, konfigurasi, dan cara menjalankan aplikasi dari nol.

## 1. Ringkasan Sistem

Aplikasi ini adalah platform skrining awal diabetes berbasis gambar lidah dengan fitur pendukung:

- Auth (register/login/logout)
- Deteksi gambar menggunakan model TFLite (Python)
- Penjelasan hasil deteksi menggunakan AI (Gemini, dengan fallback lokal)
- Chat AI berbasis konteks profil dan riwayat deteksi
- Riwayat hasil deteksi
- Edukasi artikel kesehatan
- Pencarian rumah sakit/puskesmas terdekat
- Manajemen profil kesehatan pengguna

Penting: hasil AI adalah screening awal, bukan diagnosis medis final.

---

## 2. Tech Stack

### Backend
- PHP 8.3+
- Laravel 13
- Eloquent ORM + Migration

### Frontend
- Blade templates
- CSS custom (`public/app.css`)
- Vite (build asset)
- Tailwind tersedia di dependency frontend

### AI/ML
- Python 3.12 (direkomendasikan)
- TensorFlow Lite runtime via script Python
- Model file `.tflite` + label file

### Integrasi API eksternal
- Gemini API (penjelasan deteksi + chat)
- News API (artikel edukasi)
- Overpass API + Nominatim (fasilitas kesehatan terdekat)

### Database
- Default konfigurasi: SQLite
- Bisa dipindah ke MySQL/MariaDB via `.env`

---

## 3. Arsitektur Tingkat Tinggi

```mermaid
flowchart LR
    U[User Browser] --> FE[Blade UI]
    FE --> RT[Routes web.php]
    RT --> C[Controllers]

    C --> S1[ImageDetectionService]
    C --> S2[DetectionAiExplanationService]
    C --> S3[EducationContentService]
    C --> S4[HospitalSearchService]

    S1 --> PY[detect_tflite.py]
    PY --> ML[(model.tflite + labels)]

    C --> DB[(SQLite/MySQL)]
    C --> GEM[Gemini API]
    C --> NEWS[News API]
    C --> OSM[Overpass/Nominatim]
```

---

## 4. Struktur Folder Penting

```text
Laravel/
├── app/
│   ├── Http/Controllers/         # Handler request per fitur
│   ├── Models/                   # Entity DB
│   └── Services/                 # Business logic / integrasi eksternal
├── config/services.php           # Konfigurasi API/ML env
├── database/migrations/          # Definisi skema database
├── public/
│   ├── app.css                   # Style global
│   ├── images/                   # Logo/icon
│   └── uploads/detections/       # File upload deteksi user
├── resources/views/              # Blade templates
├── routes/web.php                # Peta endpoint web
├── scripts/
│   ├── detect_tflite.py          # Inferensi TFLite
│   ├── requirements-detection.txt
│   ├── setup-detection-windows.ps1
│   └── setup-project-windows.ps1 # Setup end-to-end 1 kali jalan
├── storage/app/models/           # model.tflite + labels.txt
├── .env.example
├── composer.json
└── package.json
```

---

## 5. Modul Inti dan Tanggung Jawab

## 5.1 Controller

- `AuthController`
  - Register, login, logout
  - Inisialisasi profil user setelah registrasi

- `DetectionController`
  - Upload gambar
  - Eksekusi analisis model (`ImageDetectionService`)
  - Generate penjelasan AI (`DetectionAiExplanationService`)
  - Simpan hasil ke `detection_results`
  - Update ringkasan risiko di profil user

- `ChatController`
  - Multi-conversation chat
  - Chat dari hasil deteksi (`createFromDetection`)
  - Prompt AI dengan konteks profil + deteksi terbaru + history percakapan
  - Fallback respons lokal jika API AI gagal

- `EducationController`
  - List artikel (online + offline fallback)
  - Detail artikel berdasarkan slug

- `HospitalController`
  - Endpoint halaman peta
  - Endpoint JSON rumah sakit terdekat

- `HistoryController`
  - Menampilkan hasil deteksi user (pagination)

- `ProfileController`
  - Menampilkan dan update profil kesehatan pengguna

- `MainMenuController`
  - Dashboard ringkasan (deteksi terakhir, jumlah histori)

## 5.2 Service

- `ImageDetectionService`
  - Menjalankan proses Python `detect_tflite.py`
  - Menentukan kandidat executable Python (`.venv` diprioritaskan)
  - Menyediakan environment subprocess Python yang stabil di Windows
  - Normalisasi output probabilitas dan klasifikasi risiko
  - Logging detail kegagalan inferensi

- `DetectionAiExplanationService`
  - Memanggil Gemini untuk penjelasan hasil deteksi berbasis image + metadata
  - Fallback ringkasan lokal bila API gagal/tidak aktif

- `EducationContentService`
  - Ambil artikel dari News API
  - Filter relevansi diabetes
  - Ekstrak konten dan gambar dari URL sumber
  - Caching + fallback artikel offline

- `HospitalSearchService`
  - Cari fasilitas kesehatan via Overpass
  - Fallback ke Nominatim
  - Fallback terakhir ke mock data bila API eksternal padat/down

---

## 6. Alur Fitur Utama

## 6.1 Alur Deteksi

1. User buka halaman deteksi
2. User upload/foto gambar lidah
3. Gambar disimpan ke `public/uploads/detections`
4. Backend memanggil `ImageDetectionService`
5. Service menjalankan `scripts/detect_tflite.py`
6. Script memuat model TFLite dan menghasilkan JSON output
7. Backend menghitung risk level + rekomendasi
8. Backend memanggil `DetectionAiExplanationService` untuk penjelasan bahasa natural
9. Hasil disimpan ke tabel `detection_results`
10. Profil user di-update (`last_detection_result`, `risk_level`, dll)
11. User diarahkan ke halaman hasil deteksi

## 6.2 Alur Chat AI

1. User masuk menu chat
2. Sistem memilih conversation aktif (atau membuat baru)
3. User kirim pesan
4. Sistem menyimpan pesan user
5. Sistem membangun prompt kontekstual dari:
   - Profil user
   - Deteksi terbaru
   - Ringkasan 8 pesan terakhir conversation
6. Sistem memanggil Gemini jika API key tersedia
7. Jika gagal, sistem memberi fallback respons lokal
8. Sistem simpan pesan assistant

---

## 7. Daftar Route Utama

Semua route ada di `routes/web.php`.

### Public
- `GET /` splash
- `GET /login`, `POST /login`
- `GET /register`, `POST /register`

### Auth required
- `POST /logout`
- `GET /menu`
- `GET /detection`, `POST /detection`, `GET /detection/{result}`
- `GET /history`
- `GET /chat`, `POST /chat`, `POST /chat/clear`
- `POST /chat/conversations`, `DELETE /chat/conversations/{conversation}`
- `GET /chat/from-detection/{result}`
- `GET /education`, `GET /education/{slug}`
- `GET /hospitals`, `GET /hospitals/nearby` (JSON)
- `GET /profile`, `POST /profile`

---

## 8. Skema Database (Ringkas)

### Tabel inti
- `users`
  - name, email, phone, profile_image_path, password
- `user_profiles`
  - relasi one-to-one ke users
  - data kesehatan dan ringkasan risiko
- `detection_results`
  - class_name, confidence, image_path, risk_level
  - all_probabilities (json)
  - recommendations (json)
  - ai_explanation, ai_provider
- `chat_conversations`
  - title, last_message_at, user_id
- `chat_messages`
  - role (`user`/`assistant`), message, sent_at, conversation_id

### Tabel framework
- sessions, cache, jobs, password_reset_tokens

---

## 9. Konfigurasi Environment

Contoh variable ada di `.env.example`.

### Kunci penting

#### App/DB
- `APP_ENV`, `APP_DEBUG`, `APP_URL`
- `DB_CONNECTION` (default: `sqlite`)

#### AI API
- `GEMINI_BASE_URL`
- `GEMINI_API_KEY`
- `GEMINI_MODEL`

#### Content API
- `NEWS_API_BASE_URL`
- `NEWS_API_KEY`

#### Maps/Facility API
- `OVERPASS_BASE_URL`

#### Model inference
- `DIABETES_MODEL_PYTHON`
- `DIABETES_MODEL_SCRIPT`
- `DIABETES_MODEL_PATH`
- `DIABETES_MODEL_LABELS_PATH`
- `DIABETES_MODEL_TIMEOUT`

Catatan keamanan:
- Jangan commit `.env`
- Rotasi API key jika pernah terlanjur terekspos

---

## 10. Cara Menjalankan Project (Developer Baru)

## 10.1 Setup cepat (Windows)

Pilihan paling cepat (all-in-one):

```powershell
powershell -ExecutionPolicy Bypass -File scripts/setup-project-windows.ps1
```

Script di atas akan otomatis menjalankan:
- install Composer dependency
- install npm dependency
- generate `APP_KEY` jika kosong
- siapkan SQLite dan migrate
- setup venv Python + package inferensi model
- build asset frontend
- clear cache Laravel

Manual step (opsional, jika tidak memakai script all-in-one):

1. Install dependency PHP dan frontend

```bash
composer install
npm install
```

2. Siapkan env dan app key

```bash
copy .env.example .env
php artisan key:generate
```

3. Siapkan database

SQLite (default):

```bash
# pastikan file database/database.sqlite ada
php artisan migrate
```

4. Setup ML runtime (Python + venv + requirements)

```powershell
powershell -ExecutionPolicy Bypass -File scripts/setup-detection-windows.ps1
```

5. Jalankan aplikasi

```bash
npm run build
php artisan serve
```

## 10.2 Mode development paralel (opsional)

```bash
composer run dev
```

---

## 11. File Asset dan Upload

- Logo utama: `public/images/app-logo.jpeg`
- Upload deteksi user: `public/uploads/detections/*`
- Model ML: `storage/app/models/model.tflite`
- Label model: `storage/app/models/labels.txt`

---

## 12. Testing dan Validasi

Jalankan test Laravel:

```bash
php artisan test
```

Cek cepat inferensi model dari service:

```bash
php artisan tinker --execute="dump(app('App\\Services\\ImageDetectionService')->analyze(base_path('public/images/app-logo.jpeg')));"
```

---

## 13. Troubleshooting Umum

## 13.1 `Could not open input file: artisan`
Penyebab: command dijalankan di folder yang salah.
Solusi: pindah ke folder root Laravel yang berisi file `artisan`.

## 13.2 Deteksi gagal karena Python/TFLite
Langkah cek:
1. Pastikan `.venv/Scripts/python.exe` ada
2. Jalankan `scripts/setup-project-windows.ps1` atau minimal `scripts/setup-detection-windows.ps1`
3. Jalankan `php artisan config:clear`
4. Cek log `storage/logs/laravel.log`

## 13.3 API eksternal gagal
- Gemini gagal: sistem fallback ke ringkasan lokal
- Overpass/Nominatim gagal: sistem fallback data mock
- News API kosong: sistem fallback artikel offline

---

## 14. Paket Code-Only untuk Dibagikan

Saat membagikan source code, kirim tanpa dependency lokal agar ringan dan portable.

Biasanya tidak disertakan:
- `vendor/`
- `node_modules/`
- `.venv/`
- `.vscode/`
- `storage/logs/`
- `storage/framework/`
- `.env`

Penerima project tinggal install ulang dependency sesuai panduan setup.

---

## 15. Pengembangan Lanjutan (Rekomendasi)

- Tambah API documentation endpoint-per-endpoint (OpenAPI/Swagger)
- Tambah test coverage untuk service eksternal (mock HTTP)
- Tambah queue untuk proses berat (inferensi/AI) bila traffic naik
- Tambah role/permission jika nanti ada admin panel
- Tambah observability (structured logging + healthcheck endpoint)

---

## 16. Ringkasan Singkat Onboarding

Jika tim baru hanya punya 2 menit:

1. Baca file ini sampai bagian setup.
2. Jalankan `powershell -ExecutionPolicy Bypass -File scripts/setup-project-windows.ps1`.
3. Jika ingin manual, jalankan setup dependency + migrate + `scripts/setup-detection-windows.ps1`.
4. Start app `php artisan serve`.
5. Coba flow: register -> deteksi -> chat -> riwayat.

Selesai. Program siap digunakan untuk development lanjutan.
