<?php

namespace App\Http\Controllers;

use App\Models\DetectionResult;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

use Illuminate\Http\Request;

class MainMenuController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $latest = DetectionResult::query()
            ->where('user_id', $user->id)
            ->latest('detected_at')
            ->first();

        $historyCount = DetectionResult::query()
            ->where('user_id', $user->id)
            ->count();

        return view('menu', [
            'user' => $user,
            'latest' => $latest,
            'historyCount' => $historyCount,
        ]);
    }
}
