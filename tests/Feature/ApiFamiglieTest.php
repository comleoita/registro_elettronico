<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AttivitaSostegno;
use App\Models\Autorizzazione;
use App\Models\Avviso;
use App\Models\Circolare;
use App\Models\Consultazione;
use App\Models\Corsi\Elemento;
use App\Models\DisponibilitaColloquio;
use App\Models\Elezioni\Elezione;
use App\Models\EventoPresenza;
use App\Models\Modulo;
use App\Models\Nota;
use App\Models\Richiesta;
use App\Models\Scrutinio;
use App\Models\User;
use App\Models\Voto;
use App\Support\Campi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\ApiTestCase;

class ApiFamiglieTest extends ApiTestCase
{
    private const SEZIONI = ['voti', 'assenze', 'agenda', 'lezioni', 'sostegno', 'note', 'materiali', 'documenti', 'scrutini', 'colloqui'];

    public function test_profilo_e_figli(): void
    {
        $r = $this->api('genitore1', 'GET', 'io')->assertOk();
        $this->assertSame([1, 13], collect($r->json('dati.alunni'))->pluck('id')->sort()->values()->all());
        $this->assertSame(['famiglia'], $r->json('dati.gruppi'));
        $this->assertSame([1], collect($this->api('studente1', 'GET', 'io')->json('dati.alunni'))->pluck('id')->all());
        $this->assertStringNotContainsString('codice_fiscale', $r->getContent());
        $this->api('genitore1', 'GET', 'istituto')->assertOk()->assertJsonPath('dati.periodi.0.nome', 'Primo quadrimestre');
    }

    /** Nessuno legge i dati di uno studente che non è suo, e il personale non usa le rotte delle famiglie. */
    public function test_ogni_sezione_solo_per_i_propri_studenti(): void
    {
        foreach (self::SEZIONI as $s) {
            $this->api('genitore1', 'GET', "alunni/1/$s")->assertOk();
            $this->api('genitore1', 'GET', "alunni/13/$s")->assertOk();
            $this->errore($this->api('genitore1', 'GET', "alunni/2/$s"), 403, 'non_consentito');
            $this->api('studente1', 'GET', "alunni/1/$s")->assertOk();
            $this->errore($this->api('studente1', 'GET', "alunni/2/$s"), 403, 'non_consentito');
            foreach (['docente.italiano', 'segreteria', 'dirigente'] as $u) {
                $this->errore($this->api($u, 'GET', "alunni/1/$s"), 403, 'non_consentito');
            }
        }
        $this->errore($this->api('genitore1', 'GET', 'alunni/99999/voti'), 404, 'non_trovato');
    }

    public function test_voti_senza_note_interne(): void
    {
        Voto::where('alunno_id', 1)->first()->update(['nota_interna' => 'SOLO-DOCENTI', 'commento' => 'Buon lavoro']);
        $r = $this->api('genitore1', 'GET', 'alunni/1/voti')->assertOk();
        $this->assertStringContainsString('Buon lavoro', $r->getContent());
        $this->assertStringNotContainsString('SOLO-DOCENTI', $r->getContent());
        $suoi = collect($r->json('dati'))->flatMap(fn ($p) => collect($p['materie'])->flatMap(fn ($m) => array_column($m['voti'], 'id')));
        $this->assertSame(Voto::where('alunno_id', 1)->pluck('id')->sort()->values()->all(), $suoi->sort()->values()->all());
    }

    public function test_note_annullate_e_di_altri_non_si_vedono(): void
    {
        $autore = User::firstWhere('username', 'docente.italiano')->id;
        $crea = fn (?int $alunno, string $testo, $annullata = null) => Nota::create(['alunno_id' => $alunno, 'classe_id' => 1, 'autore_id' => $autore, 'data' => '2026-12-09', 'tipo' => 'didattica', 'testo' => $testo, 'annullata_il' => $annullata]);
        $crea(1, 'NOTA-MIA');
        $crea(2, 'NOTA-DI-UN-ALTRO');
        $crea(1, 'NOTA-ANNULLATA', now());
        $t = $this->api('genitore1', 'GET', 'alunni/1/note')->assertOk()->getContent();
        $this->assertStringContainsString('NOTA-MIA', $t);
        $this->assertStringNotContainsString('NOTA-DI-UN-ALTRO', $t);
        $this->assertStringNotContainsString('NOTA-ANNULLATA', $t);
    }

