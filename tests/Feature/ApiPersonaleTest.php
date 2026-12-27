<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AssenzaDocente;
use App\Models\Attivita;
use App\Models\Cattedra;
use App\Models\Chiusura;
use App\Models\Circolare;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Modulo;
use App\Models\Nota;
use App\Models\OrarioLezione;
use App\Models\Richiesta;
use App\Models\Riunione;
use App\Models\SupplenzaOraria;
use App\Models\User;
use App\Models\Voto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\ApiTestCase;

class ApiPersonaleTest extends ApiTestCase
{
    /** Classe 1ªA: la insegna docente.italiano, non docente.lettere. */
    private const CLASSE = 1;

    private function cattedra(string $username, int $classe = self::CLASSE): Cattedra
    {
        return Cattedra::where('classe_id', $classe)->where('docente_id', User::firstWhere('username', $username)->docente->id)->firstOrFail();
    }

    public function test_registro_permessi(): void
    {
        foreach (['registro', 'registro/1', 'registro/1/studenti/1', 'registro/1/argomenti'] as $p) {
            foreach (['genitore1', 'studente1'] as $u) {
                $this->errore($this->api($u, 'GET', $p), 403, 'non_consentito');
            }
        }
        $this->api('docente.italiano', 'GET', 'registro')->assertOk();
        $r = $this->api('docente.italiano', 'GET', 'registro/1')->assertOk()->assertJsonPath('dati.vede_studenti', true)->assertJsonPath('dati.puo_firmare', true);
        $this->assertCount(12, $r->json('dati.studenti'));
        // Chi non insegna nella classe può firmare una sostituzione, ma prima non vede nulla degli studenti.
        $r = $this->api('docente.lettere', 'GET', 'registro/1')->assertOk()->assertJsonPath('dati.vede_studenti', false);
        foreach (['studenti', 'da_giustificare', 'agenda', 'note'] as $x) {
            $this->assertSame([], $r->json("dati.$x"));
        }
        $this->errore($this->api('docente.lettere', 'GET', 'registro/1/studenti/1'), 403, 'non_consentito');
        $this->errore($this->api('docente.lettere', 'POST', 'registro/1/note', ['data' => '2026-12-10', 'tipo' => 'generica', 'testo' => 'x']), 403, 'non_consentito');
        $this->errore($this->api('docente.italiano', 'GET', 'registro/1/studenti/13'), 403, 'non_consentito');
    }

