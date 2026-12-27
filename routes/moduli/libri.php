<?php

use App\Http\Controllers\LibroController;
use App\Http\Controllers\Sito\SitoController;
use Illuminate\Support\Facades\Route;

// Pagina del sito: solo elenchi deliberati.
Route::middleware(['utente', 'sito', 'modulo:libri'])->controller(SitoController::class)->group(function () {
    Route::get('didattica/libri-di-testo', 'libri')->name('sito.libri');
    Route::get('didattica/libri-di-testo/{elenco}/pdf', 'pdfLibri')->whereNumber('elenco')->middleware('throttle:30,1')->name('sito.libri.pdf');
});
// Decide il controller: serve al sito, alle famiglie e al personale.
Route::get('copertine/{libro}', [LibroController::class, 'copertina'])->middleware('utente')->whereNumber('libro')->name('libri.copertina');

Route::middleware(['auth', 'utente', 'modulo:libri'])->controller(LibroController::class)->prefix('libri')->name('libri.')->group(function () {
    Route::get('della-classe', 'famiglia')->name('famiglia');
    Route::get('elenchi/{elenco}/pdf', 'pdf')->whereNumber('elenco')->name('pdf');

    Route::middleware('can:personale')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('cerca', 'cerca')->middleware('throttle:120,1')->name('cerca');
        Route::get('elenchi/{elenco}', 'show')->whereNumber('elenco')->name('show');
        Route::post('elenchi/{elenco}', 'aggiungi')->name('aggiungi');
        Route::put('elenchi/{elenco}', 'dati')->name('dati');
        Route::put('adozioni/{adozione}', 'aggiorna')->name('aggiorna');
        Route::delete('adozioni/{adozione}', 'elimina')->name('elimina');
        Route::get('catalogo', 'catalogo')->name('catalogo');
        Route::put('catalogo/{libro}', 'aggiornaLibro')->name('libro');
    });

    Route::middleware('can:gestione')->group(function () {
        Route::post('prepara', 'prepara')->name('prepara');
        Route::get('esporta/{formato}', 'esporta')->name('esporta');
        Route::get('riepilogo/{formato}', 'riepilogo')->name('riepilogo');
        Route::get('tetti', 'tetti')->name('tetti');
        Route::put('tetti', 'salvaTetti')->name('tetti.salva');
        Route::get('importa', 'importa')->name('importa');
        Route::post('importa', 'eseguiImporta')->middleware('throttle:10,1')->name('importa.esegui');
        Route::post('copertine', 'cercaCopertine')->middleware('throttle:4,5')->name('copertine');
        Route::delete('catalogo/{libro}', 'eliminaLibro')->name('libro.elimina');
    });

    Route::middleware('can:dirigenza')->group(function () {
        Route::post('delibera', 'delibera')->name('delibera');
        Route::post('approva', 'approva')->name('approva');
        Route::post('elenchi/{elenco}/riapri', 'riapri')->name('riapri');
    });
});
