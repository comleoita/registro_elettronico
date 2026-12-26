<?php

use App\Http\Controllers\CercaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'can:personale'])->get('cerca', CercaController::class)->name('cerca');
