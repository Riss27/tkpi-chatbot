<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Halaman depan hanya pengantar; pengguna langsung diarahkan mengisi profil.
Route::get('/', fn () => Inertia::render('Home'))->name('home');

Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
Route::post('/profile', [ProfileController::class, 'store'])->name('profile.store');

Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
Route::get('/chat/sesi/{chatSession}', [ChatController::class, 'show'])->name('chat.show');
Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