    public function test_sostegno_solo_cio_che_i_genitori_possono_leggere(): void
    {
        $visibile = AttivitaSostegno::where('visibile_famiglia', true)->first();
        $a = Alunno::find($visibile->alunno_id);
        $genitore = $a->genitori->first()->user->username;
        $r = $this->api($genitore, 'GET', "alunni/$a->id/sostegno")->assertOk();
        $this->assertSame([$visibile->testo], array_column($r->json('dati'), 'testo'));
        $this->assertSame([], $this->api($a->user->username, 'GET', "alunni/$a->id/sostegno")->json('dati'));
        // L'orario non rivela le ore di sostegno alla famiglia; il personale le vede.
        $classe = $a->classe->id;
        $sigle = fn ($chi) => collect($this->api($chi, 'GET', "orario/classe/$classe")->assertOk()->json('dati.lezioni'))->pluck('materia.nome')->unique()->all();
        $this->assertNotContains('Sostegno', $sigle($genitore));
        $this->assertContains('Sostegno', $sigle('docente.lettere'));
        $docente = User::firstWhere('username', 'docente.sostegno')->docente->id;
        $this->errore($this->api($genitore, 'GET', "orario/docente/$docente"), 404, 'non_trovato');
        $this->api('docente.lettere', 'GET', "orario/docente/$docente")->assertOk();
    }

    public function test_giustificazioni(): void
    {
        $e = EventoPresenza::create(['alunno_id' => 1, 'classe_id' => 1, 'data' => '2026-12-07', 'tipo' => 'assenza']);
        $this->errore($this->api('genitore2', 'POST', "assenze/$e->id/giustifica", ['motivazione' => 'x']), 403, 'non_consentito');
        // Lo studente minorenne non si giustifica da solo.
        $this->assertFalse($this->api('studente1', 'GET', 'alunni/1/assenze')->json('dati.puo_giustificare'));
        $this->errore($this->api('studente1', 'POST', "assenze/$e->id/giustifica", ['motivazione' => 'x']), 403, 'non_consentito');
        $this->errore($this->api('genitore1', 'POST', "assenze/$e->id/giustifica"), 422, 'dati_non_validi')->assertJsonStructure(['errore' => ['campi' => ['motivazione']]]);
        $this->api('genitore1', 'POST', "assenze/$e->id/giustifica", ['motivazione' => 'Motivi di famiglia'])->assertOk();
        $this->assertTrue($e->fresh()->giustificata());
        $evento = collect($this->api('genitore1', 'GET', 'alunni/1/assenze')->json('dati.eventi'))->firstWhere('id', $e->id);
        $this->assertSame([true, 'Motivi di famiglia'], [$evento['giustificata'], $evento['motivazione']]);
    }

