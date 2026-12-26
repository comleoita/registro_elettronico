<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Incarico;
use App\Models\MessaggioRiunione;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Models\Votazione;
use App\Services\GestoreScrutinio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Voti registrati dal presidente, firme per documento, messaggi, sedute a distanza e riunioni di scrutinio. */
class RiunioniCompleteTest extends TestCase
{
    /** Consiglio della 1ª A in corso: tutti presenti tranne Donati. */
    private function inCorso(): Riunione
    {
        $r = Riunione::where('stato', 'convocata')->firstOrFail();
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/appello", ['presenze' => $r->partecipanti->mapWithKeys(fn ($p) => [$p->id => ['presenza' => $p->nome === 'Donati Ugo' ? 'giustificato' : 'presente']])->all()])->assertSessionHasNoErrors();

        return $r->fresh();
    }

    private function votazione(Riunione $r, array $dati): Votazione
    {
        $this->post("/riunioni/{$r->id}/votazioni", $dati)->assertSessionHasNoErrors();

        return $r->votazioni()->reorder()->latest('id')->first();
    }

    public function test_voti_registrati_dal_presidente(): void
    {
        $r = $this->inCorso();
        $v = $this->votazione($r, ['domanda' => 'Gita a Roma?', 'modo' => 'presidente']);
        [$si, $no, $ast] = $v->opzioni->all();
        $aventi = $r->partecipanti->filter(fn ($p) => $p->vota && $p->presente())->values();
        $url = "/riunioni/votazioni/{$v->id}";
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('Registra i voti')->assertSee('Oppure nome per nome');
        $this->post("$url/avvia")->assertStatus(422);
        $this->post("$url/registra", ['totali' => []])->assertSessionHasErrors();
        $this->post("$url/registra", ['totali' => [$si->id => $aventi->count() + 1]])->assertSessionHasErrors();
        $this->come('docente.matematica');
        $this->post("$url/registra", ['totali' => [$si->id => 1]])->assertForbidden();
        $this->post("$url/vota", ['opzione' => $si->id])->assertSessionHasErrors();

        $this->come('docente.italiano');
        $this->post("$url/registra", ['totali' => [$si->id => $aventi->count() - 1, $no->id => 1]])->assertSessionHasNoErrors();
        $v = $v->fresh();
        $this->assertSame([$aventi->count(), $aventi->count(), true, true], [$v->votanti(), (int) $v->aventi_diritto, $v->conclusa(), $v->valida()]);
        // Correzione nome per nome: i totali si ricalcolano.
        $this->post("$url/registra", ['totali' => [$si->id => 9], 'nomi' => [$aventi[0]->id => $si->id, $aventi[1]->id => $no->id, $aventi[2]->id => $ast->id]])->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 1], $v->fresh()->opzioni->pluck('voti')->map(fn ($x) => (int) $x)->all());
        $this->assertSame([$aventi[0]->nome], $v->fresh()->nominativi()[$si->id]->all());
        $assente = $r->partecipanti->firstWhere('nome', 'Donati Ugo');
        $this->post("$url/registra", ['nomi' => [$assente->id => $si->id]])->assertSessionHasErrors();

        // Voto segreto: solo totali, nessun nome salvato.
        $s = $this->votazione($r, ['domanda' => 'Segreta', 'modo' => 'presidente', 'segreta' => 1]);
        $this->post("/riunioni/votazioni/{$s->id}/registra", ['nomi' => [$aventi[0]->id => $s->opzioni[0]->id]])->assertSessionHasErrors();
        $this->post("/riunioni/votazioni/{$s->id}/registra", ['totali' => [$s->opzioni[0]->id => 2], 'nomi' => [$aventi[0]->id => $s->opzioni[0]->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('votazione_votanti')->where('votazione_id', $s->id)->count());
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'componi', 'chiusa_alle' => '16:00']);
        $this->assertStringContainsString('voti registrati dal presidente', $r->fresh()->verbale);
    }

    public function test_voto_online_completato_dal_presidente(): void
    {
        $r = $this->inCorso();
        $v = $this->votazione($r, ['domanda' => 'Online?']);
        $this->post("/riunioni/votazioni/{$v->id}/avvia")->assertSessionHasNoErrors();
        $this->post("/riunioni/votazioni/{$v->id}/vota", ['opzione' => $v->opzioni[0]->id])->assertSessionHasNoErrors();
        $io = $r->partecipanti->firstWhere('user_id', auth()->id());
        $altro = $r->partecipanti->first(fn ($p) => $p->vota && $p->presente() && $p->id !== $io->id);
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('Aggiungi un voto espresso in aula');
        $this->post("/riunioni/votazioni/{$v->id}/registra", ['nomi' => [$io->id => $v->opzioni[1]->id, $altro->id => $v->opzioni[1]->id]])->assertSessionHasNoErrors();
        $this->assertSame([1, 1], $v->fresh()->opzioni->take(2)->pluck('voti')->map(fn ($x) => (int) $x)->all());
        $this->assertTrue($v->fresh()->inCorso());
        $this->post("/riunioni/votazioni/{$v->id}/chiudi");
        $this->post("/riunioni/votazioni/{$v->id}/registra", ['nomi' => [$altro->id => $v->opzioni[0]->id]])->assertStatus(422);
    }

    public function test_firma_per_documento_e_per_persona(): void
    {
        Storage::fake();
        $r = $this->inCorso();
        $mate = $r->partecipanti->firstWhere('user_id', User::firstWhere('username', 'docente.matematica')->id);
        $scienze = $r->partecipanti->firstWhere('user_id', User::firstWhere('username', 'docente.scienze')->id);
        $this->post("/riunioni/{$r->id}/partecipanti", ['ruoli' => $r->partecipanti->pluck('ruolo', 'id')->all(), 'vota' => $r->partecipanti->pluck('id', 'id')->all(), 'firme' => [$mate->id => 'presa_visione']])->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/delibere", ['oggetto' => 'Museo', 'testo' => 'Sì', 'favorevoli' => 3, 'contrari' => 0, 'astenuti' => 0])->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/allegati", ['allegati' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]);
        $this->get("/riunioni/{$r->id}")->assertOk();
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'chiudi', 'verbale' => 'Testo', 'chiusa_alle' => '16:00', 'opzioni' => 1, 'numeri' => 1, 'orientamento' => 'landscape', 'documenti_firma' => ['delibere', 'allegati']])->assertSessionHasNoErrors();
        $r = $r->fresh();
        $this->assertSame('in_firma', $r->stato);
        $this->assertCount(3, $r->documentiDaFirmare());
        $this->get("/riunioni/{$r->id}/pdf/verbale")->assertOk();
        $delibera = 'delibera-'.$r->delibere->first()->id;

        $this->come('docente.matematica');
        $this->get('/riunioni/firma')->assertOk()->assertSee('Presa visione')->assertSee('Museo');
        $this->get('/riunioni/delibere/'.$r->delibere->first()->id.'/pdf')->assertOk();
        $this->post('/riunioni/firma', ['documenti' => [$r->id => ['verbale']], 'firma' => 'presa_visione', 'confermo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($mate->fresh()->firmata_il);
        $this->post('/riunioni/firma', ['documenti' => [$r->id => [$delibera, 'inventato']], 'firma' => 'presa_visione', 'confermo' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['delibera', 'verbale'], $mate->firme()->pluck('documento')->map(fn ($d) => explode('-', $d)[0])->sort()->values()->all());
        $this->post('/riunioni/firma', ['riunioni' => [$r->id], 'firma' => 'presa_visione', 'confermo' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($mate->fresh()->firmata_il);
        $this->assertSame('in_firma', $r->fresh()->stato);

        foreach (['docente.italiano', 'docente.scienze'] as $u) {
            $this->come($u);
            $this->post('/riunioni/firma', ['riunioni' => [$r->id], 'firma' => 'codice', 'password' => 'Registro2026', 'confermo' => 1])->assertSessionHasNoErrors();
        }
        $this->assertSame('terminata', $r->fresh()->stato);
        $this->get("/riunioni/{$r->id}/pdf/firme")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/riunioni/documenti')->assertOk()->assertSee('Museo')->assertSee('3 su 3');
        $this->get('/riunioni/documenti?tipo=delibera')->assertOk()->assertSee('Museo')->assertDontSee('a.pdf');
        $this->come('studente1');
        $this->get('/riunioni/documenti')->assertOk()->assertDontSee('Museo');
        $this->get("/riunioni/{$r->id}/pdf/firme")->assertForbidden();
        $this->come('dirigente');
        $this->post("/riunioni/{$r->id}/riapri", ['a' => 'verbale'])->assertSessionHasNoErrors();
        $this->assertSame(0, $mate->firme()->count() + $scienze->firme()->count());
    }

    public function test_seduta_a_distanza(): void
    {
        $r = $this->inCorso();
        $arte = $r->partecipanti->firstWhere('nome', 'Donati Ugo');
        $this->come('docente.arte');
        $this->post("/riunioni/{$r->id}/partecipa")->assertStatus(422);
        $this->post("/riunioni/{$r->id}/live", ['azione' => 'avvia'])->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/live", ['azione' => 'avvia', 'collegamento' => 'javascript:alert(1)'])->assertSessionHasErrors('collegamento');
        $this->post("/riunioni/{$r->id}/live", ['azione' => 'avvia', 'collegamento_password' => 'segreta1'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('https://meet.jit.si/', $r->fresh()->collegamento);
        $this->come('docente.arte');
        $this->get('/riunioni')->assertOk()->assertSee('in diretta');
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('segreta1');
        $this->post("/riunioni/{$r->id}/partecipa")->assertRedirect($r->fresh()->collegamento);
        $this->assertSame(['presente', '10:00'], [$arte->fresh()->presenza, $arte->fresh()->entrata]);
        $this->post("/riunioni/{$r->id}/esci")->assertSessionHasNoErrors();
        $this->assertNotNull($arte->fresh()->uscita);
        $this->come('genitore30');
        $this->post("/riunioni/{$r->id}/partecipa")->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/live", ['azione' => 'termina'])->assertSessionHasNoErrors();
        $this->assertFalse($r->fresh()->live());
    }

    public function test_convocazione_con_messaggio_e_ordine_del_giorno_comune(): void
    {
        Storage::fake();
        $this->come('segreteria');
        $this->post('/riunioni/tipi/messaggi', ['nome' => 'Breve', 'oggetto' => 'Consiglio [classe]', 'testo' => 'Il [data] in [luogo]'])->assertSessionHasNoErrors();
        $m = MessaggioRiunione::firstWhere('nome', 'Breve');
        $this->put("/riunioni/tipi/messaggi/{$m->id}", ['nome' => 'Breve', 'oggetto' => 'Consiglio [classe]', 'testo' => 'Alle [orario]'])->assertSessionHasNoErrors();
        $this->get('/riunioni/tipi')->assertOk()->assertSee('Breve');
        $tipo = TipoRiunione::firstWhere('nome', 'Consiglio di classe');
        $this->post("/riunioni/tipi/{$tipo->id}/duplica")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('riunioni_tipi', ['nome' => 'Copia di Consiglio di classe', 'di_sistema' => false]);
        $this->post('/riunioni', ['tipo_id' => $tipo->id, 'classi' => Classe::correnti()->pluck('id')->all(), 'data' => '2026-12-14', 'inizio' => '15:00', 'durata' => 30, 'allegati' => [UploadedFile::fake()->create('calendario.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors();
        $ids = Riunione::where('data', '2026-12-14')->where('stato', 'calendarizzata')->pluck('id');
        $this->assertGreaterThan(1, $ids->count());
        $this->get('/riunioni?vista=tutte&stato=calendarizzata&dal=2026-12-14&al=2026-12-14')->assertOk()->assertSee('modale-convoca');
        $this->post('/riunioni/convoca', ['riunioni' => $ids->all(), 'oggetto' => $m->oggetto, 'messaggio' => 'Alle [orario]', 'odg' => "Primo punto\nSecondo punto"])->assertSessionHasNoErrors();
        $r = Riunione::find($ids[0]);
        $this->assertSame(['convocata', ['Primo punto', 'Secondo punto'], 1], [$r->stato, $r->punti->pluck('titolo')->all(), $r->allegati()->count()]);
        $this->assertStringContainsString('Secondo punto', $r->convocazione);
        $this->assertDatabaseHas('avvisi', ['titolo' => 'Consiglio '.$r->classe->nome, 'testo' => 'Alle 15:00-15:30']);
        $this->come('docente.italiano');
        $this->post('/riunioni/tipi/messaggi', ['nome' => 'x', 'oggetto' => 'x', 'testo' => 'x'])->assertForbidden();
    }

    public function test_responsabile_delle_riunioni(): void
    {
        $u = $this->come('docente.motoria');
        $this->get('/riunioni/nuova')->assertForbidden();
        Incarico::create(['tipo' => 'responsabile_riunioni', 'user_id' => $u->id, 'anno_scolastico_id' => anno_corrente()->id, 'dal' => '2026-09-14']);
        $this->get('/riunioni/nuova')->assertOk();
        $this->post('/riunioni', ['tipo_id' => TipoRiunione::firstWhere('nome', 'Collegio dei docenti')->id, 'data' => '2026-12-15', 'inizio' => '16:00', 'durata' => 60])->assertSessionHasNoErrors();
        $this->get('/riunioni/tipi')->assertForbidden();
    }

    public function test_riunione_di_scrutinio(): void
    {
        Storage::fake();
        $classe = Classe::firstWhere('anno', 5);
        $periodo = anno_corrente()->periodi->first();
        $tipo = TipoRiunione::where('scrutinio', true)->sole();
        $this->come('dirigente');
        $dati = ['tipo_id' => $tipo->id, 'classi' => [$classe->id], 'data' => '2026-12-10', 'inizio' => '09:00', 'durata' => 60];
        $this->post('/riunioni', $dati)->assertSessionHasErrors('periodo_id');
        $this->post('/riunioni', $dati + ['periodo_id' => $periodo->id])->assertSessionHasNoErrors();
        $r = Riunione::where('tipo_id', $tipo->id)->sole();
        $this->get("/riunioni/{$r->id}")->assertOk();
        $s = app(GestoreScrutinio::class)->apri($classe, $periodo);
        $s->update(['verbale' => '<p>Discussione dello scrutinio</p>', 'data' => '2026-12-10', 'presidente' => 'X', 'segretario_id' => $classe->segretario_id]);
        $this->post("/riunioni/{$r->id}/convoca", ['azione' => 'invia', 'convocazione' => 'Venite'])->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('Vai allo scrutinio')->assertSee('Allega il tabellone');
        $this->post("/riunioni/{$r->id}/tabellone")->assertSessionHasNoErrors();
        $this->assertStringStartsWith('%PDF', Storage::get($r->allegati()->sole()->percorso));
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'componi'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Discussione dello scrutinio', $r->fresh()->verbale);
        $this->post("/riunioni/scrutinio/{$s->id}")->assertRedirect("/riunioni/{$r->id}");

        // Senza una riunione già in calendario si crea subito, con le presenze della seduta.
        $r->update(['stato' => 'annullata']);
        $assente = $classe->cattedre()->first()->docente;
        $s->presenze()->create(['docente_id' => $assente->id, 'presente' => false]);
        $this->post("/riunioni/scrutinio/{$s->id}")->assertSessionHasNoErrors();
        $nuova = Riunione::latest('id')->first();
        $this->assertSame(['in_corso', 'giustificato', 1], [$nuova->stato, $nuova->partecipanti->firstWhere('user_id', $assente->user_id)->presenza, $nuova->partecipanti->where('ruolo', 'segretario')->count()]);
        $this->come('docente.arte');
        $this->post('/riunioni/scrutinio/'.Scrutinio::first()->id)->assertForbidden();
    }
}
