<?php

namespace App\Http\Controllers;

use App\Models\DetectionResult;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function index(Request $request): View
    {
        $results = DetectionResult::query()
            ->where('user_id', Auth::id())
            ->latest('detected_at')
            ->paginate(12)
            ->withQueryString();

        return view('history.index', [
            'results' => $results,
        ]);
    }
}
