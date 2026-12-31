<?php

use App\Http\Controllers\Protocollo\PubblicazioneController;
use App\Http\Controllers\Sito as S;
use App\Services\SitoAperto;
use Illuminate\Support\Facades\Route;

// Sito pubblico della scuola. "utente" vale anche qui: chi ha fatto l'accesso resta soggetto ai controlli del registro.
Route::middleware(['utente', 'sito'])->controller(S\SitoController::class)->group(function () {
    Route::get('sito', 'home')->name('sito.home');
    foreach (config('sito.tipi') as $tipo => $t) {
        Route::get($t['percorso'].'/{slug}', 'scheda')->where('slug', '[a-z0-9-]+')->defaults('tipo', $tipo)->name("sito.$tipo");
    }
    foreach (config('sito.sezioni') as $k => [$nome, $url]) {
        Route::get($url, 'sezione')->defaults('sezione', $k)->name("sito.sezione.$k");
    }
    foreach (['luogo', 'persona', 'struttura', 'notizia', 'percorso', 'scheda', 'progetto', 'documento'] as $tipo) {
        Route::get(config("sito.tipi.$tipo.percorso"), 'elenco')->defaults('tipo', $tipo)->name("sito.elenco.$tipo");
    }
    Route::get('la-scuola/numeri', 'numeri')->name('sito.numeri');
    Route::get('servizi/personale', 'servizi')->defaults('per', 'personale')->name('sito.servizi.personale');
    Route::get('servizi/famiglie', 'servizi')->defaults('per', 'famiglie')->name('sito.servizi.famiglie');
    Route::get('novita/eventi', 'eventi')->name('sito.eventi');
    Route::get('novita/circolari', 'circolari')->name('sito.circolari');
    Route::get('novita/circolari/{circolare}', 'circolare')->whereNumber('circolare')->name('sito.circolare');
    Route::get('novita/circolari/{circolare}/allegati/{allegato}', 'allegatoCircolare')->name('sito.circolare.allegato');
    Route::get('novita/circolari/{circolare}/pdf', 'pdfCircolare')->middleware('throttle:30,1')->name('sito.circolare.pdf');
    Route::get('didattica/attivita/{attivita}', 'attivita')->whereNumber('attivita')->name('sito.attivita');
    Route::get('albo-online', 'albo')->name('sito.albo');
    Route::get('atti/{pubblicazione}/{documento}', [PubblicazioneController::class, 'file'])->whereNumber(['pubblicazione', 'documento'])->middleware('throttle:60,1')->name('sito.atto');
    Route::get('amministrazione-trasparente/{voce?}', 'trasparenza')->where('voce', '[a-z0-9-]+')->name('sito.trasparenza');
    Route::get('argomenti', 'argomenti')->name('sito.argomenti');
    Route::get('argomenti/{slug}', 'argomento')->name('sito.argomento');
    Route::get('ricerca', 'ricerca')->middleware('throttle:60,1')->name('sito.ricerca');
    Route::get('minisiti', 'minisiti')->name('sito.minisiti');
    Route::view('accessibilita', 'sito.accessibilita')->name('sito.accessibilita');
    Route::get('contatti/{slug}', [S\ContattoController::class, 'mostra'])->where('slug', '[a-z0-9-]+')->name('sito.contatto');
    Route::post('contatti/{slug}', [S\ContattoController::class, 'invia'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,5')->name('sito.contatto.invia');
});

// Il sito letto da altri programmi: solo ciò che è già pubblico.
Route::middleware(['utente', 'sito', 'throttle:120,1'])->controller(S\ApertoController::class)->group(function () {
    Route::get('sitemap.xml', 'mappa')->name('sito.mappa');
    Route::get('feed', 'feed')->name('sito.feed');
    Route::get('feed/{quale}', 'feed')->whereIn('quale', array_keys(SitoAperto::FEED))->name('sito.feed.uno');
    Route::get('feed/argomenti/{slug}', 'argomento')->name('sito.feed.argomento');
    Route::get('eventi.ics', 'calendario')->name('sito.calendario');
    Route::get('dati', 'dati')->name('sito.dati');
    Route::get('dati/{cosa}.json', 'json')->whereIn('cosa', array_keys(SitoAperto::DATI))->name('sito.dati.json');
});
Route::get('robots.txt', [S\ApertoController::class, 'robots'])->name('robots');

// Fuori dal controllo "sito": i file dei minisiti si vedono anche se il sito è spento (decide il controller).
Route::middleware('utente')->controller(S\SitoController::class)->group(function () {
    Route::get('file/{file}/{nome}', 'file')->whereNumber('file')->name('sito.file');
    Route::get('miniature/{file}', 'miniatura')->whereNumber('file')->name('sito.miniatura');
});

// Messaggi arrivati dai moduli di contatto: li apre solo chi li riceve, anche senza permesso Web.
Route::middleware(['auth', 'utente', 'modulo:sito', 'can:personale'])->controller(S\MessaggiController::class)->prefix('messaggi-sito')->name('messaggi-sito.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{messaggio}', 'mostra')->whereNumber('messaggio')->name('mostra');
    Route::put('{messaggio}', 'gestito')->whereNumber('messaggio')->name('gestito');
    Route::delete('{messaggio}', 'elimina')->whereNumber('messaggio')->name('elimina');
});