    public function test_colloqui(): void
    {
        $d = DisponibilitaColloquio::where('data', '>', today())->first();
        $this->errore($this->api('genitore2', 'POST', "alunni/1/colloqui/$d->id"), 403, 'non_consentito');
        $this->api('genitore1', 'POST', "alunni/1/colloqui/$d->id", ['messaggio' => 'Vorrei parlare di matematica'])->assertOk();
        $r = $this->api('genitore1', 'GET', 'alunni/1/colloqui')->json('dati');
        $p = $r['prenotazioni'][0]['id'];
        $this->errore($this->api('genitore2', 'DELETE', "colloqui/prenotazioni/$p"), 403, 'non_consentito');
        // Il docente la vede fra le sue, un altro docente no.
        $this->assertStringContainsString('Vorrei parlare', $this->api('docente.matematica', 'GET', 'colloqui')->assertOk()->getContent());
        $this->assertStringNotContainsString('Vorrei parlare', $this->api('docente.italiano', 'GET', 'colloqui')->getContent());
        $this->errore($this->api('docente.italiano', 'PUT', "colloqui/prenotazioni/$p", ['esito' => 'x']), 403, 'non_consentito');
        $this->errore($this->api('docente.italiano', 'DELETE', "colloqui/$d->id"), 403, 'non_consentito');
        $this->api('docente.matematica', 'PUT', "colloqui/prenotazioni/$p", ['esito' => 'Svolto'])->assertOk();
        $this->api('genitore1', 'DELETE', "colloqui/prenotazioni/$p")->assertOk();
        $this->errore($this->api('genitore1', 'POST', 'colloqui', []), 403, 'non_consentito');
        $this->errore($this->api('docente.matematica', 'POST', 'colloqui', ['data' => '2026-12-01']), 422, 'dati_non_validi');
        $this->api('docente.matematica', 'POST', 'colloqui', ['data' => '2026-12-21', 'inizio' => '15:00', 'fine' => '16:00', 'posti' => 2, 'modalita' => 'presenza', 'ripeti' => 1])->assertOk();
    }

    public function test_circolari_e_avvisi(): void
    {
        $mia = User::firstWhere('username', 'genitore1')->circolari()->whereNotNull('pubblicata_il')->first();
        $altrui = Circolare::whereNotNull('pubblicata_il')->whereDoesntHave('destinatari', fn ($q) => $q->where('users.username', 'genitore1'))->first();
        $this->assertNotNull($altrui);
        $this->api('genitore1', 'GET', 'circolari')->assertOk();
        $this->api('genitore1', 'GET', "circolari/$mia->id")->assertOk()->assertJsonPath('dati.id', $mia->id);
        $this->assertNotNull(User::firstWhere('username', 'genitore1')->circolari()->find($mia->id)->pivot->letta_il);
        foreach (['', '/pdf'] as $x) {
            $this->errore($this->api('genitore1', 'GET', "circolari/$altrui->id$x"), 403, 'non_consentito');
        }
        $this->errore($this->api('genitore1', 'GET', 'circolari/gestite'), 403, 'non_consentito');
        $this->errore($this->api('genitore1', 'POST', 'circolari', ['titolo' => 'x']), 403, 'non_consentito');
        $this->assertStringStartsWith('%PDF', $this->api('genitore1', 'GET', "circolari/$mia->id/pdf")->assertOk()->getContent());

        $avvisi = $this->api('genitore1', 'GET', 'avvisi')->assertOk();
        $this->assertGreaterThan(0, $avvisi->json('meta.totale'));
        $id = $avvisi->json('dati.0.id');
        $this->api('studente1', 'POST', 'avvisi/letti', ['avvisi' => [$id]]);
        $this->assertNull(Avviso::find($id)->letto_il, 'Un altro non può segnare i miei avvisi.');
        $this->api('genitore1', 'POST', 'avvisi/letti', ['avvisi' => [$id]])->assertOk();
        $this->assertNotNull(Avviso::find($id)->letto_il);
        $this->api('genitore1', 'POST', 'avvisi/letti')->assertOk();
        $this->assertSame(0, $this->api('genitore1', 'GET', 'io')->json('dati.avvisi_da_leggere'));
    }

    public function test_pagella_solo_se_pubblicata(): void
    {
        $s = Scrutinio::firstOrCreate(['classe_id' => 1, 'periodo_id' => 1]);
        $this->assertSame([], $this->api('genitore1', 'GET', 'alunni/1/documenti')->json('dati.pagelle'));
        $this->errore($this->api('genitore1', 'GET', "pagelle/$s->id/1/pdf"), 403, 'non_consentito');
        $s->update(['stato' => 'chiuso', 'pubblicato_il' => now(), 'chiuso_il' => now()]);
        $r = $this->api('genitore1', 'GET', 'alunni/1/documenti')->json('dati.pagelle');
        $this->assertCount(1, $r);
        $this->assertStringContainsString('/api/v1/pagelle/', $r[0]['url']);
        $this->errore($this->api('genitore2', 'GET', "pagelle/$s->id/1/pdf"), 403, 'non_consentito');
        $this->errore($this->con(null, 'GET', $r[0]['url']), 401, 'token_mancante');
    }

