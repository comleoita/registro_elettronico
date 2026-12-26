<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Classe;
use App\Models\Delibera;
use App\Models\LogAttivita;
use App\Models\Partecipante;
use App\Models\Riunione;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Models\Votazione;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiunioniTest extends TestCase
{
    private function consiglio(): Riunione
    {
        return Riunione::where('stato', 'convocata')->firstOrFail();
    }

    /** Porta il consiglio della 1ª A in corso, con tutti presenti tranne il dirigente e un docente. */
    private function inCorso(): Riunione
    {
        $r = $this->consiglio();
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/appello", ['presenze' => $r->partecipanti->mapWithKeys(fn ($p) => [$p->id => ['presenza' => $p->nome === 'Donati Ugo' || $p->ruolo === 'dirigente' ? 'giustificato' : 'presente']])->all()])->assertSessionHasNoErrors();

        return $r->fresh();
    }

    public function test_creazione_in_serie_convocazione_e_letture(): void
    {
        $this->come('segreteria');
        $tipo = TipoRiunione::firstWhere('nome', 'Consiglio di classe');
        $classi = Classe::correnti()->where('sezione', 'A')->pluck('id')->all();
        $dati = ['tipo_id' => $tipo->id, 'classi' => $classi, 'data' => '2026-12-15', 'inizio' => '14:30', 'durata' => 45, 'pausa' => 5, 'ripeti' => 2, 'ogni' => 4, 'odg' => "Andamento\n\nVarie", 'aula_id' => 1];
        $this->post('/riunioni', $dati)->assertSessionHasNoErrors();
        $nuove = Riunione::where('data', '>=', '2026-12-15')->where('autore_id', auth()->id())->orderBy('data')->orderBy('inizio')->get();
        $this->assertSame(['2026-12-15 14:30-15:15', '2026-12-15 15:20-16:05', '2026-12-15 16:10-16:55', '2027-01-12 14:30-15:15', '2027-01-12 15:20-16:05', '2027-01-12 16:10-16:55'], $nuove->map(fn ($r) => $r->data->format('Y-m-d')." {$r->inizio}-{$r->fine}")->all());
        $this->assertSame(['Andamento', 'Varie'], $nuove[0]->punti->pluck('titolo')->all());
        // L'aula è già occupata: non si crea nulla.
        $n = Riunione::count();
        $this->post('/riunioni', ['inizio' => '15:00', 'ripeti' => 1] + $dati)->assertSessionHasErrors('aula_id');
        $this->post('/riunioni', ['classi' => []] + $dati)->assertSessionHasErrors('classi');
        $this->assertSame($n, Riunione::count());
        // Presidente e segretario vengono dalla classe; tutti i docenti della classe sono convocati.
        $this->assertSame('Manzi Clara', $nuove[0]->partecipanti->firstWhere('ruolo', 'presidente')->nome);
        $this->assertSame('Pace Silvia', $nuove[0]->partecipanti->firstWhere('ruolo', 'segretario')->nome);
        $this->assertTrue($nuove[0]->partecipanti->contains('nome', 'Volpi Sergio'));
        // Prima della convocazione un semplice convocato non vede nulla.
        $this->come('docente.matematica');
        $this->get("/riunioni/{$nuove[0]->id}")->assertForbidden();
        $this->come('segreteria');
        $this->post('/riunioni/convoca', ['riunioni' => $nuove->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame(6, Riunione::whereIn('id', $nuove->pluck('id'))->where('stato', 'convocata')->count());
        $this->assertStringContainsString('<li>Andamento</li>', $nuove[0]->fresh()->convocazione);
        $this->come('docente.matematica');
        $this->get("/riunioni/{$nuove[0]->id}")->assertOk();
        $this->assertNotNull($nuove[0]->partecipanti()->where('nome', 'Volpi Sergio')->first()->letta_il);
        $this->get("/riunioni/{$nuove[0]->id}/pdf/convocazione")->assertOk();
        $this->get('/')->assertOk()->assertSee('Prossime riunioni');
        $this->come('studente1');
        $this->get("/riunioni/{$nuove[0]->id}")->assertForbidden();
        $this->get('/orari?tipo=aula&id=1')->assertDontSee('riunione');
    }

    public function test_il_coordinatore_organizza_solo_le_sue_classi(): void
    {
        $tipo = TipoRiunione::firstWhere('nome', 'Consiglio di classe');
        $altra = Classe::firstWhere('anno', 1);
        $mia = Classe::firstWhere('anno', 3);
        $dati = ['tipo_id' => $tipo->id, 'data' => '2026-12-16', 'inizio' => '15:00', 'durata' => 60];
        $this->come('docente.matematica');
        $this->post('/riunioni', $dati + ['classi' => [$altra->id]])->assertSessionHasErrors();
        $this->post('/riunioni', ['tipo_id' => TipoRiunione::firstWhere('nome', 'Collegio dei docenti')->id] + $dati)->assertSessionHasErrors('tipo_id');
        $this->post('/riunioni', $dati + ['classi' => [$mia->id]])->assertSessionHasNoErrors();
        $r = Riunione::latest('id')->first();
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('Convoca i partecipanti');
        // Invita la rappresentante dei genitori e una persona esterna.
        $this->post("/riunioni/{$r->id}/partecipanti", ['username' => 'genitore13', 'esterno' => 'Dott. Psicologo'])->assertSessionHasNoErrors();
        $this->assertSame('rappresentante', $r->partecipanti()->where('user_id', User::firstWhere('username', 'genitore13')->id)->value('ruolo'));
        $this->post("/riunioni/{$r->id}/convoca", ['azione' => 'invia', 'convocazione' => '<p>Siete convocati</p>'])->assertSessionHasNoErrors();
        $this->come('genitore13');
        $this->get('/riunioni')->assertOk()->assertSee($r->titolo);
        $this->get("/riunioni/{$r->id}")->assertOk()->assertDontSee('Modifica i partecipanti');
        $this->post("/riunioni/{$r->id}/annulla")->assertForbidden();
        $this->come('docente.inglese');
        $this->post('/riunioni', $dati)->assertForbidden();
    }

    public function test_voto_palese_e_segreto(): void
    {
        $r = $this->inCorso();
        foreach ([['Approvi?', 0], ['Chi eleggiamo?', 1]] as [$d, $s]) {
            $this->post("/riunioni/{$r->id}/votazioni", ['domanda' => $d, 'segreta' => $s, 'opzioni' => $s ? "Rossi\nVerdi" : ''])->assertSessionHasNoErrors();
        }
        [$palese, $segreta] = $r->votazioni()->get()->all();
        $this->post("/riunioni/votazioni/{$palese->id}/vota", ['opzione' => $palese->opzioni[0]->id])->assertSessionHasErrors();
        $this->post("/riunioni/votazioni/{$palese->id}/avvia");
        $this->post("/riunioni/votazioni/{$segreta->id}/avvia");
        foreach ([$palese, $segreta] as $v) {
            $this->post("/riunioni/votazioni/{$v->id}/vota", ['opzione' => $v->opzioni[0]->id])->assertSessionHasNoErrors();
            $this->post("/riunioni/votazioni/{$v->id}/vota", ['opzione' => $v->opzioni[1]->id])->assertSessionHasErrors();
            $this->assertSame([1, 0], $v->opzioni()->limit(2)->pluck('voti')->map(fn ($x) => (int) $x)->all());
        }
        // La scelta segreta non è associata al votante né nel database né nel registro delle attività.
        $this->assertNull(DB::table('votazione_votanti')->where('votazione_id', $segreta->id)->value('opzione_id'));
        $this->assertNotNull(DB::table('votazione_votanti')->where('votazione_id', $palese->id)->value('opzione_id'));
        $this->assertFalse(LogAttivita::where('oggetto', '!=', 'Classe')->where(fn ($q) => $q->where('oggetto', 'like', '%Opzione%')->orWhere('dati', 'like', '%opzione%'))->exists());
        // I parziali: chi conduce vede quelli palesi, nessuno quelli segreti.
        $html = $this->get("/riunioni/{$r->id}/votazioni")->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="esiti"'));
        // Vota chi è presente; l'assente, il dirigente assente e gli opzioni altrui no.
        $this->come('docente.arte');
        $this->post("/riunioni/votazioni/{$palese->id}/vota", ['opzione' => $palese->opzioni[0]->id])->assertForbidden();
        $this->come('dirigente');
        $this->post("/riunioni/votazioni/{$palese->id}/vota", ['opzione' => $palese->opzioni[0]->id])->assertForbidden();
        $this->come('docente.matematica');
        $this->post("/riunioni/votazioni/{$palese->id}/vota", ['opzione' => $segreta->opzioni[0]->id])->assertSessionHasErrors();
        $this->post("/riunioni/votazioni/{$palese->id}/chiudi")->assertForbidden();
        $this->get("/riunioni/{$r->id}/votazioni")->assertOk()->assertDontSee('class="esiti"', false);
        $this->come('docente.italiano');
        $this->post("/riunioni/votazioni/{$segreta->id}/chiudi")->assertSessionHasNoErrors();
        $this->assertFalse($segreta->fresh()->valida());
        $this->come('docente.matematica');
        $this->post("/riunioni/votazioni/{$segreta->id}/vota", ['opzione' => $segreta->opzioni[0]->id])->assertSessionHasErrors();
        $this->come('docente.italiano');
        $this->delete("/riunioni/votazioni/{$palese->id}")->assertStatus(422);
        // Una votazione a tempo si chiude da sola.
        $t = Votazione::find($r->votazioni()->create(['domanda' => 'Veloce', 'aperta_il' => now(), 'scade_il' => now()->addMinute(), 'aventi_diritto' => 5])->id);
        $this->assertTrue($t->inCorso());
        $this->travel(2)->minutes();
        $this->assertTrue($t->conclusa());
    }

    public function test_verbale_delibere_firme_e_riapertura(): void
    {
        Storage::fake();
        $r = $this->inCorso();
        $punto = $r->punti->first();
        $this->post("/riunioni/{$r->id}/discussione", ['testi' => [$punto->id => '<p>Si discute <strong>molto</strong>.</p>']])->assertSessionHasNoErrors();
        $delibera = ['oggetto' => 'Visita al museo', 'testo' => 'Si approva la visita.', 'favorevoli' => 6, 'contrari' => 1, 'astenuti' => 0, 'punto_id' => $punto->id];
        $this->post("/riunioni/{$r->id}/delibere", $delibera)->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/allegati", ['allegati' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'componi', 'chiusa_alle' => '16:00'])->assertSessionHasNoErrors();
        $testo = $r->fresh()->verbale;
        foreach (['Si discute <strong>molto</strong>', 'Delibera n. 1', 'Donati Ugo', 'tolta alle ore 16:00', 'Presiede Manzi Clara'] as $atteso) {
            $this->assertStringContainsString($atteso, $testo);
        }
        $this->assertDoesNotMatchRegularExpression('/\[[a-z_]+\]/', $testo);
        // Un altro docente non legge il verbale in lavorazione.
        $this->come('docente.matematica');
        $this->get("/riunioni/{$r->id}/pdf/verbale")->assertForbidden();
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'salva', 'verbale' => 'x'])->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'salva', 'verbale' => '<p>Altro</p>'])->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'ripristina', 'versione' => $r->versioni()->first()->id])->assertSessionHasNoErrors();
        $this->assertSame($testo, $r->fresh()->verbale);
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'chiudi', 'verbale' => $testo, 'chiusa_alle' => '16:00'])->assertSessionHasNoErrors();
        $this->assertSame('in_firma', $r->fresh()->stato);
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'salva', 'verbale' => 'x'])->assertStatus(422);
        $this->put('/riunioni/delibere/'.$r->delibere()->first()->id, $delibera)->assertStatus(422);
        // Firmano presidente e segretario, con la propria password.
        $firma = ['riunioni' => [$r->id], 'firma' => 'codice', 'confermo' => 1];
        $this->post('/riunioni/firma', $firma + ['password' => 'sbagliata'])->assertSessionHasErrors('password');
        $this->post('/riunioni/firma', $firma + ['password' => 'Registro2026'])->assertSessionHasNoErrors();
        $this->assertSame('in_firma', $r->fresh()->stato);
        $this->come('docente.matematica');
        $this->post('/riunioni/firma', $firma + ['password' => 'Registro2026']);
        $this->assertSame(1, $r->partecipanti()->whereNotNull('firmata_il')->count());
        $this->come('docente.scienze');
        $this->get('/riunioni/firma')->assertOk()->assertSee($r->titolo);
        $this->post('/riunioni/firma', $firma + ['password' => 'Registro2026'])->assertSessionHasNoErrors();
        $this->assertSame('terminata', $r->fresh()->stato);
        // Ora i partecipanti leggono verbale, delibera e allegato; gli estranei no.
        $this->come('docente.matematica');
        $d = $r->delibere()->first();
        foreach (["/riunioni/{$r->id}/pdf/verbale", "/riunioni/delibere/{$d->id}/pdf", '/allegati/'.$r->allegati()->first()->id] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/riunioni/delibere?q=museo')->assertOk()->assertSee('Visita al museo');
        $this->post("/riunioni/{$r->id}/riapri", ['a' => 'verbale'])->assertForbidden();
        $this->come('studente1');
        $this->get("/riunioni/delibere/{$d->id}/pdf")->assertForbidden();
        $this->get('/allegati/'.$r->allegati()->first()->id)->assertForbidden();
        $this->get('/riunioni/delibere')->assertOk()->assertDontSee('Visita al museo');
        $this->come('dirigente');
        $this->post("/riunioni/{$r->id}/riapri", ['a' => 'verbale'])->assertSessionHasNoErrors();
        $this->assertSame(['in_corso', 0], [$r->fresh()->stato, $r->partecipanti()->whereNotNull('firmata_il')->count()]);
        $this->assertSame(1, Delibera::where('riunione_id', $r->id)->count());
    }

    public function test_firma_disegnata_e_documento_alterato(): void
    {
        $r = Riunione::where('stato', 'in_firma')->firstOrFail();
        $r->update(['firma' => 'grafica']);
        $this->come('dirigente');
        $dati = ['riunioni' => [$r->id], 'firma' => 'grafica', 'confermo' => 1];
        $this->post('/riunioni/firma', $dati + ['immagine' => 'data:image/svg+xml;base64,PHN2Zz4='])->assertSessionHasErrors('immagine');
        $img = imagecreatetruecolor(60, 20);
        ob_start();
        imagejpeg($img);
        $jpeg = 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
        // Se il testo cambia fuori dal registro, l'impronta non torna e la firma viene rifiutata.
        $testo = $r->verbale;
        DB::table('riunioni')->where('id', $r->id)->update(['verbale' => '<p>Alterato</p>']);
        $this->post('/riunioni/firma', $dati + ['immagine' => $jpeg])->assertSessionHasErrors();
        DB::table('riunioni')->where('id', $r->id)->update(['verbale' => $testo]);
        $this->post('/riunioni/firma', $dati + ['immagine' => $jpeg])->assertSessionHasNoErrors();
        $this->assertNotNull(Partecipante::where(['riunione_id' => $r->id, 'user_id' => auth()->id()])->first()->firma_immagine);
        $this->get("/riunioni/{$r->id}/pdf/verbale")->assertOk();
        $this->post("/riunioni/{$r->id}/riapri", ['a' => 'termina'])->assertSessionHasNoErrors();
        $this->assertSame('terminata', $r->fresh()->stato);
    }

    public function test_tipi_e_modelli(): void
    {
        $this->come('segreteria');
        $this->post('/riunioni/tipi', ['nome' => 'Commissione orario', 'ambito' => 'istituto', 'gruppi' => ['dirigenza'], 'firma' => 'nessuna', 'firmatari' => 'presidenza', 'attivo' => 1])->assertSessionHasNoErrors();
        $t = TipoRiunione::firstWhere('nome', 'Commissione orario');
        $this->post('/riunioni', ['tipo_id' => $t->id, 'data' => '2026-12-10', 'inizio' => '18:00', 'durata' => 30, 'aula_id' => Aula::first()->id])->assertSessionHasNoErrors();
        $this->delete("/riunioni/tipi/{$t->id}")->assertSessionHasErrors();
        $r = Riunione::where('tipo_id', $t->id)->first();
        $this->post("/riunioni/{$r->id}/convoca", ['azione' => 'invia', 'convocazione' => 'Venite'])->assertSessionHasNoErrors();
        $this->come('dirigente');
        $this->post("/riunioni/{$r->id}/avvia");
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'chiudi', 'verbale' => 'Fatto'])->assertSessionHasErrors();
        $this->post("/riunioni/{$r->id}/appello", ['presenze' => $r->partecipanti->mapWithKeys(fn ($p) => [$p->id => ['presenza' => 'presente']])->all()]);
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'chiudi', 'verbale' => 'Fatto'])->assertSessionHasNoErrors();
        $this->assertSame('terminata', $r->fresh()->stato);
        $this->come('docente.arte');
        $this->get('/riunioni/tipi')->assertForbidden();
    }

    private function nuova(array $altro = []): Riunione
    {
        $this->come('segreteria');
        $this->post('/riunioni', $altro + ['tipo_id' => TipoRiunione::firstWhere('nome', 'Consiglio di classe')->id, 'classi' => [1], 'data' => '2026-12-10', 'inizio' => '17:00', 'durata' => 60])->assertSessionHasNoErrors();

        return Riunione::latest('id')->first();
    }

    public function test_il_dirigente_e_sempre_invitato_ma_convocato_solo_se_scelto(): void
    {
        $d = User::firstWhere('username', 'dirigente');
        $avvisi = fn () => DB::table('avvisi')->where('user_id', $d->id)->where('titolo', 'like', 'Convocazione:%')->count();
        $prima = $avvisi();
        $r = $this->nuova();
        $this->assertSame('dirigente', $r->partecipazione($d)->ruolo);
        $this->assertFalse($r->avvisa_dirigente);
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('Invia convocazione anche al dirigente scolastico');
        $this->post("/riunioni/{$r->id}/convoca", ['convocazione' => '<p>Testo</p>', 'azione' => 'invia'])->assertSessionHasNoErrors();
        $this->assertSame($prima, $avvisi());
        $this->post("/riunioni/{$r->id}/convoca", ['convocazione' => '<p>Testo</p>', 'azione' => 'invia', 'avvisa_dirigente' => 1])->assertSessionHasNoErrors();
        $this->assertSame($prima + 1, $avvisi());
        // La scelta fatta creando la riunione vale anche convocandone molte insieme.
        $si = $this->nuova(['avvisa_dirigente' => 1, 'inizio' => '18:30']);
        $no = $this->nuova(['inizio' => '20:00']);
        $this->post('/riunioni/convoca', ['riunioni' => [$si->id, $no->id]])->assertSessionHasNoErrors();
        $this->assertSame($prima + 2, $avvisi());
        // Resta un invitato come gli altri: si può togliere.
        $this->post("/riunioni/{$no->id}/partecipanti", ['togli' => [$no->partecipazione($d)->id => 1]])->assertSessionHasNoErrors();
        $this->assertNull($no->fresh()->partecipazione($d));
    }

    public function test_se_apre_il_dirigente_presiede_e_il_presidente_fa_da_segretario(): void
    {
        $r = $this->nuova();
        $ruoli = function () use (&$r) {
            return $r->partecipanti()->whereIn('ruolo', ['presidente', 'segretario'])->pluck('nome', 'ruolo')->all();
        };
        [$coordinatore, $segretario] = [$ruoli()['presidente'], $ruoli()['segretario']];
        $this->post("/riunioni/{$r->id}/convoca", ['convocazione' => '<p>Testo</p>', 'azione' => 'invia']);
        $d = $this->come('dirigente');
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->assertEquals(['presidente' => $d->nominativo, 'segretario' => $coordinatore], $ruoli());
        $this->assertSame('membro', $r->partecipanti()->firstWhere('nome', $segretario)->ruolo);
        // I ruoli si possono cambiare anche a riunione aperta.
        $tutti = $r->partecipanti()->get()->mapWithKeys(fn ($p) => [$p->id => match ($p->nome) {
            $coordinatore => 'membro', $segretario => 'segretario', default => $p->ruolo
        }])->all();
        $this->post("/riunioni/{$r->id}/partecipanti", ['ruoli' => $tutti])->assertSessionHasNoErrors();
        $this->assertSame($segretario, $ruoli()['segretario']);
        // Se apre un altro, i ruoli restano quelli previsti.
        $r = $this->nuova(['inizio' => '19:00']);
        $this->post("/riunioni/{$r->id}/convoca", ['convocazione' => '<p>Testo</p>', 'azione' => 'invia']);
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->assertSame($coordinatore, $ruoli()['presidente']);
    }
}
