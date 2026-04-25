@extends('layouts.app', ['title' => 'Profil'])

@section('content')
<div class="card" style="margin-bottom:16px;">
    <h1 class="title">Profil Pengguna</h1>
    <p class="subtitle">Lengkapi profil agar saran dari DrAI lebih akurat dan personal.</p>
</div>

<div class="card">
    <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="name">Nama</label>
                <input class="input" id="name" name="name" value="{{ old('name', $user->name) }}" required>
            </div>
            <div class="field">
                <label class="label" for="phone">No. HP</label>
                <input class="input" id="phone" name="phone" value="{{ old('phone', $user->phone) }}">
            </div>
        </div>

        <div class="grid grid-3">
            <div class="field">
                <label class="label" for="age">Usia</label>
                <input class="input" id="age" type="number" name="age" value="{{ old('age', $profile?->age) }}">
            </div>
            <div class="field">
                <label class="label" for="gender">Jenis Kelamin</label>
                <select id="gender" name="gender">
                    <option value="">Pilih</option>
                    <option value="Laki-laki" @selected(old('gender', $profile?->gender) === 'Laki-laki')>Laki-laki</option>
                    <option value="Perempuan" @selected(old('gender', $profile?->gender) === 'Perempuan')>Perempuan</option>
                    <option value="Tidak ditentukan" @selected(old('gender', $profile?->gender) === 'Tidak ditentukan')>Tidak ditentukan</option>
                </select>
            </div>
            <div class="field">
                <label class="label" for="blood_type">Golongan Darah</label>
                <input class="input" id="blood_type" name="blood_type" value="{{ old('blood_type', $profile?->blood_type) }}" placeholder="A/B/AB/O">
            </div>
        </div>

        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="weight">Berat Badan (kg)</label>
                <input class="input" id="weight" type="number" step="0.1" name="weight" value="{{ old('weight', $profile?->weight) }}">
            </div>
            <div class="field">
                <label class="label" for="height">Tinggi Badan (cm)</label>
                <input class="input" id="height" type="number" step="0.1" name="height" value="{{ old('height', $profile?->height) }}">
            </div>
        </div>

        <div class="field">
            <label class="label" for="medical_history">Riwayat Penyakit (pisahkan koma)</label>
            <textarea class="input" id="medical_history" name="medical_history" rows="2">{{ old('medical_history', implode(', ', $profile?->medical_history ?? [])) }}</textarea>
        </div>

        <div class="field">
            <label class="label" for="current_medications">Obat Saat Ini (pisahkan koma)</label>
            <textarea class="input" id="current_medications" name="current_medications" rows="2">{{ old('current_medications', implode(', ', $profile?->current_medications ?? [])) }}</textarea>
        </div>

        <div class="field">
            <label class="label" for="allergies">Alergi (pisahkan koma)</label>
            <textarea class="input" id="allergies" name="allergies" rows="2">{{ old('allergies', implode(', ', $profile?->allergies ?? [])) }}</textarea>
        </div>

        <div class="field">
            <label class="label" for="family_diabetes_history">Riwayat Diabetes Keluarga</label>
            <textarea class="input" id="family_diabetes_history" name="family_diabetes_history" rows="2">{{ old('family_diabetes_history', $profile?->family_diabetes_history) }}</textarea>
        </div>

        @if($profile?->last_detection_result)
            <div class="card" style="margin:12px 0; border-radius:14px;">
                <strong>Deteksi Terakhir:</strong> {{ $profile->last_detection_result }}<br>
                <strong>Risk:</strong> {{ $profile->risk_level ?? '-' }}<br>
                <strong>Tanggal:</strong> {{ $profile->last_detection_date?->format('d M Y H:i') ?? '-' }}
            </div>
        @endif

        <button class="btn btn-primary" type="submit">Simpan Profil</button>
    </form>
</div>
@endsection
