<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\LogAttivita;
use App\Models\Mensa\Dieta;
use App\Models\Mensa\Disdetta;
use App\Models\Mensa\Iscrizione;
use App\Models\Mensa\Pasto;
use App\Models\Mensa\Piatto;
use App\Models\Mensa\Turno;
use App\Models\User;
use App\Services\Mensa;
use App\Support\ModuliRegistro;
use App\Support\VociMenu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MensaTest extends TestCase
{
    private const OGGI_DATA = '2026-12-10';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Impostazione::scrivi('modulo_mensa', '1');
        $this->alle('09:00');
    }

    private function alle(string $ora, string $giorno = self::OGGI_DATA): void
    {
        Carbon::setTestNow("$giorno $ora:00");
    }

    private function classe(): Classe
    {
        return Classe::orderBy('id')->first();
    }

    private function alunno(int $n): Alunno
    {
        return $this->classe()->alunni()->orderBy('cognome')->orderBy('nome')->get()[$n];
    }

    private function docenteDellaClasse(): User
    {
        return $this->classe()->cattedre()->with('docente.user')->get()->pluck('docente.user')->first(fn ($u) => $u && $u->ruolo === Ruolo::Docente);
    }

    private function docenteEstraneo(): User
    {
        $suoi = $this->classe()->cattedre()->pluck('docente_id')->push($this->classe()->coordinatore_id);

        return User::where('ruolo', 'docente')->whereHas('docente', fn ($q) => $q->whereNotIn('id', $suoi->filter()))->firstOrFail();
    }

    private function genitore(Alunno $a): User
    {
        return $a->genitori()->first()->user;
    }

    private function classeConfermata(array $presenti): void
    {
        $this->post("/mensa/classi/{$this->classe()->id}", ['presenti' => $presenti]);
    }

    private function certificato(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('certificato.pdf', '%PDF-1.4 celiachia segretissima');
    }

    public function test_il_modulo_parte_spento_e_si_propone_solo_al_primo_ciclo(): void
    {
        DB::table('impostazioni')->where('chiave', 'modulo_mensa')->delete();
        Cache::flush();
        $this->assertFalse(ModuliRegistro::acceso('mensa'));
        $this->assertNotContains('mensa', ModuliRegistro::predefiniti());
        $this->assertNotContains('mensa', ModuliRegistro::predefiniti(['secondo_grado']));
        $this->assertContains('mensa', ModuliRegistro::predefiniti(['primaria']));
        $this->assertContains('mensa', ModuliRegistro::predefiniti(['primo_grado']));
        $this->assertTrue(ModuliRegistro::adatto('mensa'));
        foreach (['dirigente', 'genitore1', 'docente.italiano'] as $u) {
            $this->come($u);
            foreach (['', '/menu', '/iscritti', '/cucina', '/alunni/1', '/diete'] as $x) {
                $this->get("/mensa$x")->assertNotFound();
            }
            $this->assertStringNotContainsString('/mensa', json_encode(VociMenu::per(auth()->user()), JSON_UNESCAPED_SLASHES));
        }
        $this->come('dirigente');
        $this->get('/incarichi/nuovo')->assertOk()->assertDontSee('Mensa: cura');
        $this->put('/impostazioni/moduli/mensa', ['acceso' => 1])->assertSessionHasNoErrors();
        $this->get('/mensa')->assertOk();
        $this->get('/incarichi/nuovo')->assertSee('Mensa: cura');
    }

    public function test_chi_gestisce_dirigenza_segreteria_e_incaricati(): void
    {
        $tecnico = User::create(['username' => 'tecnico', 'cognome' => 'Bruni', 'nome' => 'Carla', 'password' => 'Registro2026', 'ruolo' => Ruolo::Ata, 'attivo' => true, 'cambio_password' => false]);
        $this->actingAs($tecnico);
        foreach (['iscritti', 'cucina', 'diete', 'conteggi', 'impostazioni', "classi/{$this->classe()->id}"] as $x) {
            $this->get("/mensa/$x")->assertForbidden();
        }
        $this->come('segreteria');
        $this->post('/incarichi', ['tipo' => 'mensa', 'persone' => [$tecnico->id], 'dal' => '2026-12-01'])->assertForbidden();
        $this->come('dirigente');
        $this->post('/incarichi', ['tipo' => 'mensa', 'persone' => [$tecnico->id], 'dal' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame(1, Incarico::attivi()->where('tipo', 'mensa')->count());
        foreach ([$tecnico->id, User::firstWhere('username', 'segreteria')->id, User::firstWhere('username', 'dirigente')->id] as $id) {
            $this->actingAs(User::find($id));
            foreach (['', 'iscritti', "iscritti?classe={$this->classe()->id}", 'cucina', 'diete', 'conteggi', 'impostazioni', 'menu', "classi/{$this->classe()->id}", "alunni/{$this->alunno(0)->id}"] as $x) {
                $this->get("/mensa/$x")->assertOk();
            }
        }
    }

    public function test_famiglie_solo_i_propri_figli_e_lo_studente_minorenne_non_legge_il_motivo(): void
    {
        $a = $this->alunno(0);
        $altro = $this->alunno(1);
        $dieta = Dieta::where('alunno_id', $a->id)->firstOrFail();
        $dieta->update(['motivo' => 'MOTIVORISERVATO']);
        Storage::put($dieta->percorso, Crypt::encryptString('%PDF-1.4 x'));
        $dieta->update(['sha256' => hash('sha256', '%PDF-1.4 x')]);

        $this->actingAs($this->genitore($a));
        $this->get('/mensa')->assertOk();
        $this->get("/mensa/alunni/{$a->id}")->assertOk()->assertSee('MOTIVORISERVATO')->assertSee('Scarica il certificato');
        $this->get("/mensa/diete/{$dieta->id}/certificato")->assertOk();
        $this->get("/mensa/alunni/{$altro->id}")->assertForbidden();
        $this->post("/mensa/alunni/{$altro->id}/disdette", ['data' => '2026-12-11'])->assertForbidden();
        $this->post("/mensa/alunni/{$altro->id}/diete", ['tipo' => 'altro', 'indicazione' => 'x'])->assertForbidden();
        foreach (['iscritti', 'cucina', 'diete', 'conteggi', 'impostazioni', "classi/{$this->classe()->id}"] as $x) {
            $this->get("/mensa/$x")->assertForbidden();
        }

        $this->actingAs($this->genitore($altro));
        $this->get("/mensa/alunni/{$a->id}")->assertForbidden();
        $this->get("/mensa/diete/{$dieta->id}/certificato")->assertForbidden();
        $this->delete("/mensa/diete/{$dieta->id}")->assertForbidden();

        $this->actingAs($a->user);
        $this->get("/mensa/alunni/{$a->id}")->assertOk()->assertSee('senza glutine')->assertDontSee('MOTIVORISERVATO')->assertDontSee('Scarica il certificato')->assertDontSee('Chiedi una dieta');
        $this->get("/mensa/diete/{$dieta->id}/certificato")->assertForbidden();
        $this->post("/mensa/alunni/{$a->id}/disdette", ['data' => '2026-12-11'])->assertForbidden();
        $this->get("/mensa/alunni/{$altro->id}")->assertForbidden();
    }

    public function test_il_docente_vede_solo_l_indicazione_pratica(): void
    {
        $a = $this->alunno(0);
        $dieta = Dieta::where('alunno_id', $a->id)->firstOrFail();
        $dieta->update(['tipo' => 'etico_religiosa', 'motivo' => 'MOTIVORISERVATO', 'indicazione' => 'senza maiale']);

        $this->actingAs($this->docenteDellaClasse());
        $this->get("/mensa/classi/{$this->classe()->id}")->assertOk()->assertSee('senza maiale')->assertDontSee('MOTIVORISERVATO')->assertDontSee('religios');
        $this->get("/mensa/alunni/{$a->id}")->assertForbidden();
        $this->get('/mensa/diete')->assertForbidden();
        $this->get("/mensa/diete/{$dieta->id}/certificato")->assertForbidden();
        $this->get('/mensa/cucina')->assertForbidden();
        $this->put("/mensa/diete/{$dieta->id}", ['esito' => 'approvata', 'indicazione' => 'x'])->assertForbidden();

        $this->actingAs($this->docenteEstraneo());
        $this->get("/mensa/classi/{$this->classe()->id}")->assertForbidden();
        $this->post("/mensa/classi/{$this->classe()->id}", ['presenti' => []])->assertForbidden();
    }

    public function test_dopo_l_ora_limite_cambia_solo_chi_gestisce_e_resta_traccia(): void
    {
        $a = $this->alunno(0);
        $this->actingAs($this->genitore($a));
        $this->post("/mensa/alunni/{$a->id}/disdette", ['data' => self::OGGI_DATA])->assertSessionHasNoErrors();
        $this->delete("/mensa/alunni/{$a->id}/disdette", ['data' => self::OGGI_DATA])->assertSessionHasNoErrors();
        $this->assertSame(0, Disdetta::count());
        $this->alle('10:00');
        $this->post("/mensa/alunni/{$a->id}/disdette", ['data' => self::OGGI_DATA])->assertSessionHasErrors('data');
        $this->post("/mensa/alunni/{$a->id}/disdette", ['data' => '2026-12-09'])->assertSessionHasErrors('data');
        $this->post("/mensa/alunni/{$a->id}/disdette", ['data' => '2026-12-13'])->assertSessionHasErrors('data'); // domenica
        $this->post("/mensa/alunni/{$a->id}/disdette", ['data' => '2026-12-11'])->assertSessionHasNoErrors();

        $docente = $this->docenteDellaClasse();
        $this->actingAs($docente);
        $this->post("/mensa/classi/{$this->classe()->id}", ['presenti' => [$a->id]])->assertForbidden();
        $this->alle('09:59');
        $this->post("/mensa/classi/{$this->classe()->id}", ['presenti' => [$a->id], 'adulti' => [$docente->id]])->assertSessionHasNoErrors();
        $this->assertTrue(Pasto::where('alunno_id', $a->id)->first()->presente);
        $this->assertSame(1, Pasto::where('user_id', $docente->id)->count());
        $this->assertNull(Pasto::whereNotNull('corretto_il')->first());
        // Il giorno dopo il docente non cambia più il giorno prima, e nessuno conferma il futuro.
        $this->alle('08:00', '2026-12-11');
        $this->post("/mensa/classi/{$this->classe()->id}?data=".self::OGGI_DATA, ['presenti' => []])->assertForbidden();
        $this->come('segreteria');
        $this->post("/mensa/classi/{$this->classe()->id}?data=2026-12-14", ['presenti' => []])->assertForbidden();
        $this->post("/mensa/classi/{$this->classe()->id}?data=".self::OGGI_DATA, ['presenti' => [], 'adulti' => [$docente->id]])->assertSessionHasNoErrors();
        $p = Pasto::where('alunno_id', $a->id)->first();
        $this->assertFalse($p->presente);
        $this->assertSame(auth()->id(), $p->corretto_da);
        $this->assertTrue(LogAttivita::where('oggetto', 'Classe')->where('azione', 'modifica')->get()->contains(fn ($l) => str_contains(json_encode($l->dati), 'ora limite')));
        $this->get("/mensa/classi/{$this->classe()->id}?data=".self::OGGI_DATA)->assertSee('Corretta dopo');
    }

    public function test_dagli_iscritti_si_tolgono_gli_assenti_del_registro(): void
    {
        $c = $this->classe();
        EventoPresenza::where('data', self::OGGI_DATA)->delete();
        $evento = fn (int $n, string $tipo, ?int $ora = null) => EventoPresenza::create(['alunno_id' => $this->alunno($n)->id, 'classe_id' => $c->id, 'data' => self::OGGI_DATA, 'tipo' => $tipo, 'ora' => $ora, 'registrata_da' => 1]);
        $evento(0, 'assenza');
        $evento(2, 'uscita', 4);   // esce prima del pasto delle 13
        $evento(4, 'ritardo', 6);  // entra all'ora che comincia alle 13: mangia
        $motivi = fn () => app(Mensa::class)->attesi(collect([$c]), today())[$c->id]->mapWithKeys(fn ($r) => [$r->alunno->id => $r->motivo]);
        $m = $motivi();
        $this->assertSame('assente', $m[$this->alunno(0)->id]);
        $this->assertSame('esce prima del pasto', $m[$this->alunno(2)->id]);
        $this->assertNull($m[$this->alunno(4)->id]);
        EventoPresenza::where('alunno_id', $this->alunno(2)->id)->update(['ora' => 6]);
        $this->assertNull($motivi()[$this->alunno(2)->id]);
        // Senza registro contano i soli iscritti.
        Impostazione::scrivi('modulo_registro', '0');
        $this->assertNull($motivi()[$this->alunno(0)->id]);
    }

    public function test_foglio_cucina_e_conteggi(): void
    {
        EventoPresenza::where('data', self::OGGI_DATA)->delete();
        $primo = $this->alunno(0);
        Dieta::where('alunno_id', $this->alunno(2)->id)->update(['stato' => 'approvata']);
        $c = $this->classe();
        $foglio = app(Mensa::class)->foglio(today())->first();
        // Sei iscritti: il giovedì ci sono tutti, uno porta il pasto da casa.
        $this->assertSame([5, 1, false], [$foglio->pasti, $foglio->da_casa, $foglio->confermata]);
        // Il turno è quello della classe, con la sua ora.
        $this->assertSame(['Primo turno', '13:00'], [$foglio->turno?->nome, app(Mensa::class)->oraPasto($foglio->turno)]);
        $this->assertSame([['chi' => $primo->nome.' '.mb_substr($primo->cognome, 0, 1).'.', 'indicazione' => 'senza glutine']], $foglio->sanitarie);
        $this->assertSame(['senza carne né pesce' => 1], $foglio->altre);

        $this->come('segreteria');
        $this->classeConfermata([$primo->id, $this->alunno(1)->id, $this->alunno(5)->id]);
        $foglio = app(Mensa::class)->foglio(today())->first();
        $this->assertSame([2, 1, true], [$foglio->pasti, $foglio->da_casa, $foglio->confermata]);
        $this->get('/mensa/cucina')->assertOk()->assertSee('senza glutine')->assertDontSee($this->alunno(2)->cognome);
        $csv = $this->get('/mensa/cucina/esporta/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString($c->nome, $csv);
        $this->assertStringNotContainsString($primo->cognome, $csv);
        $this->get('/mensa/cucina/esporta/pdf')->assertOk();
        $this->get('/mensa/cucina/esporta/xlsx')->assertOk();

        $this->put('/mensa/impostazioni', ['mensa_ora_limite' => '10:00', 'mensa_ora_pasto' => '12:30', 'mensa_prezzo' => '4.50', 'mensa_settimane' => 4])->assertSessionHasNoErrors();
        $this->post('/mensa/fasce', ['nome' => 'Ridotta', 'prezzo' => 2])->assertSessionHasNoErrors();
        Iscrizione::where('alunno_id', $this->alunno(1)->id)->update(['fascia_id' => DB::table('mensa_fasce')->value('id')]);
        $righe = app(Mensa::class)->conteggi(today()->startOfMonth())->keyBy(fn ($r) => $r->alunno->id);
        $this->assertSame([1, 4.5], [$righe[$primo->id]->pasti, $righe[$primo->id]->totale]);
        $this->assertSame(2.0, $righe[$this->alunno(1)->id]->totale);
        $this->assertSame([0, 1], [$righe[$this->alunno(5)->id]->pasti, $righe[$this->alunno(5)->id]->da_casa]);
        $this->assertArrayNotHasKey($this->alunno(2)->id, $righe->all());
        $this->get('/mensa/conteggi?mese=2026-12')->assertOk()->assertSee('non riscuote pagamenti')->assertSee('Giorni senza presenze confermate');
        $this->assertStringContainsString('4,50', $this->get('/mensa/conteggi/esporta/csv?mese=2026-12')->streamedContent());
    }

    public function test_la_dieta_si_chiede_con_il_certificato_cifrato_e_si_approva(): void
    {
        $a = $this->alunno(3);
        $this->actingAs($this->genitore($a));
        $this->post("/mensa/alunni/{$a->id}/diete", ['tipo' => 'sanitaria', 'indicazione' => 'senza lattosio'])->assertSessionHasErrors('certificato');
        $this->post("/mensa/alunni/{$a->id}/diete", ['tipo' => 'sanitaria', 'indicazione' => 'senza lattosio', 'certificato' => UploadedFile::fake()->createWithContent('finto.pdf', 'non sono un pdf')])->assertSessionHasErrors('certificato');
        $this->post("/mensa/alunni/{$a->id}/diete", ['tipo' => 'sanitaria', 'indicazione' => 'senza lattosio', 'motivo' => 'MOTIVORISERVATO', 'certificato' => $this->certificato()])->assertSessionHasNoErrors();
        $d = Dieta::where('alunno_id', $a->id)->firstOrFail();

        $grezza = (array) DB::table('mensa_diete')->find($d->id);
        $this->assertStringNotContainsString('lattosio', $grezza['indicazione']);
        $this->assertStringNotContainsString('MOTIVORISERVATO', $grezza['motivo']);
        $this->assertStringNotContainsString('certificato', $grezza['nome_file']);
        $this->assertStringNotContainsString('segretissima', Storage::get($d->percorso));
        $this->assertTrue(Avviso::where('evento', 'mensa')->where('user_id', User::firstWhere('username', 'segreteria')->id)->exists());

        $this->come('segreteria');
        $this->put("/mensa/diete/{$d->id}", ['esito' => 'approvata', 'indicazione' => 'senza latte'])->assertSessionHasErrors('scadenza');
        $this->put("/mensa/diete/{$d->id}", ['esito' => 'respinta', 'indicazione' => 'senza latte'])->assertSessionHasErrors('risposta');
        $this->put("/mensa/diete/{$d->id}", ['esito' => 'approvata', 'indicazione' => 'senza latte', 'scadenza' => '2026-12-01'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertTrue($d->scaduta());
        $this->get('/mensa/diete')->assertSee('Scaduta: resta attiva')->assertSee('MOTIVORISERVATO');
        $this->assertStringContainsString('segretissima', $this->get("/mensa/diete/{$d->id}/certificato")->assertOk()->streamedContent());
        $this->assertTrue(Avviso::where('evento', 'mensa')->where('user_id', $this->genitore($a)->id)->exists());

        // Nel registro delle attività non finisce nulla di ciò che la dieta rivela.
        $log = LogAttivita::all()->toJson();
        foreach (['lattosio', 'senza latte', 'MOTIVORISERVATO', 'sanitaria', 'certificato.pdf'] as $x) {
            $this->assertStringNotContainsString($x, $log);
        }

        // Approvata, la famiglia non la toglie da sola; chi gestisce la conclude.
        $this->actingAs($this->genitore($a));
        $this->delete("/mensa/diete/{$d->id}")->assertForbidden();
        $this->come('segreteria');
        $this->post("/mensa/diete/{$d->id}/chiudi")->assertSessionHasNoErrors();
        $this->delete("/mensa/diete/{$d->id}")->assertSessionHasNoErrors();
        Storage::assertMissing($d->percorso);
    }

    public function test_iscrizioni_turni_e_menu(): void
    {
        $this->come('segreteria');
        $c = Classe::orderByDesc('id')->first();
        $ids = $c->alunni()->pluck('alunni.id')->all();
        $this->post('/mensa/iscritti', ['classe_id' => $c->id, 'alunni' => $ids, 'dal' => self::OGGI_DATA])->assertSessionHasErrors('giorni');
        // Un alunno di un'altra classe non entra.
        $this->post('/mensa/iscritti', ['classe_id' => $c->id, 'alunni' => [...$ids, $this->alunno(0)->id], 'giorni' => [4], 'dal' => '2026-12-01', 'da_casa' => 1])->assertSessionHasNoErrors();
        $this->assertSame(count($ids), Iscrizione::whereIn('alunno_id', $ids)->where('da_casa', true)->count());
        $this->assertFalse(Iscrizione::where('alunno_id', $this->alunno(0)->id)->first()->da_casa);
        $this->post('/mensa/iscritti', ['classe_id' => $c->id, 'alunni' => $ids, 'azione' => 'togli'])->assertSessionHasNoErrors();
        $this->assertSame(count($ids), Iscrizione::whereIn('alunno_id', $ids)->whereDate('al', '2026-12-09')->count());

        $this->post('/mensa/turni', ['nome' => 'Secondo', 'ora' => '13:45', 'classi' => [$this->classe()->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('mensa_turno_classi')->where('classe_id', $this->classe()->id)->count());
        $this->delete('/mensa/turni/'.Turno::where('nome', 'Secondo')->value('id'))->assertSessionHasNoErrors();

        $this->put('/mensa/menu', ['settimana' => 2, 'piatti' => [1 => 'Orzo e verdure', 2 => ''], 'allergeni' => [1 => ['glutine']]])->assertSessionHasNoErrors();
        $this->assertSame(['glutine'], Piatto::where(['settimana' => 2, 'giorno' => 1])->first()->allergeni);
        $this->put('/mensa/menu', ['settimana' => 2, 'piatti' => [1 => 'x'], 'allergeni' => [1 => ['inventato']]])->assertSessionHasErrors();
        $this->actingAs($this->genitore($this->alunno(0)));
        $this->get('/mensa/menu?settimana=2')->assertOk()->assertSee('Orzo e verdure')->assertSee('cereali con glutine')->assertDontSee('Salva il menu');
        $this->put('/mensa/menu', ['settimana' => 2, 'piatti' => [1 => 'x']])->assertForbidden();
    }

    public function test_funziona_con_registro_e_protocollo_spenti(): void
    {
        Impostazione::scrivi('modulo_registro', '0');
        Impostazione::scrivi('modulo_protocollo', '0');
        $this->come('segreteria');
        foreach (['', '/iscritti', '/cucina', '/diete', '/conteggi', '/impostazioni', '/menu', "/classi/{$this->classe()->id}", "/alunni/{$this->alunno(0)->id}"] as $x) {
            $this->get("/mensa$x")->assertOk();
        }
        $this->actingAs($this->docenteDellaClasse());
        $this->classeConfermata([$this->alunno(0)->id]);
        $this->assertSame(1, Pasto::where('presente', true)->whereNotNull('alunno_id')->count());
        $this->actingAs($this->genitore($this->alunno(0)));
        $this->get('/mensa')->assertOk();
        $this->assertStringContainsString('/mensa', json_encode(VociMenu::per(auth()->user()), JSON_UNESCAPED_SLASHES));
    }

    public function test_annullare_una_disdetta_non_segna_presente_un_assente(): void
    {
        $classe = $this->classe();
        [$a, $b] = [$this->alunno(0), $this->alunno(1)];
        $url = fn (Alunno $x) => "/mensa/alunni/{$x->id}/disdette";
        foreach ([$a, $b] as $x) {
            Iscrizione::updateOrCreate(['alunno_id' => $x->id, 'anno_scolastico_id' => $classe->anno_scolastico_id], ['giorni' => [1, 2, 3, 4, 5], 'dal' => '2026-09-14', 'al' => null, 'da_casa' => false]);
            EventoPresenza::where(['alunno_id' => $x->id, 'data' => self::OGGI_DATA])->delete();
            Pasto::create(['alunno_id' => $x->id, 'classe_id' => $classe->id, 'data' => self::OGGI_DATA, 'presente' => $x->is($b)]);
        }
        $presente = fn (Alunno $x) => Pasto::firstWhere(['alunno_id' => $x->id, 'data' => self::OGGI_DATA])->presente;
        // Senza disdetta non cambia nulla: chi non era a pasto resta fuori.
        $this->come('segreteria');
        $this->delete($url($a), ['data' => self::OGGI_DATA])->assertSessionHasNoErrors();
        $this->assertFalse($presente($a));
        $this->post($url($b), ['data' => self::OGGI_DATA])->assertSessionHasNoErrors();
        $this->assertFalse($presente($b));
        $this->delete($url($b), ['data' => self::OGGI_DATA])->assertSessionHasNoErrors();
        $this->assertTrue($presente($b));
    }

    public function test_togliere_non_allunga_un_periodo_finito_e_il_certificato_segue_l_alunno(): void
    {
        $a = $this->alunno(0);
        $i = Iscrizione::updateOrCreate(['alunno_id' => $a->id, 'anno_scolastico_id' => $this->classe()->anno_scolastico_id], ['giorni' => [1], 'dal' => '2026-09-14', 'al' => '2026-10-31', 'da_casa' => false]);
        $this->come('segreteria');
        $this->post('/mensa/iscritti', ['classe_id' => $this->classe()->id, 'alunni' => [$a->id], 'azione' => 'togli'])->assertSessionHasNoErrors();
        $this->assertSame('2026-10-31', $i->fresh()->al->format('Y-m-d'));

        Storage::put('prova/certificato', 'x');
        $nuovo = $a->replicate(['matricola', 'codice_sidi', 'user_id', 'codice_fiscale'])->fill(['codice_fiscale' => $this->fiscale('Prova', 'Zeno')]);
        $nuovo->save();
        Dieta::create(['alunno_id' => $nuovo->id, 'tipo' => 'sanitaria', 'indicazione' => 'x', 'percorso' => 'prova/certificato']);
        $nuovo->delete();
        Storage::assertMissing('prova/certificato');
    }
}
