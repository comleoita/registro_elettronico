<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\User;
use App\Models\Voto;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessiTest extends TestCase
{
    private const GESTIONE = ['accesso-atti', 'accesso-atti/nuova', 'erasmus/importi', 'erasmus/etwinning', 'erasmus/progetti/1', 'erasmus/progetti/1/conti', 'sidi', 'sidi/codici', 'sidi/elenco', 'sidi/file/frequenze', 'sidi/file/scrutini', 'sidi/file/esiti', 'sidi/prospetti', 'sidi/prospetti?quale=genitori', 'sidi/prospetti?quale=competenze', 'magazzino/articoli', 'magazzino/articoli/1', 'magazzino/movimenti', 'magazzino/richieste', 'magazzino/beni', 'magazzino/beni/1', 'magazzino/affidamenti', 'magazzino/affidamenti/nuovo?beni[]=1', 'magazzino/etichette', 'magazzino/cerca?q=penna', 'magazzino/inventario', 'magazzino/inventario/registri/1', 'magazzino/inventario/situazione', 'magazzino/inventario/discarichi', 'magazzino/inventario/discarichi/1', 'magazzino/inventario/ricognizioni', 'magazzino/inventario/segnalazioni', 'protocollo/registro', 'protocollo/nuovo', 'protocollo/fascicoli', 'certificati', 'libri/importa', 'libri/tetti', 'certificati/nuovo', 'certificati/esami', 'protocollo/impostazioni', 'protocollo/impostazioni/documenti', 'protocollo/impostazioni/titolario', 'protocollo/impostazioni/rubrica', 'protocollo/impostazioni/conservazione', 'impostazioni/nuovo-anno', 'studenti', 'studenti/create', 'studenti/1/edit', 'genitori', 'importazione/alunni', 'importazione/docenti', 'docenti', 'docenti/create', 'docenti/1', 'docenti/1/edit', 'docenti/tempo-determinato', 'cattedre', 'orario/manuale', 'orario/manuale/2', 'orario/aule', 'orario/vincoli', 'orario/attivita', 'orario/generatore', 'riunioni/tipi', 'attivita/nuova', 'supplenze', 'utenti', 'classi/create', 'classi/1/edit', 'impostazioni/materie', 'impostazioni/classi-concorso', 'moduli/tipi', 'moduli/tipi/nuovo', 'moduli/tipi/1', 'moduli/evacuazione', 'moduli/consultazioni/nuova', 'incarichi', 'incarichi/nuovo', 'classi/4/gruppi', 'cattedre/48/studenti', 'scuola-lavoro/strutture/1', 'scuola-lavoro/convenzioni/1'];

    private const DIRIGENZA = ['erasmus/progetti/nuovo', 'erasmus/progetti/1/modifica', 'impostazioni/importa', 'impostazioni/importa?da=giua', 'impostazioni/moduli', 'elezioni/nuova', 'elezioni/nuova?tipo=istituto', 'protocollo/impostazioni/dati', 'protocollo/impostazioni/persone', 'impostazioni/istituto', 'impostazioni/calendario', 'impostazioni/log', 'impostazioni/notifiche', 'impostazioni/accessi', 'scuola-lavoro/classi/2', 'scuola-lavoro/ore-minime', 'impostazioni/api', 'impostazioni/api/funzioni', 'voti/classe/1', 'documenti/fascicoli', 'documenti/fascicoli/1', 'sostegno', 'gestione-sito/raccolta', 'gestione-minisiti/2', 'gestione-minisiti/2/indirizzo'];

    private const PERSONALE = ['magazzino', 'magazzino/mie', 'magazzino/richieste/nuova', 'protocollo', 'libri', 'libri/catalogo', 'archivio', 'registro', 'registro/1', 'registro/1/argomenti', 'classi', 'classi/1', 'studenti/1', 'prospetti/1', 'prospetti/1/assenze', 'prospetti/1/periodo', 'agenda', 'scrutini', 'recuperi', 'recuperi/in-corso', 'calendario-riunioni', 'circolari/nuova', 'circolari?vista=gestite', 'competenze'];

    private const CORSI = ['corsi/da-correggere', 'corsi/griglie', 'corsi/griglie/nuova', 'corsi/domande', 'corsi/domande/nuova'];

    private const INSEGNANTE = ['colloqui', 'materiali', ...self::CORSI];

    private const DIDATTICA = ['corsi/nuovo', 'osservazioni', 'osservazioni/appunti', 'osservazioni/riepilogo/1'];

    /** @return array<string, array{string, string[], string[]}> utente, pagine consentite, pagine vietate */
    public static function ruoli(): array
    {
        $comuni = ['erasmus/mie', '', 'elezioni', 'circolari', 'password', 'orari', 'attivita', 'riunioni', 'riunioni/firma', 'riunioni/delibere', 'avvisi', 'avvisi?vista=tutti', 'profilo', 'profilo/codice', 'moduli/richieste', 'moduli/autorizzazioni', 'moduli/consultazioni'];

        return [
            'dirigente' => ['dirigente', [...$comuni, 'corsi', 'corsi?classe=1', 'corsi/1', 'corsi/elementi/2', ...self::GESTIONE, ...self::DIRIGENZA, ...self::PERSONALE, ...self::DIDATTICA, 'documenti/quadro', 'impostazioni/temi', 'impostazioni/google', 'voti', ...self::CORSI], ['colloqui', 'materiali']],
            'vicedirigente' => ['vicedirigente', [...$comuni, ...self::GESTIONE, ...self::DIRIGENZA, ...self::PERSONALE, ...self::INSEGNANTE, ...self::DIDATTICA, 'documenti', 'documenti/quadro'], ['impostazioni/temi', 'impostazioni/google']],
            'segreteria' => ['segreteria', [...$comuni, ...self::GESTIONE, ...self::PERSONALE], ['corsi', 'corsi/1', 'corsi/1/lezioni', 'corsi/1/valutazioni', 'corsi/elementi/2', 'corsi/da-fare', ...self::DIRIGENZA, ...self::INSEGNANTE, ...self::DIDATTICA, 'documenti/quadro', 'impostazioni/temi']],
            'coordinatore' => ['docente.italiano', [...$comuni, ...self::PERSONALE, ...self::INSEGNANTE, ...self::DIDATTICA, 'documenti', 'documenti/quadro', 'voti/classe/1'], [...self::GESTIONE, 'documenti/fascicoli', 'impostazioni/istituto', 'impostazioni/temi', 'voti/classe/2']],
            'docente' => ['docente.scienze', [...$comuni, 'corsi', ...self::PERSONALE, ...self::INSEGNANTE, ...self::DIDATTICA, 'documenti'], [...self::GESTIONE, ...self::DIRIGENZA, 'documenti/quadro', 'impostazioni/temi']],
            'studente' => ['studente1', [...$comuni, 'corsi', 'corsi/1', 'corsi/da-fare'], [...self::GESTIONE, ...self::DIRIGENZA, ...self::PERSONALE, ...self::INSEGNANTE, ...self::DIDATTICA, 'documenti', 'documenti/quadro']],
            'genitore' => ['genitore1', [...$comuni, 'corsi', 'corsi/1', 'corsi/da-fare'], [...self::GESTIONE, ...self::DIRIGENZA, ...self::PERSONALE, ...self::INSEGNANTE, ...self::DIDATTICA, 'documenti', 'documenti/quadro']],
        ];
    }

    #[DataProvider('ruoli')]
    public function test_pagine_per_ruolo(string $utente, array $consentite, array $vietate): void
    {
        $this->come($utente);
        foreach ($consentite as $url) {
            $this->assertSame(200, $this->get("/$url")->status(), "$utente dovrebbe vedere /$url");
        }
        foreach ($vietate as $url) {
            if ($url !== 'circolari?vista=gestite') {
                $this->assertSame(403, $this->get("/$url")->status(), "$utente non dovrebbe vedere /$url");
            }
        }
    }

    public function test_senza_accesso_si_va_al_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Accedi');
        $this->get('/inesistente')->assertNotFound()->assertSee('Pagina non trovata');
    }

    public function test_login_e_blocco_dopo_cinque_tentativi(): void
    {
        $this->post('/login', ['username' => 'dirigente', 'password' => 'Registro2026'])->assertRedirect('/');
        $this->post('/logout');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'dirigente', 'password' => 'errata'])->assertSessionHasErrors('username');
        }
        $this->post('/login', ['username' => 'dirigente', 'password' => 'Registro2026']);
        $this->assertGuest();
    }

    public function test_password_temporanea_da_cambiare(): void
    {
        $this->come('studente1')->update(['cambio_password' => true]);
        $this->get('/')->assertRedirect('/password');
        $this->put('/password', ['attuale' => 'Registro2026', 'password' => 'NuovaPassword1', 'password_confirmation' => 'NuovaPassword1'])->assertRedirect('/');
        $this->get('/')->assertOk();
    }

    public function test_la_famiglia_vede_solo_i_propri_figli(): void
    {
        $this->come('genitore1');
        foreach (['voti', 'assenze', 'agenda', 'lezioni', 'note', 'materiali', 'scrutini', 'documenti', 'colloqui'] as $s) {
            $this->get("/famiglia/1/$s")->assertOk();
            $this->get("/famiglia/13/$s")->assertOk();
            $this->get("/famiglia/2/$s")->assertForbidden();
        }
        $this->come('studente2');
        $this->get('/famiglia/2/voti')->assertOk();
        $this->get('/famiglia/1/voti')->assertForbidden();
    }

    public function test_contratto_scaduto_blocca_l_accesso(): void
    {
        $this->come('docente.supplente');
        $this->get('/registro')->assertOk();
        Docente::firstWhere('cognome', 'Rizzi')->contratti()->update(['al' => '2026-12-09']);
        $this->get('/registro')->assertRedirect('/login');
        $this->post('/login', ['username' => 'docente.supplente', 'password' => 'Registro2026'])->assertSessionHasErrors('username');
    }

    public function test_solo_il_dirigente_cambia_tema(): void
    {
        $this->come('vicedirigente');
        $this->put('/impostazioni/temi', ['tema' => 'bootstrap-italia'])->assertForbidden();
        $this->come('dirigente');
        $this->put('/impostazioni/temi', ['tema' => 'inesistente'])->assertSessionHasErrors('tema');
        $this->put('/impostazioni/temi', ['tema' => 'bootstrap-italia'])->assertSessionHasNoErrors();
        $this->assertSame('bootstrap-italia', impostazione('tema'));
    }

    public function test_la_segreteria_non_tocca_le_utenze_della_dirigenza(): void
    {
        $this->come('segreteria');
        $dirigente = User::firstWhere('username', 'dirigente');
        $this->post("/utenti/{$dirigente->id}/password")->assertForbidden();
        $this->post('/utenti', ['cognome' => 'X', 'nome' => 'Y', 'codice_fiscale' => $this->fiscale('X', 'Y', '1970-01-01'), 'ruolo' => 'dirigente'])->assertForbidden();
        $this->post("/utenti/{$dirigente->id}/attiva")->assertForbidden();
        $studente = User::firstWhere('username', 'studente1');
        $this->post("/utenti/{$studente->id}/password")->assertSessionHas('credenziali');
        $this->assertTrue($studente->fresh()->cambio_password);
    }

    public function test_dirigente_non_inserisce_voti_e_segreteria_non_li_vede(): void
    {
        $c = Cattedra::first();
        $this->come('dirigente');
        $this->get("/voti/{$c->id}")->assertOk();
        $this->post("/voti/{$c->id}", ['data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 100, 'voti' => [1 => '7']])->assertForbidden();
        $this->come('segreteria');
        $this->get("/voti/{$c->id}")->assertForbidden();
    }

    public function test_pagine_di_dettaglio(): void
    {
        $periodo = Periodo::first();
        $c = Cattedra::whereHas('docente', fn ($q) => $q->where('cognome', 'Manzi'))->first();
        $this->come('docente.italiano');
        $this->get("/voti/{$c->id}")->assertOk();
        $this->get('/voti/voce/'.Voto::where('materia_id', $c->materia_id)->where('classe_id', $c->classe_id)->value('id'))->assertOk();
        $this->get('/voti/voce/'.Voto::where('materia_id', '!=', $c->materia_id)->whereHas('docente', fn ($q) => $q->where('cognome', 'Volpi'))->value('id'))->assertForbidden();
        Scrutinio::firstOrCreate(['classe_id' => $c->classe_id, 'periodo_id' => $periodo->id]);
        $this->get("/scrutini/proposte/{$c->id}/{$periodo->id}")->assertOk();
        $this->get('/agenda/'.EventoAgenda::where('autore_id', auth()->id())->value('id'))->assertOk();
        $this->get('/circolari/'.Circolare::value('id'))->assertOk();
        $this->come('segreteria');
        $this->get('/circolari/1')->assertOk();
        $this->assertGreaterThan(0, Alunno::count() + Classe::count());
    }
}