    public function test_richieste(): void
    {
        $this->api('genitore1', 'GET', 'richieste')->assertOk();
        $moduli = $this->api('genitore1', 'GET', 'richieste/moduli')->assertOk()->json('dati');
        $m = Modulo::find(collect($moduli)->firstWhere('codice', 'uscita')['id'] ?? $moduli[0]['id']);
        $this->assertStringNotContainsString('Ferie', json_encode($moduli), 'I moduli del personale non si mostrano alle famiglie.');
        $d = $this->api('genitore1', 'GET', "richieste/moduli/$m->id")->assertOk()->json('dati');
        $this->assertSame([1, 13], collect($d['studenti'])->pluck('id')->sort()->values()->all());
        $this->errore($this->api('genitore1', 'POST', "richieste/moduli/$m->id", ['alunno_id' => 2]), 422, 'dati_non_validi');
        $prima = Richiesta::count();
        $r = $this->api('genitore1', 'POST', "richieste/moduli/$m->id", ['alunno_id' => 1, 'dal' => '2026-12-14', 'ora' => 4, 'risposte' => collect($d['campi'])->mapWithKeys(fn ($c) => [$c['id'] => match ($c['tipo']) {
            'scelta' => $c['opzioni'][0] ?? '', 'sino' => 'si', 'dichiarazione' => '1', 'data' => '2026-12-14', 'ora' => '11:00', 'numero' => 1, default => 'Visita medica'
        }])->all()]);
        $this->assertTrue($r->isOk(), $r->getContent());
        $this->assertSame($prima + 1, Richiesta::count());
        $id = $r->json('dati.id') ?? Richiesta::latest('id')->value('id');
        $this->api('genitore1', 'GET', "richieste/$id")->assertOk()->assertJsonPath('dati.annullabile', true)->assertJsonPath('dati.decidibile', false);
        $this->errore($this->api('genitore2', 'GET', "richieste/$id"), 403, 'non_consentito');
        $this->errore($this->api('genitore2', 'POST', "richieste/$id/annulla"), 403, 'non_consentito');
        $this->errore($this->api('genitore1', 'POST', "richieste/$id/decisione", ['esito' => 'accolta']), 403, 'non_consentito');
        $this->errore($this->api('genitore1', 'GET', 'richieste/da-gestire'), 403, 'non_consentito');
        $this->api('genitore1', 'POST', "richieste/$id/annulla")->assertOk();
    }

    public function test_autorizzazioni(): void
    {
        $a = Autorizzazione::whereNotNull('pubblicata_il')->whereNull('annullata_il')->get()->first(fn ($x) => $x->aperta());
        $s = $a->alunni->first(fn ($x) => ! in_array($x->id, [1, 13], true));
        $genitore = $s->genitori->first()->user->username;
        $r = $this->api($genitore, 'GET', "autorizzazioni/$a->id")->assertOk();
        $altri = $a->alunni->where('id', '!=', $s->id)->take(3);
        foreach ($altri as $altro) {
            $this->assertStringNotContainsString($altro->nominativo, $r->getContent());
        }
        $this->errore($this->api($genitore, 'POST', "autorizzazioni/$a->id/risposta", ['alunno_id' => $altri->first()->id, 'esito' => true]), 403, 'non_consentito');
        $this->errore($this->api($genitore, 'POST', "autorizzazioni/$a->id/risposta", ['alunno_id' => $s->id]), 422, 'dati_non_validi');
        $this->api($genitore, 'POST', "autorizzazioni/$a->id/risposta", ['alunno_id' => $s->id, 'esito' => false, 'nota' => 'NOTA-PRIVATA'])->assertOk();
        $r = $this->api($genitore, 'GET', "autorizzazioni/$a->id");
        $this->assertSame('negato', $r->json('dati.studenti.0.esito'));
        $this->assertStringContainsString('NOTA-PRIVATA', $this->api('dirigente', 'GET', "uscite/$a->id")->assertOk()->getContent());
        $this->errore($this->api($genitore, 'GET', 'uscite'), 403, 'non_consentito');
        $this->errore($this->api('dirigente', 'GET', "autorizzazioni/$a->id"), 403, 'non_consentito');
    }