    public function test_firma_argomento_e_presenze(): void
    {
        $io = User::firstWhere('username', 'docente.italiano');
        Lezione::where('classe_id', 1)->where('data', '2026-12-10')->delete();
        $materia = $this->cattedra('docente.italiano')->materia_id;
        $dati = ['data' => '2026-12-10', 'ora' => 2, 'ore' => 1, 'tipo' => 'ordinaria', 'materia_id' => $materia, 'argomento' => 'ARGOMENTO-DALL-APP'];
        $this->errore($this->api('docente.italiano', 'POST', 'registro/1/firma', ['data' => '2026-12-10']), 422, 'dati_non_validi');
        $this->assertContains($this->api('docente.italiano', 'POST', 'registro/1/firma', ['data' => '2026-12-11'] + $dati)->status(), [403, 422], 'Non si firma nel futuro.');
        $this->errore($this->api('segreteria', 'POST', 'registro/1/firma', $dati), 403, 'non_consentito');
        $this->api('docente.italiano', 'POST', 'registro/1/firma', $dati)->assertOk();
        $l = Lezione::where(['classe_id' => 1, 'ora' => 2, 'docente_id' => $io->docente->id])->where('data', '2026-12-10')->first();
        $this->assertSame('ARGOMENTO-DALL-APP', $l->argomento);
        $this->assertStringContainsString('ARGOMENTO-DALL-APP', $this->api('genitore1', 'GET', 'alunni/1/lezioni')->getContent());

        $this->api('docente.italiano', 'POST', 'registro/1/presenze', ['data' => '2026-12-10', 'alunni' => [1, 2], 'stato' => 'assente'])->assertOk();
        $this->assertSame(2, EventoPresenza::where('data', '2026-12-10')->whereIn('alunno_id', [1, 2])->where('tipo', 'assenza')->count());
        $this->assertGreaterThanOrEqual(400, $this->api('docente.italiano', 'POST', 'registro/1/presenze', ['data' => '2026-12-10', 'alunni' => [13], 'stato' => 'assente'])->status());
        $this->assertSame(0, EventoPresenza::where('data', '2026-12-10')->where('alunno_id', 13)->count(), 'Studente di un\'altra classe.');
        $this->errore($this->api('docente.lettere', 'POST', 'registro/1/presenze', ['data' => '2026-12-10', 'alunni' => [1], 'stato' => 'presente']), 403, 'non_consentito');
        $this->api('docente.italiano', 'POST', 'registro/1/presenze', ['data' => '2026-12-10', 'alunni' => [2], 'stato' => 'presente'])->assertOk();
        $this->api('docente.italiano', 'POST', 'registro/1/presenze/ora', ['data' => '2026-12-10', 'ora' => 2, 'alunno_id' => 2, 'stato_ora' => 'fuori'])->assertOk();
        $s = collect($this->api('docente.italiano', 'GET', 'registro/1')->json('dati.studenti'));
        $this->assertSame('fuori', collect($s->firstWhere('id', 2)['ore'])->firstWhere('ora', 2)['stato']);
        $this->assertSame(['assente'], $s->firstWhere('id', 1)['stati']);

        $e = EventoPresenza::where('alunno_id', 1)->where('data', '2026-12-10')->first();
        $this->errore($this->api('docente.lettere', 'POST', "registro/eventi/$e->id/giustifica", ['motivazione' => 'x']), 403, 'non_consentito');
        $this->api('docente.italiano', 'POST', "registro/eventi/$e->id/giustifica", ['motivazione' => 'Certificato portato in classe'])->assertOk();
        $this->assertTrue($e->fresh()->giustificata());
        $this->errore($this->api('docente.scienze', 'DELETE', "registro/lezioni/$l->id"), 403, 'non_consentito');
        $this->api('docente.italiano', 'DELETE', "registro/lezioni/$l->id")->assertOk();
    }

    public function test_note(): void
    {
        $this->api('docente.italiano', 'POST', 'registro/1/note', ['data' => '2026-12-10', 'tipo' => 'didattica', 'testo' => 'NOTA-APP', 'alunni' => [1]])->assertOk();
        $n = Nota::where('testo', 'NOTA-APP')->firstOrFail();
        $this->assertGreaterThanOrEqual(400, $this->api('docente.italiano', 'POST', 'registro/1/note', ['data' => '2026-12-10', 'tipo' => 'didattica', 'testo' => 'NOTA-FUORI', 'alunni' => [13]])->status());
        $this->assertSame(0, Nota::where('testo', 'NOTA-FUORI')->count());
        $this->errore($this->api('docente.scienze', 'POST', "registro/note/$n->id/annulla"), 403, 'non_consentito');
        $this->api('docente.italiano', 'POST', "registro/note/$n->id/annulla")->assertOk();
        $this->assertNotNull($n->fresh()->annullata_il);
    }

