<?php

use App\Http\Controllers\Erasmus\AttoController;
use App\Http\Controllers\Erasmus\AvvisoController;
use App\Http\Controllers\Erasmus\DocumentoController;
use App\Http\Controllers\Erasmus\EtwinningController;
use App\Http\Controllers\Erasmus\InizioController;
use App\Http\Controllers\Erasmus\MobilitaController;
use App\Http\Controllers\Erasmus\PartecipanteController;
use App\Http\Controllers\Erasmus\ProgettoController;
use Illuminate\Support\Facades\Route;

/* Chi può fare che cosa dipende dal progetto: ogni pagina lo controlla. */
Route::middleware(['auth', 'utente', 'modulo:erasmus'])->prefix('erasmus')->name('erasmus.')->group(function () {
    Route::get('/', [InizioController::class, 'index'])->name('index');
    Route::get('mie', [InizioController::class, 'mie'])->name('mie');
    Route::put('mie/etwinning/{iscrizione}', [InizioController::class, 'consenso'])->name('mie.consenso');

    Route::get('importi', [InizioController::class, 'importi'])->name('importi')->can('vede-erasmus');
    Route::put('importi', [InizioController::class, 'salvaImporti'])->name('importi.salva')->can('gestisce-erasmus');

    Route::prefix('progetti')->name('progetti.')->controller(ProgettoController::class)->group(function () {
        Route::get('nuovo', 'create')->name('create')->can('gestisce-erasmus');
        Route::post('/', 'store')->name('store')->can('gestisce-erasmus');
        Route::get('{progetto}/modifica', 'edit')->name('edit');
        Route::get('{progetto}/esporta/{cosa}/{formato}', 'esporta')->name('esporta')->whereIn('cosa', ['partecipanti', 'spese', 'conti'])->whereIn('formato', ['csv', 'xlsx', 'pdf']);
        Route::get('{progetto}/{scheda?}', 'show')->name('show')->whereIn('scheda', ['partner', 'selezioni', 'mobilita', 'conti', 'documenti', 'studenti', 'qualita']);
        Route::put('{progetto}', 'update')->name('update');
        Route::delete('{progetto}', 'destroy')->name('destroy');
        Route::put('{progetto}/persone', 'persone')->name('persone');
        Route::put('{progetto}/autovalutazione', 'autovalutazione')->name('autovalutazione');
        Route::post('{progetto}/partner', 'partner')->name('partner');
        Route::put('partner/{partner}', 'aggiornaPartner')->name('partner.update');
        Route::delete('partner/{partner}', 'eliminaPartner')->name('partner.destroy');
        Route::post('{progetto}/scadenze', 'scadenza')->name('scadenze');
        Route::put('scadenze/{scadenza}', 'aggiornaScadenza')->name('scadenze.update');
        Route::delete('scadenze/{scadenza}', 'eliminaScadenza')->name('scadenze.destroy');
        Route::post('{progetto}/spese', 'spesa')->name('spese');
        Route::put('spese/{spesa}', 'aggiornaSpesa')->name('spese.update');
        Route::delete('spese/{spesa}', 'eliminaSpesa')->name('spese.destroy');
        Route::post('{progetto}/studenti', 'studenti')->name('studenti');
        Route::delete('studenti/{iscrizione}', 'togliStudente')->name('studenti.destroy');
        Route::get('{progetto}/mobilita/nuova', [MobilitaController::class, 'create'])->name('mobilita.create');
        Route::post('{progetto}/mobilita', [MobilitaController::class, 'store'])->name('mobilita.store');
        Route::get('{progetto}/avvisi/nuovo', [AvvisoController::class, 'create'])->name('avvisi.create');
        Route::post('{progetto}/avvisi', [AvvisoController::class, 'store'])->name('avvisi.store');
    });

    Route::prefix('mobilita')->name('mobilita.')->controller(MobilitaController::class)->group(function () {
        Route::get('{mobilita}', 'show')->name('show');
        Route::get('{mobilita}/modifica', 'edit')->name('edit');
        Route::put('{mobilita}', 'update')->name('update');
        Route::delete('{mobilita}', 'destroy')->name('destroy');
        Route::post('{mobilita}/stato/{azione}', 'stato')->name('stato')->whereIn('azione', ['conferma', 'annulla', 'riapri']);
        Route::post('{mobilita}/concludi', 'concludi')->name('concludi');
        Route::post('{mobilita}/partecipanti', 'partecipanti')->name('partecipanti');
        Route::get('{mobilita}/elenco', 'elenco')->name('elenco');
    });

    Route::prefix('partecipanti')->name('partecipanti.')->controller(PartecipanteController::class)->group(function () {
        Route::get('{partecipante}', 'show')->name('show');
        Route::put('{partecipante}', 'update')->name('update');
        Route::put('{partecipante}/viaggio', 'viaggio')->name('viaggio');
        Route::put('{partecipante}/riconoscimento', 'riconoscimento')->name('riconoscimento');
        Route::put('{partecipante}/relazione', 'relazione')->name('relazione');
        Route::delete('{partecipante}', 'destroy')->name('destroy');
    });

    Route::controller(AttoController::class)->name('atti.')->group(function () {
        Route::post('partecipanti/{partecipante}/atti', 'partecipante')->name('partecipante');
        Route::post('mobilita/{mobilita}/atti', 'mobilita')->name('mobilita');
        Route::get('atti/{atto}/modifica', 'edit')->name('edit');
        Route::put('atti/{atto}', 'update')->name('update');
        Route::post('atti/{atto}/emetti', 'emetti')->name('emetti');
        Route::post('atti/{atto}/riapri', 'riapri')->name('riapri');
        Route::get('atti/{atto}/pdf', 'pdf')->name('pdf');
    });

    Route::controller(DocumentoController::class)->prefix('documenti')->name('documenti.')->group(function () {
        Route::post('{di}/{id}', 'store')->name('store')->whereIn('di', ['progetto', 'mobilita', 'partecipante', 'candidatura'])->whereNumber('id');
        Route::get('{documento}', 'show')->name('show');
        Route::delete('{documento}', 'destroy')->name('destroy');
    });

    Route::prefix('avvisi')->name('avvisi.')->controller(AvvisoController::class)->group(function () {
        Route::get('{avviso}', 'show')->name('show');
        Route::get('{avviso}/modifica', 'edit')->name('edit');
        Route::put('{avviso}', 'update')->name('update');
        Route::delete('{avviso}', 'destroy')->name('destroy');
        Route::post('{avviso}/fase/{fase}', 'fase')->name('fase')->whereIn('fase', ['pubblica', 'graduatoria', 'rivedi', 'definitiva']);
        Route::post('{avviso}/candida', 'candida')->name('candida');
        Route::get('{avviso}/pdf', 'pdf')->name('pdf');
        Route::get('{avviso}/graduatoria', 'graduatoria')->name('graduatoria');
    });
    Route::prefix('candidature')->name('candidature.')->controller(AvvisoController::class)->group(function () {
        Route::post('{candidatura}/conferma', 'conferma')->name('conferma');
        Route::post('{candidatura}/rinuncia', 'rinuncia')->name('rinuncia');
        Route::put('{candidatura}', 'valuta')->name('valuta');
        Route::get('{candidatura}/pdf', 'candidatura')->name('pdf');
    });

    Route::prefix('etwinning')->name('etwinning.')->controller(EtwinningController::class)->middleware('can:vede-erasmus')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:gestisce-erasmus')->group(function () {
            Route::post('docenti', 'docente')->name('docenti');
            Route::put('docenti/{docente}', 'aggiornaDocente')->name('docenti.update');
            Route::delete('docenti/{docente}', 'eliminaDocente')->name('docenti.destroy');
            Route::post('riconoscimenti', 'riconoscimento')->name('riconoscimenti');
            Route::put('riconoscimenti/{riconoscimento}', 'aggiornaRiconoscimento')->name('riconoscimenti.update');
            Route::delete('riconoscimenti/{riconoscimento}', 'eliminaRiconoscimento')->name('riconoscimenti.destroy');
            Route::put('scuola', 'scuola')->name('scuola');
        });
    });
});