    public function test_consultazioni_anonime(): void
    {
        $c = Consultazione::first()->replicate(['pubblicata_il', 'chiusa_il', 'consolidata'])->fill(['apre' => today(), 'chiude' => today()->addDays(5)]);
        $c->save();
        $c->pubblica($c->calcolaDestinatari());
        $this->assertTrue($c->anonima && $c->fresh()->aperta());
        $chi = 'genitore1';
        $r = $this->api($chi, 'GET', "consultazioni/$c->id");
        $this->assertNull($r->json('dati.destinatari'), 'Quanti hanno risposto lo sa solo chi gestisce.');
        $this->errore($this->api($chi, 'POST', "consultazioni/$c->id/risposte", ['risposte' => []]), 422, 'dati_non_validi');
        $risposte = collect(Campi::normalizza($c->domande))->mapWithKeys(fn ($d) => [$d['id'] => match ($d['tipo']) {
            'multipla' => [$d['opzioni'][0]], 'scelta' => $d['opzioni'][0], 'sino' => 'si', 'scala5', 'scala10', 'numero' => 3, 'dichiarazione' => '1', 'data' => '2026-12-14', 'ora' => '11:00', default => 'Testo'
        }])->all();
        $this->api($chi, 'POST', "consultazioni/$c->id/risposte", ['risposte' => $risposte])->assertOk();
        $this->assertContains($this->api($chi, 'POST', "consultazioni/$c->id/risposte", ['risposte' => $risposte])->status(), [403, 422]);
        $this->errore($this->api($chi, 'GET', 'consultazioni/gestite'), 403, 'non_consentito');
    }

    public function test_classe_virtuale(): void
    {
        $e = Elemento::where('tipo', 'compito')->where('da_consegnare', true)->pubblicati()->get()->first(fn ($x) => $x->aperto() && ! $x->consegne()->exists()) ?? Elemento::where('tipo', 'compito')->pubblicati()->get()->first(fn ($x) => $x->aperto());
        $a = $e->alunni()->first(fn ($x) => ! $e->consegne()->where('alunno_id', $x->id)->exists());
        [$studente, $genitore] = [$a->user->username, $a->genitori->first()->user->username];
        $this->api($studente, 'GET', 'corsi')->assertOk();
        $this->api($studente, 'GET', "corsi/elementi/$e->id")->assertOk()->assertJsonPath('dati.lavoro.puo_consegnare', true)->assertJsonPath('dati.lavori', null);
        $this->api($studente, 'POST', "corsi/elementi/$e->id/consegna", ['azione' => 'bozza', 'testo' => '<p>LAVORO-IN-CORSO</p><script>x</script>'])->assertOk();

        // La bozza la legge solo lo studente.
        $t = $this->api($studente, 'GET', "corsi/elementi/$e->id")->getContent();
        $this->assertStringContainsString('LAVORO-IN-CORSO', $t);
        $this->assertStringNotContainsString('<script', $t);
        $this->assertStringNotContainsString('LAVORO-IN-CORSO', $this->api($genitore, 'GET', "corsi/elementi/$e->id")->assertOk()->getContent());
        $docente = $e->corso->docenti()->first()->user->username;
        $lavori = $this->api($docente, 'GET', "corsi/elementi/$e->id")->assertOk()->json('dati.lavori');
        $this->assertSame('da_fare', collect($lavori)->firstWhere('studente.id', $a->id)['stato']);

        $this->errore($this->api($genitore, 'POST', "corsi/elementi/$e->id/consegna", ['azione' => 'consegna', 'testo' => 'x']), 403, 'non_consentito');
        $this->api($studente, 'POST', "corsi/elementi/$e->id/consegna", ['azione' => 'consegna', 'testo' => 'Finito'], ['allegati' => [UploadedFile::fake()->create('quaderno.pdf', 20, 'application/pdf')]])->assertOk();
        $file = $this->api($studente, 'GET', "corsi/elementi/$e->id")->assertJsonPath('dati.lavoro.stato', 'consegnata')->json('dati.lavoro.allegati.0.url');
        $this->api($studente, 'GET', $file)->assertOk();
        $altro = $e->alunni()->firstWhere('id', '!=', $a->id)->user->username;
        $this->errore($this->api($altro, 'GET', $file), 403, 'non_consentito');
        $this->errore($this->api($studente, 'POST', "corsi/elementi/$e->id/consegna", ['azione' => 'consegna', 'testo' => 'x'], ['allegati' => [UploadedFile::fake()->create('virus.exe', 5)]]), 422, 'dati_non_validi');
        $this->api($studente, 'POST', "corsi/elementi/$e->id/ritira")->assertOk();

        $this->api($studente, 'POST', "corsi/elementi/$e->id/messaggi/$a->id", ['testo' => 'DOMANDA-PRIVATA'])->assertOk();
        $this->assertStringNotContainsString('DOMANDA-PRIVATA', $this->api($genitore, 'GET', "corsi/elementi/$e->id")->getContent());
        $this->assertStringNotContainsString('DOMANDA-PRIVATA', $this->api($altro, 'GET', "corsi/elementi/$e->id")->getContent());
        $this->errore($this->api($altro, 'POST', "corsi/elementi/$e->id/messaggi/$a->id", ['testo' => 'x']), 403, 'non_consentito');
        // Chi non è nel corso, e la segreteria, restano fuori.
        $fuori = Alunno::whereNotIn('id', $e->corso->alunni()->pluck('id'))->whereHas('user')->first()->user->username;
        foreach ([$fuori, 'segreteria'] as $u) {
            foreach (['', '/annunci', '/lezioni', '/compiti'] as $x) {
                $this->errore($this->api($u, 'GET', "corsi/$e->corso_id$x"), 403, 'non_consentito');
            }
            $this->errore($this->api($u, 'GET', "corsi/elementi/$e->id"), 403, 'non_consentito');
        }
    }

