<?php

use App\Http\Controllers\EventAttendeeController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventVisualController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/events')->name('home');

Route::get('events', [EventController::class, 'index'])->name('events.index');
Route::get('events/data', [EventController::class, 'data'])->name('events.data');
Route::post('events/{event}/attendees', [EventAttendeeController::class, 'store'])->name('events.attendees.store');
Route::get('events/{event}', [EventController::class, 'show'])->name('events.show');

Route::get('events-visual-1', [EventVisualController::class, 'visualOne'])->name('events.visual1');
Route::get('events-visual-1/data', [EventVisualController::class, 'data'])->name('events.visual1.data');
Route::get('events-visual-2', [EventVisualController::class, 'visualTwo'])->name('events.visual2');
Route::get('events-visual-2/data', [EventVisualController::class, 'data'])->name('events.visual2.data');

Route::inertia('dashboard', 'Dashboard')->name('dashboard');

require __DIR__.'/settings.php';