    public function test_voti(): void
    {
        $c = $this->cattedra('docente.italiano');
        $dati = ['data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 100, 'alunno_id' => 1, 'voto' => '7+', 'commento' => 'COMMENTO', 'nota_interna' => 'INTERNA'];
        // La segreteria non vede i voti giornalieri; ogni docente solo le sue materie.
        foreach (['segreteria', 'docente.lettere', 'docente.scienze', 'genitore1', 'studente1'] as $u) {
            $this->errore($this->api($u, 'GET', "voti/cattedre/$c->id"), 403, 'non_consentito');
            $this->errore($this->api($u, 'POST', "voti/cattedre/$c->id", $dati), 403, 'non_consentito');
        }
        $this->errore($this->api('segreteria', 'GET', 'voti/classi/1'), 403, 'non_consentito');
        $this->errore($this->api('docente.scienze', 'GET', 'voti/classi/1'), 403, 'non_consentito');
        $this->api('docente.italiano', 'GET', 'voti/classi/1')->assertOk();
        $this->api('docente.italiano', 'GET', "voti/cattedre/$c->id")->assertOk();
        foreach (['voto' => '15', 'data' => '2026-12-20', 'peso' => 200] as $k => $v) {
            $this->errore($this->api('docente.italiano', 'POST', "voti/cattedre/$c->id", [$k => $v] + $dati), 422, 'dati_non_validi');
        }
        $this->errore($this->api('docente.italiano', 'POST', "voti/cattedre/$c->id", ['alunno_id' => 13] + $dati), 422, 'operazione_non_possibile');
        $this->api('docente.italiano', 'POST', "voti/cattedre/$c->id", $dati)->assertOk();
        $v = Voto::where('commento', 'COMMENTO')->firstOrFail();
        $this->assertStringContainsString('INTERNA', $this->api('docente.italiano', 'GET', "voti/cattedre/$c->id")->getContent());
        $t = $this->api('genitore1', 'GET', 'alunni/1/voti')->getContent();
        $this->assertStringContainsString('COMMENTO', $t);
        $this->assertStringNotContainsString('INTERNA', $t);

        $nuovo = ['voto' => '8', 'data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 100];
        $this->errore($this->api('docente.scienze', 'PUT', "voti/$v->id", $nuovo), 403, 'non_consentito');
        $this->errore($this->api('docente.scienze', 'DELETE', "voti/$v->id"), 403, 'non_consentito');
        $this->api('docente.italiano', 'PUT', "voti/$v->id", $nuovo)->assertOk();
        $this->assertEquals(8, $v->fresh()->valore);
        $this->api('docente.italiano', 'DELETE', "voti/$v->id")->assertOk();
    }

    public function test_agenda(): void
    {
        $c = $this->cattedra('docente.italiano');
        $giorno = Chiusura::prossimaLezione(sabato: false)->format('Y-m-d');
        $dati = ['tipo' => 'compito', 'data' => $giorno, 'titolo' => 'COMPITO-APP', 'descrizione' => '<p>ok</p><script>alert(1)</script>', 'cattedra_id' => $c->id];
        $this->api('docente.italiano', 'GET', 'agenda/scelte')->assertOk();
        $this->errore($this->api('docente.italiano', 'POST', 'agenda', ['titolo' => '']), 422, 'dati_non_validi');
        $this->assertContains($this->api('docente.scienze', 'POST', 'agenda', $dati)->status(), [403, 422]);
        $this->errore($this->api('segreteria', 'POST', 'agenda', $dati), 403, 'non_consentito');
        $this->assertSame(0, EventoAgenda::where('titolo', 'COMPITO-APP')->count());
        $this->api('docente.italiano', 'POST', 'agenda', $dati)->assertOk();
        $e = EventoAgenda::where('titolo', 'COMPITO-APP')->firstOrFail();
        $this->assertStringNotContainsString('<script', $e->descrizione);
        $this->assertStringContainsString('COMPITO-APP', $this->api('studente1', 'GET', 'alunni/1/agenda')->getContent());
        $this->assertStringContainsString('COMPITO-APP', $this->api('docente.italiano', 'GET', 'agenda', ['mese' => '2026-12'])->assertOk()->getContent());
        $this->errore($this->api('studente1', 'GET', 'agenda'), 403, 'non_consentito');
        $this->errore($this->api('docente.scienze', 'PUT', "agenda/$e->id", ['data' => $giorno, 'titolo' => 'x']), 403, 'non_consentito');
        $this->api('docente.italiano', 'PUT', "agenda/$e->id", ['data' => $giorno, 'titolo' => 'Cambiato'])->assertOk();
        $this->errore($this->api('docente.scienze', 'DELETE', "agenda/$e->id"), 403, 'non_consentito');
        $this->api('docente.italiano', 'DELETE', "agenda/$e->id")->assertOk();
    }

    public function test_orario(): void
    {
        $io = User::firstWhere('username', 'docente.italiano')->docente->id;
        $r = $this->api('docente.italiano', 'GET', "orario/docente/$io")->assertOk();
        $this->assertCount(OrarioLezione::whereRelation('cattedra', 'docente_id', $io)->count(), $r->json('dati.lezioni'));
        $this->errore($this->api('docente.italiano', 'GET', 'orario/altro/1'), 404, 'non_trovato');
        $this->api('genitore1', 'GET', 'orario/classe/1')->assertOk();
        $this->api('genitore1', 'GET', 'orario')->assertOk();
    }

    public function test_sostituzioni_e_assenze(): void
    {
        foreach (['docente.italiano', 'segreteria', 'genitore1'] as $u) {
            $this->errore($this->api($u, 'GET', 'sostituzioni'), 403, 'non_consentito');
            $this->errore($this->api($u, 'POST', 'sostituzioni/genera', ['data' => '2026-12-10']), 403, 'non_consentito');
        }
        $this->errore($this->api('docente.italiano', 'GET', 'assenze-docenti'), 403, 'non_consentito');
        $italiano = User::firstWhere('username', 'docente.italiano')->docente;
        $motivo = $this->api('segreteria', 'GET', 'assenze-docenti')->assertOk()->json('dati.motivi.0.codice');
        $this->errore($this->api('segreteria', 'POST', 'assenze-docenti', ['docente_id' => $italiano->id]), 422, 'dati_non_validi');
        $this->api('segreteria', 'POST', 'assenze-docenti', ['docente_id' => $italiano->id, 'dal' => '2026-12-10', 'al' => '2026-12-10', 'motivo' => $motivo])->assertOk();
        $a = AssenzaDocente::where('docente_id', $italiano->id)->where('dal', '2026-12-10')->firstOrFail();

        $q = $this->api('dirigente', 'GET', 'sostituzioni', ['data' => '2026-12-10'])->assertOk()->json('dati');
        $ora = collect($q['righe'])->first();
        $this->assertNotNull($ora);
        $cattedra = OrarioLezione::with('cattedra')->where('giorno', 4)->whereRelation('cattedra', 'docente_id', $italiano->id)->first();
        $libero = Docente::whereHas('user')->get()->first(fn ($d) => $d->id !== $italiano->id && ! OrarioLezione::where(['giorno' => 4, 'ora' => $cattedra->ora])->whereRelation('cattedra', 'docente_id', $d->id)->exists() && $d->user->ruolo->value === 'docente');
        $this->errore($this->api('dirigente', 'POST', 'sostituzioni', ['data' => '2026-12-10']), 422, 'dati_non_validi');
        $this->api('dirigente', 'POST', 'sostituzioni', ['data' => '2026-12-10', 'ora' => $cattedra->ora, 'supplente_id' => $libero->id, 'cattedra_id' => $cattedra->cattedra_id])->assertOk();
        $s = SupplenzaOraria::where('supplente_id', $libero->id)->where('data', '2026-12-10')->firstOrFail();
        $this->assertCount(1, $this->api($libero->user->username, 'GET', 'sostituzioni/assegnate')->assertOk()->json('dati'));
        $this->assertSame([], $this->api('docente.italiano', 'GET', 'sostituzioni/assegnate')->json('dati'));
        $this->errore($this->api('docente.italiano', 'DELETE', "sostituzioni/$s->id"), 403, 'non_consentito');
        $this->api('dirigente', 'DELETE', "sostituzioni/$s->id")->assertOk();
        foreach (['genera', 'avvisa', 'azzera'] as $x) {
            $this->api('dirigente', 'POST', "sostituzioni/$x", ['data' => '2026-12-10'])->assertOk();
        }
        $this->api('segreteria', 'DELETE', "assenze-docenti/$a->id")->assertOk();
    }

    public function test_richieste_del_personale(): void
    {
        $ferie = Modulo::firstWhere('codice', 'ferie');
        $this->errore($this->api('genitore1', 'GET', "richieste/moduli/$ferie->id"), 403, 'non_consentito');
        $this->errore($this->api('genitore1', 'POST', "richieste/moduli/$ferie->id", ['dal' => '2026-12-21', 'al' => '2026-12-21']), 403, 'non_consentito');
        $campi = $this->api('docente.scienze', 'GET', "richieste/moduli/$ferie->id")->assertOk()->json('dati.campi');
        $r = $this->api('docente.scienze', 'POST', "richieste/moduli/$ferie->id", ['dal' => '2026-12-21', 'al' => '2026-12-21', 'risposte' => collect($campi)->mapWithKeys(fn ($c) => [$c['id'] => $c['opzioni'][0] ?? '1'])->all()]);
        $this->assertTrue($r->isOk(), $r->getContent());
        $id = Richiesta::latest('id')->value('id');
        $this->errore($this->api('docente.italiano', 'GET', "richieste/$id"), 403, 'non_consentito');
        foreach (['docente.italiano', 'docente.scienze', 'segreteria'] as $u) {
            $this->errore($this->api($u, 'POST', "richieste/$id/decisione", ['esito' => 'accolta']), 403, 'non_consentito');
        }
        $this->assertContains($id, array_column($this->api('dirigente', 'GET', 'richieste/da-gestire')->assertOk()->json('dati'), 'id'));
        $this->errore($this->api('dirigente', 'POST', "richieste/$id/decisione", ['esito' => 'respinta']), 422, 'dati_non_validi');
        $this->api('dirigente', 'POST', "richieste/$id/decisione", ['esito' => 'accolta'])->assertOk();
        $this->assertSame('accolta', Richiesta::find($id)->esito ?? Richiesta::find($id)->stato);
        $this->assertGreaterThanOrEqual(400, $this->api('dirigente', 'POST', "richieste/$id/decisione", ['esito' => 'accolta'])->status());
    }

    public function test_circolari(): void
    {
        $gruppi = $this->api('dirigente', 'GET', 'circolari/destinatari')->assertOk()->json('dati.gruppi');
        $this->assertContains('tutti', array_column($gruppi, 'codice'));
        $dati = ['tipo' => 'circolare', 'titolo' => 'CIRCOLARE-APP', 'testo' => '<p>Testo</p>', 'destinatari' => ['tutti']];
        $this->errore($this->api('dirigente', 'POST', 'circolari', ['titolo' => 'x']), 422, 'dati_non_validi');
        $r = $this->api('dirigente', 'POST', 'circolari', $dati);
        $this->assertTrue($r->isOk(), $r->getContent());
        $c = Circolare::firstWhere('titolo', 'CIRCOLARE-APP');
        $this->assertNull($c->pubblicata_il);
        $this->errore($this->api('genitore1', 'GET', "circolari/$c->id"), 403, 'non_consentito');
        $this->errore($this->api('docente.scienze', 'POST', "circolari/$c->id/pubblica"), 403, 'non_consentito');
        $this->api('dirigente', 'POST', "circolari/$c->id/pubblica")->assertOk();
        $this->api('genitore1', 'GET', "circolari/$c->id")->assertOk();
        $this->api('dirigente', 'GET', "circolari/$c->id/letture")->assertOk();
        $this->errore($this->api('docente.scienze', 'GET', "circolari/$c->id/letture"), 403, 'non_consentito');
        $this->api('dirigente', 'GET', 'circolari/gestite')->assertOk();
    }

    public function test_anagrafica(): void
    {
        DB::table('alunni')->where('id', 1)->update(['codice_fiscale' => 'XXXXXX00X00X000X', 'bes' => 'DSA']);
        foreach (['docente.italiano', 'genitore1', 'studente1'] as $u) {
            foreach (['studenti', 'docenti', 'docenti/1'] as $p) {
                $this->errore($this->api($u, 'GET', $p), 403, 'non_consentito');
            }
        }
        foreach (['genitore1', 'studente1'] as $u) {
            foreach (['studenti/1', 'classi', 'classi/1'] as $p) {
                $this->errore($this->api($u, 'GET', $p), 403, 'non_consentito');
            }
        }
        $this->errore($this->api('docente.lettere', 'GET', 'studenti/1'), 403, 'non_consentito');
        $this->errore($this->api('docente.lettere', 'GET', 'classi/1'), 403, 'non_consentito');
        $this->api('docente.italiano', 'GET', 'studenti/1')->assertOk();
        foreach (['studenti', 'studenti/1', 'docenti', 'docenti/1', 'classi', 'classi/1'] as $p) {
            $r = $this->api('segreteria', 'GET', $p)->assertOk();
            $this->assertStringNotContainsString('XXXXXX00X00X000X', $r->getContent());
        }
        $this->assertSame([1, 41], array_column($this->api('segreteria', 'GET', 'studenti', ['q' => Alunno::find(1)->cognome])->json('dati'), 'id'));
        $this->assertGreaterThan(count($this->api('docente.italiano', 'GET', 'classi')->json('dati')), 1 + count($this->api('segreteria', 'GET', 'classi')->json('dati')));
    }

    public function test_materiali(): void
    {
        $c = $this->cattedra('docente.italiano');
        $dati = ['cattedra_id' => $c->id, 'titolo' => 'DISPENSA', 'link' => 'https://example.org/dispensa'];
        $this->assertContains($this->api('docente.scienze', 'POST', 'materiali', $dati)->status(), [403, 422]);
        $this->api('docente.italiano', 'POST', 'materiali', $dati, ['allegati' => [UploadedFile::fake()->create('dispensa.pdf', 10, 'application/pdf')]])->assertOk();
        $this->errore($this->api('docente.italiano', 'POST', 'materiali', ['link' => 'javascript:alert(1)'] + $dati), 422, 'dati_non_validi');
        $m = $this->api('genitore1', 'GET', 'alunni/1/materiali')->assertOk()->json('dati.0');
        $this->assertSame('DISPENSA', $m['titolo']);
        $this->api('genitore1', 'GET', $m['allegati'][0]['url'])->assertOk();
        $this->errore($this->api('genitore2', 'GET', 'alunni/1/materiali'), 403, 'non_consentito');
        $this->errore($this->api('genitore13', 'GET', $m['allegati'][0]['url']), 403, 'non_consentito');
        $this->errore($this->api('docente.scienze', 'DELETE', "materiali/{$m['id']}"), 403, 'non_consentito');
        $this->api('docente.italiano', 'DELETE', "materiali/{$m['id']}")->assertOk();
    }

    public function test_attivita(): void
    {
        $a = Attivita::firstOrFail();
        $segue = User::whereHas('docente')->get()->first(fn ($u) => $a->gestisce($u) && $u->ruolo->value === 'docente');
        $altro = User::whereHas('docente')->get()->first(fn ($u) => ! $a->gestisce($u) && $u->ruolo->value === 'docente');
        $this->errore($this->api($altro->username, 'GET', "attivita/$a->id"), 403, 'non_consentito');
        $r = $this->api('dirigente', 'GET', "attivita/$a->id")->assertOk()->json('dati');
        if ($segue) {
            $this->api($segue->username, 'GET', "attivita/$a->id")->assertOk();
        }
        $i = $a->incontri()->where('data', '<=', today())->orderBy('data')->first();
        $this->errore($this->api($altro->username, 'GET', "attivita/incontri/$i->id"), 403, 'non_consentito');
        $this->errore($this->api($altro->username, 'PUT', "attivita/incontri/$i->id", ['argomento' => 'x']), 403, 'non_consentito');
        $studenti = $this->api('dirigente', 'GET', "attivita/incontri/$i->id")->assertOk()->json('dati.studenti');
        $this->errore($this->api('dirigente', 'PUT', "attivita/incontri/$i->id", []), 422, 'dati_non_validi');
        $this->api('dirigente', 'PUT', "attivita/incontri/$i->id", ['argomento' => 'Prove in scena', 'presenti' => [$studenti[0]['id'] ?? $studenti[0]['studente']['id'] => 1]])->assertOk();
        $this->assertNotEmpty($r['incontri']);
    }

    public function test_riunioni_e_firma(): void
    {
        $r = Riunione::whereNotNull('classe_id')->orderBy('data')->get()->first(fn ($x) => $x->partecipanti()->exists());
        $this->api('dirigente', 'GET', 'riunioni', ['vista' => 'tutte'])->assertOk();
        $this->api('docente.italiano', 'GET', 'riunioni')->assertOk();
        $this->api('docente.italiano', 'GET', 'riunioni/firma')->assertOk();
        $this->errore($this->api('docente.italiano', 'POST', 'riunioni/firma', []), 422, 'dati_non_validi');
        $this->assertGreaterThanOrEqual(400, $this->api('genitore5', 'GET', "riunioni/$r->id")->status());

        // Una votazione segreta non passa dal token, perché il dispositivo resterebbe collegato alla persona.
        $io = User::firstWhere('username', 'docente.scienze');
        $r->update(['stato' => 'in_corso']);
        $v = $r->votazioni()->create(['punto_id' => $r->punti()->first()->id, 'domanda' => 'Prova', 'segreta' => true, 'aperta_il' => now()]);
        $o = $v->opzioni()->create(['nome' => 'Sì']);
        $r->partecipanti()->updateOrCreate(['user_id' => $io->id], ['presenza' => 'presente', 'vota' => true]);
        $x = $this->api('docente.scienze', 'POST', "riunioni/votazioni/$v->id/voto", ['opzione' => $o->id]);
        $this->errore($x, 422, 'operazione_non_possibile');
        $this->assertSame(0, DB::table('votazione_votanti')->count());
    }

    /** Il numero di letture non cresce con gli studenti e le classi. */
    public function test_elenchi_con_poche_letture(): void
    {
        $c = $this->cattedra('docente.italiano')->id;
        $prove = ['docente.italiano' => ['io' => 30, 'registro' => 35, 'registro/1' => 75, "voti/cattedre/$c" => 45, 'voti/classi/1' => 60, 'agenda' => 40, 'corsi' => 45, 'riunioni' => 35, 'classi/1' => 45],
            'dirigente' => ['studenti' => 25, 'docenti' => 25, 'classi' => 25, 'richieste/da-gestire' => 45, 'sostituzioni' => 60, 'uscite' => 35, 'attivita' => 35, 'circolari/gestite' => 25]];
        $misure = [];
        foreach ($prove as $u => $percorsi) {
            $this->entra($u);
            foreach ($percorsi as $percorso => $limite) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->api($u, 'GET', $percorso)->assertOk();
                $misure[$percorso] = $n = count(DB::getQueryLog());
                DB::disableQueryLog();
                $this->assertLessThanOrEqual($limite, $n, "$u $percorso ".json_encode($misure));
            }
        }
        fwrite(STDERR, getenv('MOSTRA') ? "\nVuote: ".json_encode($misure)."\n" : '');
    }
}