    public function test_attivita_elezioni_e_libri(): void
    {
        $r = $this->api('genitore1', 'GET', 'attivita/studenti')->assertOk();
        $this->assertSame([1, 13], collect($r->json('dati'))->pluck('studente.id')->sort()->values()->all());
        $this->errore($this->api('genitore1', 'GET', 'attivita'), 403, 'non_consentito');
        $this->errore($this->api('genitore1', 'GET', 'attivita/1'), 403, 'non_consentito');
        $this->errore($this->api('docente.italiano', 'GET', 'libri'), 403, 'non_consentito');
        $this->api('genitore1', 'GET', 'libri')->assertOk();

        // Elezioni: stato e rimando alla pagina, mai una scheda da votare con il token.
        $e = Elezione::where('stato', 'indetta')->first();
        if ($e) {
            Carbon::setTestNow($e->apre->copy()->addMinute());
            $this->dimentica();
        }
        $r = $this->api('genitore1', 'GET', 'elezioni/mie')->assertOk();
        $this->assertStringNotContainsString('candidat', $r->getContent());
        $this->api('genitore1', 'GET', 'elezioni')->assertOk();
        foreach (['POST', 'PUT'] as $m) {
            $this->assertContains($this->api('genitore1', $m, 'elezioni/1')->status(), [404, 405]);
        }
    }

    public function test_elenchi_con_poche_letture(): void
    {
        foreach (['alunni/1/voti' => 40, 'alunni/1/agenda' => 40, 'alunni/1/lezioni' => 40, 'circolari' => 35, 'avvisi' => 30, 'richieste' => 35, 'autorizzazioni' => 40, 'corsi' => 60, 'orario/classe/1' => 40, 'riunioni' => 35] as $percorso => $limite) {
            $this->entra('genitore1');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->api('genitore1', 'GET', $percorso)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertLessThanOrEqual($limite, $n, $percorso);
        }
    }
}