// Gestione: permesso Web, oppure cura di singole pagine (lo controlla ogni metodo).
Route::middleware(['auth', 'utente', 'modulo:sito', 'can:personale'])->prefix('gestione-sito')->name('gestione-sito.')->group(function () {
    Route::controller(S\ContenutoController::class)->group(function () {
        Route::get('contenuti', 'index')->name('contenuti');
        Route::get('contenuti/nuovo/{tipo}', 'nuovo')->name('contenuti.nuovo');
        Route::post('contenuti/{tipo}', 'crea')->where('tipo', '[a-z]+')->name('contenuti.crea');
        Route::get('contenuti/{contenuto}/modifica', 'modifica')->withTrashed()->name('contenuti.modifica');
        Route::put('contenuti/{contenuto}', 'aggiorna')->name('contenuti.aggiorna');
        Route::delete('contenuti/{contenuto}', 'elimina')->name('contenuti.elimina');
        Route::post('contenuti/{contenuto}/versione', 'versione')->name('contenuti.versione');
        Route::delete('file/{file}/allegato', 'eliminaAllegato')->name('allegati.elimina');
        Route::get('elenchi/{cosa}', 'elenchi')->whereIn('cosa', ['collegamenti', 'immagini'])->name('elenchi');
        Route::get('scegli-immagine', 'scegli')->name('scegli');
        Route::post('immagini', 'carica')->middleware('throttle:60,1')->name('immagini');
        Route::middleware('can:sito')->group(function () {
            Route::post('contenuti/{contenuto}/stato', 'stato')->name('contenuti.stato');
            Route::post('contenuti/{contenuto}/ripristina', 'ripristina')->withTrashed()->name('contenuti.ripristina');
            Route::delete('contenuti/{contenuto}/definitivo', 'eliminaDefinitivo')->withTrashed()->name('contenuti.distruggi');
            Route::put('contenuti/{contenuto}/curatori', 'curatori')->name('contenuti.curatori');
        });
    });
    Route::middleware('can:sito')->controller(S\GestioneController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('home/{pagina?}', 'aree')->name('aree');
        Route::post('aree', 'creaArea')->name('aree.crea');
        Route::put('aree/{area}', 'aggiornaArea')->name('aree.aggiorna');
        Route::delete('aree/{area}', 'eliminaArea')->name('aree.elimina');
        Route::post('aree/{area}/elementi', 'creaElemento')->name('elementi.crea');
        Route::put('elementi/{elemento}', 'aggiornaElemento')->name('elementi.aggiorna');
        Route::delete('elementi/{elemento}', 'eliminaElemento')->name('elementi.elimina');
        Route::post('ordine/{cosa}', 'ordina')->whereIn('cosa', ['aree', 'elementi', 'menu'])->name('ordine');
        Route::get('menu', 'menu')->name('menu');
        Route::post('menu', 'creaVoce')->name('menu.crea');
        Route::put('menu/{voce}', 'aggiornaVoce')->name('menu.aggiorna');
        Route::delete('menu/{voce}', 'eliminaVoce')->name('menu.elimina');
        Route::get('file', 'file')->name('file');
        Route::post('file', 'caricaFile')->name('file.carica');
        Route::put('file/{file}', 'aggiornaFile')->name('file.aggiorna');
        Route::delete('file/{file}', 'eliminaFile')->withTrashed()->name('file.elimina');
        Route::post('file/{file}/ripristina', 'ripristinaFile')->withTrashed()->name('file.ripristina');
        Route::controller(S\ImmaginiController::class)->prefix('raccolta')->group(function () {
            Route::get('/', 'index')->name('raccolta');
            Route::post('/', 'carica')->name('raccolta.carica');
            Route::put('{file}', 'aggiorna')->name('raccolta.aggiorna');
        });
        Route::controller(S\TrasferimentoController::class)->prefix('trasferimento')->group(function () {
            Route::get('/', 'index')->name('trasferimento');
            Route::post('/', 'crea')->middleware('throttle:10,1')->name('trasferimento.crea');
            Route::get('{importazione}', 'mostra')->name('trasferimento.mostra');
            Route::post('{importazione}/avanza', 'avanza')->name('trasferimento.avanza');
            Route::post('{importazione}/avvia', 'avvia')->name('trasferimento.avvia');
            Route::post('{importazione}/cerca', 'cerca')->name('trasferimento.cerca');
            Route::post('{importazione}/ferma', 'ferma')->name('trasferimento.ferma');
            Route::post('{importazione}/pubblica', 'pubblica')->name('trasferimento.pubblica');
            Route::delete('{importazione}', 'elimina')->name('trasferimento.elimina');
        });
        Route::controller(S\EsportaController::class)->prefix('esporta')->group(function () {
            Route::get('/', 'index')->name('esporta');
            Route::post('{formato}', 'scarica')->whereIn('formato', ['zip', 'wordpress'])->middleware('throttle:10,1')->name('esporta.scarica');
        });
        Route::controller(S\GestioneContattiController::class)->prefix('contatti')->group(function () {
            Route::get('/', 'index')->name('contatti');
            Route::get('nuovo', 'scheda')->name('contatti.nuovo');
            Route::post('/', 'crea')->name('contatti.crea');
            Route::get('{contatto}', 'scheda')->whereNumber('contatto')->name('contatti.scheda');
            Route::put('{contatto}', 'aggiorna')->name('contatti.aggiorna');
            Route::delete('{contatto}', 'elimina')->name('contatti.elimina');
        });
        Route::get('avvisi', 'avvisi')->name('avvisi');
        Route::post('avvisi', 'creaAvviso')->name('avvisi.crea');
        Route::put('avvisi/{avviso}', 'aggiornaAvviso')->name('avvisi.aggiorna');
        Route::delete('avvisi/{avviso}', 'eliminaAvviso')->name('avvisi.elimina');
        Route::get('argomenti', 'argomenti')->name('argomenti');
        Route::put('argomenti/{argomento}', 'aggiornaArgomento')->name('argomenti.aggiorna');
        Route::delete('argomenti/{argomento}', 'eliminaArgomento')->name('argomenti.elimina');
        Route::get('controllo-accessibilita', 'accessibilita')->name('accessibilita');
        Route::get('registro', 'registro')->name('registro');
        Route::put('registro', 'salvaRegistro');
        Route::post('importa', 'importa')->name('importa');
        Route::middleware('can:dirigenza')->group(function () {
            Route::get('permessi', 'permessi')->name('permessi');
            Route::post('permessi', 'daiPermesso')->name('permessi.dai');
            Route::delete('permessi/{incarico}', 'togliPermesso')->name('permessi.togli');
        });
        Route::put('attivo', 'attiva')->middleware('can:dirigenza')->name('attiva');
    });
});
