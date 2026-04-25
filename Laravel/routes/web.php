<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DetectionController;
use App\Http\Controllers\EducationController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\HospitalController;
use App\Http\Controllers\MainMenuController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('menu');
    }

    return view('splash');
})->name('splash');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.post');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/menu', [MainMenuController::class, 'index'])->name('menu');

    Route::get('/detection', [DetectionController::class, 'index'])->name('detection.index');
    Route::post('/detection', [DetectionController::class, 'store'])->name('detection.store');
    Route::get('/detection/{result}', [DetectionController::class, 'result'])
        ->name('detection.result');

    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');

    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/from-detection/{result}', [ChatController::class, 'createFromDetection'])
        ->name('chat.fromDetection');
    Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
    Route::post('/chat/conversations', [ChatController::class, 'createConversation'])->name('chat.conversations.store');
    Route::delete('/chat/conversations/{conversation}', [ChatController::class, 'destroyConversation'])->name('chat.conversations.destroy');
    Route::post('/chat/clear', [ChatController::class, 'clear'])->name('chat.clear');

    Route::get('/education', [EducationController::class, 'index'])->name('education.index');
    Route::get('/education/{slug}', [EducationController::class, 'show'])->name('education.show');

    Route::get('/hospitals', [HospitalController::class, 'index'])->name('hospitals.index');
    Route::get('/hospitals/nearby', [HospitalController::class, 'nearby'])->name('hospitals.nearby');

    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
});
