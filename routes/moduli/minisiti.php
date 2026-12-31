<?php

use App\Http\Controllers\Minisiti as M;
use Illuminate\Support\Facades\Route;

// Pagine pubbliche: restano aperte anche se il sito della scuola è spento. I domini propri passano da DominioMinisito.
Route::get('minisiti/{slug}/{percorso?}', [M\PubblicoController::class, 'mostra'])->where(['slug' => '[a-z0-9-]+', 'percorso' => '.*'])->middleware(['utente', 'modulo:sito'])->name('minisito');

// Gestione: ogni metodo controlla il ruolo nel singolo minisito, che può essere affidato anche a uno studente.
Route::middleware(['auth', 'utente', 'modulo:sito'])->prefix('gestione-minisiti')->name('gestione-minisiti.')->group(function () {
    Route::controller(M\GestioneController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{minisito}/aspetto', 'aspetto')->name('aspetto');
        Route::put('{minisito}/aspetto', 'salvaAspetto');
        Route::get('{minisito}/menu', 'menu')->name('menu');
        Route::put('{minisito}/menu', 'salvaMenu');
        Route::put('{minisito}/stato', 'stato')->name('stato');
        Route::middleware('can:sito')->group(function () {
            Route::post('/', 'crea')->name('crea');
            Route::get('{minisito}/indirizzo', 'indirizzo')->name('indirizzo');
            Route::put('{minisito}/indirizzo', 'salvaIndirizzo');
            Route::post('{minisito}/verifica', 'verifica')->middleware('throttle:10,1')->name('verifica');
            Route::put('{minisito}/dominio-principale', 'principale')->name('principale');
            Route::put('{minisito}/sospeso', 'sospendi')->name('sospendi');
            Route::delete('{minisito}', 'elimina')->name('elimina');
            Route::post('{minisito}/ripristina', 'ripristina')->withTrashed()->name('ripristina');
        });
    });
    Route::controller(M\PersoneController::class)->prefix('{minisito}/persone')->name('persone')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'aggiungi')->name('.aggiungi');
        Route::put('studenti', 'studenti')->middleware('can:sito')->name('.studenti');
        Route::put('{persona}', 'cambia')->name('.cambia');
        Route::delete('{persona}', 'togli')->name('.togli');
    });
    Route::controller(M\FileController::class)->prefix('{minisito}')->group(function () {
        Route::get('immagini', 'immagini')->name('immagini');
        Route::post('immagini', 'caricaImmagini');
        Route::get('file', 'file')->name('file');
        Route::post('file', 'caricaFile');
        Route::put('file/{file}', 'aggiorna')->name('file.aggiorna');
        Route::delete('file/{file}', 'elimina')->name('file.elimina');
        Route::get('scegli-immagine', 'scegli')->name('scegli');
        Route::get('elenchi/collegamenti', 'collegamenti')->name('collegamenti');
        Route::post('carica', 'daEditor')->middleware('throttle:60,1')->name('carica');
    });
    Route::controller(M\ImpaginatoreController::class)->prefix('{minisito}/impaginatore')->group(function () {
        Route::get('/', 'index')->name('impaginatore');
        Route::post('/', 'crea')->name('impaginatore.crea');
        Route::get('articoli', 'articoli')->name('impaginatore.articoli');
        Route::get('giochi', 'giochi')->name('impaginatore.giochi');
        Route::post('gioco', 'gioco')->middleware('throttle:60,1')->name('impaginatore.gioco');
        Route::get('{impaginato}', 'apri')->whereNumber('impaginato')->name('impaginatore.apri');
        Route::put('{impaginato}', 'salva')->name('impaginatore.salva');
        Route::get('{impaginato}/pdf', 'pdf')->middleware('throttle:30,1')->name('impaginatore.pdf');
        Route::post('{impaginato}/pubblica', 'pubblica')->middleware('throttle:10,1')->name('impaginatore.pubblica');
        Route::post('{impaginato}/duplica', 'duplica')->name('impaginatore.duplica');
        Route::delete('{impaginato}', 'elimina')->name('impaginatore.elimina');
    });
    Route::controller(M\GiochiController::class)->prefix('{minisito}/giochi')->group(function () {
        Route::get('/', 'index')->name('giochi');
        Route::post('/', 'crea')->name('giochi.crea');
        Route::post('genera', 'genera')->middleware('throttle:60,1')->name('giochi.genera');
        Route::get('{gioco}', 'apri')->whereNumber('gioco')->name('giochi.apri');
        Route::put('{gioco}', 'salva')->name('giochi.salva');
        Route::get('{gioco}/pdf', 'pdf')->middleware('throttle:30,1')->name('giochi.pdf');
        Route::post('{gioco}/stato', 'stato')->name('giochi.stato');
        Route::post('{gioco}/duplica', 'duplica')->name('giochi.duplica');
        Route::delete('{gioco}', 'elimina')->name('giochi.elimina');
    });
    Route::controller(M\EsportaController::class)->prefix('{minisito}/esporta')->group(function () {
        Route::get('/', 'index')->name('esporta');
        Route::post('{formato}', 'scarica')->whereIn('formato', ['zip', 'wordpress'])->middleware('throttle:10,1')->name('esporta.scarica');
    });
    Route::controller(M\ImportaController::class)->prefix('{minisito}/importa')->group(function () {
        Route::get('/', 'index')->name('importa');
        Route::post('/', 'crea')->middleware('throttle:10,1')->name('importa.crea');
        Route::get('{importazione}', 'mostra')->name('importa.mostra');
        Route::post('{importazione}/avanza', 'avanza')->name('importa.avanza');
        Route::post('{importazione}/avvia', 'avvia')->name('importa.avvia');
        Route::post('{importazione}/cerca', 'cerca')->name('importa.cerca');
        Route::post('{importazione}/ferma', 'ferma')->name('importa.ferma');
        Route::post('{importazione}/pubblica', 'pubblica')->name('importa.pubblica');
        Route::delete('{importazione}', 'elimina')->name('importa.elimina');
    });
    Route::controller(M\ContenutiController::class)->prefix('{minisito}')->group(function () {
        Route::get('/', 'index')->name('show');
        Route::get('nuovo/{tipo}', 'nuovo')->whereIn('tipo', ['pagina', 'notizia', 'numero'])->name('nuovo');
        Route::post('contenuti/{tipo}', 'crea')->whereIn('tipo', ['pagina', 'notizia', 'numero'])->name('contenuti.crea');
        Route::get('contenuti/{contenuto}', 'modifica')->whereNumber('contenuto')->name('contenuti.modifica');
        Route::put('contenuti/{contenuto}', 'aggiorna')->name('contenuti.aggiorna');
        Route::post('contenuti/{contenuto}/proposta', 'proposta')->name('contenuti.proposta');
        Route::post('contenuti/{contenuto}/stato', 'stato')->name('contenuti.stato');
        Route::post('contenuti/{contenuto}/versione', 'versione')->name('contenuti.versione');
        Route::delete('contenuti/{contenuto}', 'elimina')->name('contenuti.elimina');
        Route::post('contenuti/{contenuto}/ripristina', 'ripristina')->withTrashed()->name('contenuti.ripristina');
    });
});
