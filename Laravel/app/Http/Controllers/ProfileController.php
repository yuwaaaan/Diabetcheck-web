<?php

namespace App\Http\Controllers;

use App\Models\UserProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $profile = $user->profile;

        return view('profile.index', [
            'user' => $user,
            'profile' => $profile,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'gender' => ['nullable', 'string', 'max:30'],
            'weight' => ['nullable', 'numeric', 'min:1', 'max:350'],
            'height' => ['nullable', 'numeric', 'min:1', 'max:260'],
            'blood_type' => ['nullable', 'string', 'max:5'],
            'family_diabetes_history' => ['nullable', 'string', 'max:500'],
            'medical_history' => ['nullable', 'string', 'max:1000'],
            'current_medications' => ['nullable', 'string', 'max:1000'],
            'allergies' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = Auth::user();
        $user->update([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
        ]);

        $profile = $user->profile ?? new UserProfile(['user_id' => $user->id]);
        $profile->fill([
            'age' => $data['age'] ?? null,
            'gender' => $data['gender'] ?? null,
            'weight' => $data['weight'] ?? null,
            'height' => $data['height'] ?? null,
            'blood_type' => $data['blood_type'] ?? null,
            'family_diabetes_history' => $data['family_diabetes_history'] ?? null,
            'medical_history' => $this->explodeList($data['medical_history'] ?? null),
            'current_medications' => $this->explodeList($data['current_medications'] ?? null),
            'allergies' => $this->explodeList($data['allergies'] ?? null),
        ]);
        $profile->user_id = $user->id;
        $profile->save();

        return redirect()->route('profile.index')->with('status', 'Profil berhasil diperbarui.');
    }

    private function explodeList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return collect(explode(',', $value))
            ->map(fn ($item) => trim($item))
            ->filter()
            ->values()
            ->all();
    }
}
