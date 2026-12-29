<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Attivita;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\DocumentoDidattico;
use App\Models\FormazioneLavoro;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Documento;
use App\Models\Fsl\Giornata;
use App\Models\Fsl\Obiettivo;
use App\Models\Fsl\Percorso;
use App\Models\Fsl\Struttura;
use App\Models\Incarico;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\LogAttivita;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\ArchivioRegistri;
use App\Services\ConvenzioniFsl;
use App\Services\Documenti;
use App\Services\ScuolaLavoro;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScuolaLavoroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function fsl(): ScuolaLavoro
    {
        return app(ScuolaLavoro::class);
    }

    private function ore(int $alunno): int
    {
        return (int) FormazioneLavoro::where('alunno_id', $alunno)->where('nel_triennio', true)->sum('minuti');
    }

    private const DATI = ['titolo' => 'Visita al laboratorio', 'tipo' => 'interna', 'dal' => '2026-11-02', 'al' => '2026-11-03', 'ore' => '5.5'];

    private function scansione(string $nome = 'scansione.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, Pdf::loadHTML('<p>'.$nome.'</p>')->output());
    }

    private function p7m(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('convenzione.pdf.p7m', "\x30\x82\x01\x00\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x07\x02".random_bytes(300));
    }

    // --- Permessi

    public function test_pagine_per_ruolo(): void
    {
        $si = fn (string $chi, array $url) => $this->pagine($chi, $url, 200);
        $no = fn (string $chi, array $url) => $this->pagine($chi, $url, 403);
        $percorso = 'scuola-lavoro/percorsi/1';
        $tutte = ['scuola-lavoro', 'scuola-lavoro/classi/2', 'scuola-lavoro/classi/3', 'scuola-lavoro/studenti/25', 'scuola-lavoro/percorsi', $percorso, 'scuola-lavoro/percorsi/nuovo/3', 'scuola-lavoro/strutture', 'scuola-lavoro/strutture/1', 'scuola-lavoro/convenzioni/1', 'scuola-lavoro/convenzioni/3'];
        $si('dirigente', [...$tutte, 'scuola-lavoro/ore-minime']);
        $si('docente.informatica', $tutte); // referente di istituto
        $no('docente.informatica', ['scuola-lavoro/ore-minime']);
        // Referente della 5ª A e coordinatore della 5ª A: solo quella classe.
        foreach (['docente.inglese', 'docente.italiano'] as $chi) {
            $si($chi, ['scuola-lavoro', 'scuola-lavoro/classi/3', 'scuola-lavoro/studenti/25', $percorso, 'scuola-lavoro/strutture']);
            $no($chi, ['scuola-lavoro/classi/2', 'scuola-lavoro/classi/4', 'scuola-lavoro/studenti/13', 'scuola-lavoro/percorsi/nuovo/2', 'scuola-lavoro/strutture/1', 'scuola-lavoro/convenzioni/1', 'scuola-lavoro/documenti/1']);
        }
        // Docente senza nomina, anche se insegna nella classe.
        $no('docente.scienze', ['scuola-lavoro', 'scuola-lavoro/classi/3', 'scuola-lavoro/studenti/25', $percorso, 'scuola-lavoro/strutture', 'scuola-lavoro/convenzioni/1']);
        // Tutor interno: il percorso, non le ore della classe.
        $si('docente.arte', ['scuola-lavoro', 'scuola-lavoro/percorsi', $percorso]);
        $no('docente.arte', ['scuola-lavoro/classi/3', 'scuola-lavoro/percorsi/nuovo/3', 'scuola-lavoro/convenzioni/1']);
        // Segreteria: convenzioni e consultazione, non le classi.
        $si('segreteria', ['scuola-lavoro/strutture', 'scuola-lavoro/convenzioni/1', 'scuola-lavoro/studenti/25', $percorso, 'scuola-lavoro/percorsi']);
        $no('segreteria', ['scuola-lavoro', 'scuola-lavoro/classi/3', 'scuola-lavoro/ore-minime']);
        foreach (['studente25', 'genitore25'] as $chi) {
            $si($chi, ['scuola-lavoro/studenti/25', $percorso, 'famiglia/25/documenti']);
            $no($chi, ['scuola-lavoro/studenti/26', 'scuola-lavoro/classi/3', 'scuola-lavoro/strutture', 'scuola-lavoro/convenzioni/1', 'scuola-lavoro/percorsi']);
        }
        $no('genitore26', ['scuola-lavoro/studenti/25', $percorso, "$percorso/patto", 'scuola-lavoro/documenti/'.Percorso::first()->firmata->id]);
    }

    private function pagine(string $chi, array $url, int $stato): void
    {
        $this->come($chi);
        foreach ($url as $x) {
            $this->assertSame($stato, $this->get("/$x")->status(), "$chi, /$x");
        }
    }

    public function test_solo_chi_segue_la_classe_inserisce_e_corregge_le_ore(): void
    {
        foreach (['docente.scienze', 'segreteria', 'docente.matematica', 'studente25', 'genitore25', 'docente.arte'] as $chi) {
            $this->come($chi);
            $this->post('/scuola-lavoro/classi/3/ore', self::DATI + ['alunni' => [25]])->assertForbidden();
            $this->post('/scuola-lavoro/studenti/25/ore', self::DATI)->assertForbidden();
            $this->put('/scuola-lavoro/studenti/25/monte-ore', ['ore' => 1, 'motivo' => 'x'])->assertForbidden();
        }
        $prima = $this->ore(25);
        $this->come('docente.inglese');
        $this->post('/scuola-lavoro/classi/3/ore', self::DATI + ['alunni' => [25, 26]])->assertSessionHasNoErrors()->assertSessionHas('ok', 'Ore registrate per 2 studenti.');
        $this->assertSame($prima + 330, $this->ore(25));
        // La stessa attività non si conta due volte.
        $this->post('/scuola-lavoro/classi/3/ore', self::DATI + ['alunni' => [25, 27]])->assertSessionHas('ok', 'Ore registrate per uno studente. 1 avevano già questa attività e non sono cambiati.');
        $this->assertSame($prima + 330, $this->ore(25));
        // Uno studente di un'altra classe non passa.
        $this->post('/scuola-lavoro/classi/3/ore', ['titolo' => 'Altro'] + self::DATI + ['alunni' => [25, 13]])->assertSessionHasErrors();
        $this->post('/scuola-lavoro/studenti/13/ore', self::DATI)->assertForbidden();

        $f = FormazioneLavoro::where('titolo', 'Visita al laboratorio')->where('alunno_id', 25)->first();
        $this->come('docente.matematica');
        $this->put("/scuola-lavoro/ore/{$f->id}", self::DATI)->assertForbidden();
        $this->delete("/scuola-lavoro/ore/{$f->id}")->assertForbidden();
        $this->come('docente.italiano');
        $this->put("/scuola-lavoro/ore/{$f->id}", ['ore' => 8] + self::DATI)->assertSessionHasNoErrors();
        $this->assertSame($prima + 480, $this->ore(25));
        $this->delete("/scuola-lavoro/ore/{$f->id}")->assertSessionHasNoErrors();
        $this->assertSame($prima, $this->ore(25));
        // Date future e ore senza senso.
        $this->post('/scuola-lavoro/studenti/25/ore', ['al' => '2027-01-10'] + self::DATI)->assertSessionHasErrors('al');
        $this->post('/scuola-lavoro/studenti/25/ore', ['ore' => 0] + self::DATI)->assertSessionHasErrors('ore');
    }

    public function test_le_ore_automatiche_non_si_modificano_a_mano(): void
    {
        $this->come('dirigente');
        foreach ([FormazioneLavoro::whereNotNull('attivita_id')->first(), FormazioneLavoro::whereNotNull('percorso_id')->first()] as $f) {
            $this->put("/scuola-lavoro/ore/{$f->id}", self::DATI)->assertStatus(422);
            $this->delete("/scuola-lavoro/ore/{$f->id}")->assertStatus(422);
        }
    }

    public function test_nomine_dei_referenti(): void
    {
        $this->come('segreteria');
        $this->get('/incarichi/nuovo?tipo=fsl_istituto')->assertOk()->assertDontSee('Gestirà le ore');
        $this->post('/incarichi', ['tipo' => 'fsl_istituto', 'persone' => [User::firstWhere('username', 'docente.scienze')->id], 'dal' => '2026-12-10'])->assertForbidden();

        $this->come('dirigente');
        $this->get('/incarichi/nuovo?tipo=fsl_istituto')->assertOk()->assertSee('Gestirà le ore');
        $scienze = User::firstWhere('username', 'docente.scienze')->id;
        $arte = User::firstWhere('username', 'docente.arte')->id;
        // Più referenti per la stessa classe, con decreto protocollato.
        $this->post('/incarichi', ['tipo' => 'fsl_classe', 'classe_id' => 2, 'persone' => [$scienze, $arte], 'dal' => '2026-12-10', 'invia' => 1, 'protocolla' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, Incarico::where('tipo', 'fsl_classe')->where('classe_id', 2)->whereNotNull('decreto')->count());
        $this->assertSame(2, Registrazione::where('tipo', 'nomina_incarico')->where('oggetto', 'like', '%Referente FSL di classe, classe 3ª A%')->count());
        // Non nel biennio, non uno studente.
        $this->post('/incarichi', ['tipo' => 'fsl_classe', 'classe_id' => 1, 'persone' => [$scienze], 'dal' => '2026-12-10'])->assertSessionHasErrors();
        $this->post('/incarichi', ['tipo' => 'fsl_istituto', 'persone' => [User::firstWhere('username', 'studente25')->id], 'dal' => '2026-12-10'])->assertSessionHasErrors();

        $this->pagine('docente.scienze', ['scuola-lavoro', 'scuola-lavoro/classi/2'], 200);
        $this->pagine('docente.scienze', ['scuola-lavoro/classi/3'], 403);
        // Finito l'incarico, finisce il permesso.
        Incarico::where('user_id', $scienze)->where('tipo', 'fsl_classe')->update(['al' => '2026-12-09']);
        $this->pagine('docente.scienze', ['scuola-lavoro', 'scuola-lavoro/classi/2'], 403);
    }

    // --- Monte ore e percentuali

    public function test_ore_minime_per_tipo_di_indirizzo(): void
    {
        $attese = ['LI-SCI' => 90, 'TT-INF' => 150, 'NT-INF' => 150, 'SM-30' => null];
        foreach (Indirizzo::all() as $i) {
            $sigla = substr($i->codice, 0, 2);
            $this->assertSame(['LI' => 90, 'TE' => 150, 'TT' => 150, 'NE' => 150, 'NT' => 150, 'PR' => 210][$sigla] ?? null, $this->fsl()->minimo($i), $i->codice);
        }
        $this->assertArrayHasKey('LI-SCI', $attese);
        $i = Indirizzo::firstWhere('codice', 'LI-SCI');
        $this->come('docente.informatica');
        $this->put('/scuola-lavoro/ore-minime', ['ore' => [$i->id => 120]])->assertForbidden();
        $this->come('vicedirigente');
        $this->put('/scuola-lavoro/ore-minime', ['ore' => [$i->id => 120]])->assertSessionHasNoErrors();
        $this->assertSame(120, $this->fsl()->minimo($i->fresh()));
        $this->get('/scuola-lavoro/classi/2')->assertSee('120');
        // Tornando al minimo di legge non resta una scelta della scuola.
        $this->put('/scuola-lavoro/ore-minime', ['ore' => [$i->id => 90]]);
        $this->assertNull($i->fresh()->ore_fsl);
        // Le copie create dalla scuola tengono il gruppo e quindi le ore.
        $copia = Indirizzo::where('codice', 'like', 'PR-%')->first()->replicate()->fill(['codice' => 'SCUOLA-9']);
        $this->assertSame(210, $this->fsl()->minimo($copia));
    }

    public function test_somma_percentuale_e_situazione_con_gli_anni_passati(): void
    {
        $r = $this->fsl()->quadro(collect([Classe::with(['annoScolastico', 'indirizzoStudio'])->find(3)]))->first()->keyBy('alunno.id');
        // Studente 26: 4 + 40 + 30 + 20 ore in tre anni diversi.
        $this->assertSame(['2024/25' => 44 * 60, '2025/26' => 50 * 60], $r[26]['anni']->all());
        $this->assertSame([94 * 60, 90, 104, 'completo', 0], [$r[26]['minuti'], $r[26]['ore'], $r[26]['percentuale'], $r[26]['stato'], $r[26]['mancano']]);
        // 28: 74 ore, 82%; 33: 44 ore, sotto i due terzi attesi in quinta; 35: solo 4 ore.
        $this->assertSame(['in_linea', 82, 16 * 60], [$r[28]['stato'], $r[28]['percentuale'], $r[28]['mancano']]);
        $this->assertSame(['indietro', 48], [$r[33]['stato'], $r[33]['percentuale']]);
        $this->assertSame(['indietro', 4], [$r[35]['stato'], $r[35]['percentuale']]);
        $this->come('docente.inglese');
        $this->get('/scuola-lavoro/classi/3')->assertOk()->assertSeeInOrder(['2024/25', '2025/26', '2026/27', 'Percentuale'])->assertSee('Indietro')->assertSee('mancano 86 ore')->assertSee('82%');
        // In terza nessuno è indietro.
        $this->assertSame(0, $this->fsl()->sintesi(collect([Classe::with(['annoScolastico', 'indirizzoStudio'])->find(2)]))[0]['indietro']);
    }

    /** Studente 25: in seconda nel 2023/24, in terza nel 2024/25 in un tecnico, ora in quinta al liceo. */
    public function test_cambio_di_indirizzo_e_ore_prima_del_triennio(): void
    {
        $tecnico = Indirizzo::where('codice', 'like', 'TT-%')->first();
        foreach ([[2023, 2], [2024, 3]] as [$y, $a]) {
            $anno = AnnoScolastico::create(['nome' => "$y/".($y + 1), 'inizio' => "$y-09-12", 'fine' => ($y + 1).'-06-08']);
            $c = Classe::create(['anno_scolastico_id' => $anno->id, 'anno' => $a, 'sezione' => 'T', 'ordine' => 'secondo_grado', 'indirizzo_id' => $tecnico->id, 'indirizzo' => $tecnico->nome, 'ore_settimanali' => 32]);
            Iscrizione::create(['alunno_id' => 27, 'classe_id' => $c->id, 'dal' => $anno->inizio, 'al' => $anno->fine]);
        }
        $prima = $this->ore(27);
        $this->fsl()->aggiungi([27], ['tipo' => 'interna', 'titolo' => 'In seconda', 'dal' => '2024-03-01', 'al' => '2024-03-10', 'ore' => 20], null);
        $e = $this->fsl()->aggiungi([27], ['tipo' => 'struttura', 'titolo' => 'In terza, d\'estate', 'dal' => '2025-07-01', 'al' => '2025-07-10', 'ore' => 40], null);
        $this->assertSame(0, $e['fuori']);
        $this->assertSame($prima + 40 * 60, $this->ore(27));
        $this->assertFalse(FormazioneLavoro::firstWhere('titolo', 'In seconda')->nel_triennio);
        $this->assertSame('T', FormazioneLavoro::firstWhere('titolo', 'In terza, d\'estate')->classe->sezione);
        // Vale il monte ore dell'indirizzo attuale: 90, non 150.
        $this->assertSame(90, $this->fsl()->alunno(Alunno::find(27))['ore']);
        // La classe di allora si rilegge con le sue ore e il suo monte ore.
        $vecchia = Classe::with(['annoScolastico', 'indirizzoStudio'])->find($c->id);
        $r = $this->fsl()->quadro(collect([$vecchia]))->first()[0];
        $this->assertSame([150, (4 + 40 + 40) * 60], [$r['ore'], $r['minuti']]);
        $this->come('dirigente');
        $this->get('/scuola-lavoro?anno='.$anno->id)->assertOk()->assertSee('3ª T');
        $this->get("/scuola-lavoro/classi/{$c->id}")->assertOk()->assertDontSee('Aggiungi ore');
        $this->come('docente.inglese');
        $this->get("/scuola-lavoro/classi/{$c->id}")->assertForbidden();
        $this->get('/scuola-lavoro/studenti/27')->assertOk()->assertSee('prima del triennio');
    }

    public function test_monte_ore_di_un_solo_studente(): void
    {
        $this->come('docente.italiano');
        $this->put('/scuola-lavoro/studenti/36/monte-ore', ['ore' => 30])->assertSessionHasErrors('motivo');
        $this->put('/scuola-lavoro/studenti/36/monte-ore', ['ore' => 30, 'motivo' => 'Delibera riservata'])->assertSessionHasNoErrors();
        $this->assertSame(30, $this->fsl()->alunno(Alunno::find(36))['ore']);
        $this->get('/scuola-lavoro/classi/3')->assertSee('personale');
        // Il motivo non si mostra alla famiglia.
        $this->come('genitore36');
        $this->get('/scuola-lavoro/studenti/36')->assertOk()->assertSee('deciso per questo studente')->assertDontSee('Delibera riservata');
        $this->come('docente.italiano');
        $this->put('/scuola-lavoro/studenti/36/monte-ore', ['ore' => '']);
        $this->assertSame(0, Obiettivo::count());
    }

    public function test_poche_letture_per_tutta_la_scuola(): void
    {
        $conta = function (int ...$classi) {
            $c = $this->fsl()->classi(fn ($q) => $q->whereIn('id', $classi));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->fsl()->sintesi($c);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->assertSame($conta(3), $conta(2, 3));
        $this->assertLessThan(12, $conta(2, 3, 4));
    }

    public function test_esportazioni(): void
    {
        $this->come('docente.inglese');
        $csv = $this->get('/scuola-lavoro/classi/3/esporta/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Ore mancanti', $csv);
        $this->assertStringStartsWith('%PDF', $this->get('/scuola-lavoro/classi/3/esporta/pdf')->assertOk()->getContent());
        $this->get('/scuola-lavoro/classi/2/esporta/csv')->assertForbidden();
        $dati = $this->get('/scuola-lavoro/dati/csv?triennio=1')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Codice fiscale;', $dati);
        $this->assertStringNotContainsString(Alunno::find(13)->cognome, $dati);
        $this->come('docente.scienze');
        $this->get('/scuola-lavoro/dati/csv')->assertForbidden();
        $this->come('dirigente');
        $this->assertStringContainsString('Codice fiscale', $this->get('/scuola-lavoro/dati/csv')->assertOk()->streamedContent());
        $this->get('/scuola-lavoro/esporta/xlsx')->assertOk();
    }

    // --- Attività extrascolastiche

    /** @return array<int, int> studente => minuti */
    private function daAttivita(Attivita $a): array
    {
        return FormazioneLavoro::where('attivita_id', $a->id)->orderBy('alunno_id')->pluck('minuti', 'alunno_id')->all();
    }

    public function test_ore_per_presenza_seguono_le_correzioni(): void
    {
        $a = Attivita::firstWhere('titolo', 'Laboratorio di teatro');
        // Nella demo ci sono anche studenti di prima, che non ricevono ore.
        $this->assertNotContains(1, array_keys($this->daAttivita($a)));
        $attese = fn () => $a->fresh()->frequenze()->only([13, 14, 15, 25, 26])->map(fn ($f) => $f['frequentati'])->filter()->sortKeys()->all();
        $this->assertSame($attese(), $this->daAttivita($a));

        $i = $a->incontri()->whereNotNull('registrato_il')->first();
        $this->come('docente.motoria');
        $presenti = [1 => 1, 13 => 1, 25 => 1];
        $this->post("/attivita/incontri/{$i->id}", ['argomento' => 'Prove', 'presenti' => $presenti, 'minuti' => [13 => 45]])->assertSessionHasNoErrors();
        $this->assertSame($attese(), $this->daAttivita($a));
        $this->post("/attivita/incontri/{$i->id}", ['argomento' => 'Prove', 'presenti' => [1 => 1]])->assertSessionHasNoErrors();
        $this->assertSame($attese(), $this->daAttivita($a));
        // Salvare di nuovo non crea doppioni.
        $a->fresh()->allineaFsl();
        $this->artisan('registro:scuola-lavoro')->assertSuccessful();
        $this->assertSame($attese(), $this->daAttivita($a));
        // Ritiro: gli incontri successivi non contano più.
        $this->come('docente.arte');
        $this->put("/attivita/{$a->id}/studenti/13", ['ritirato_il' => $i->data->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey(13, $this->daAttivita($a));
        // Senza ore di scuola-lavoro le righe spariscono.
        $a->fresh()->update(['fsl_modo' => null]);
        $this->assertSame([], $this->daAttivita($a));
    }

    public function test_chi_cambia_classe_riceve_solo_le_ore_del_triennio(): void
    {
        $a = Attivita::firstWhere('titolo', 'Laboratorio di teatro');
        $date = $a->incontri()->whereNotNull('registrato_il')->pluck('data')->map->format('Y-m-d')->values();
        $a->incontri()->whereNotNull('registrato_il')->get()->each(fn ($i) => $i->presenze()->updateOrCreate(['alunno_id' => 1], ['minuti' => 120]));
        // Lo studente 1 passa dalla prima alla terza il giorno del secondo incontro.
        Iscrizione::where('alunno_id', 1)->update(['al' => Carbon::parse($date[1])->subDay()->format('Y-m-d')]);
        Iscrizione::create(['alunno_id' => 1, 'classe_id' => 2, 'dal' => $date[1]]);
        $this->artisan('registro:scuola-lavoro');
        $this->assertSame(120 * ($date->count() - 1), $this->daAttivita($a)[1]);
        $this->assertSame(2, FormazioneLavoro::where('attivita_id', $a->id)->where('alunno_id', 1)->value('classe_id'));
    }

    public function test_ore_forfettarie_dopo_la_conferma_del_referente(): void
    {
        $a = Attivita::firstWhere('titolo', 'Laboratorio di teatro');
        $modulo = ['titolo' => 'Laboratorio di teatro', 'dal' => $a->dal->format('Y-m-d'), 'al' => $a->al->format('Y-m-d'), 'soglia' => 75, 'fsl_modo' => 'forfait'];
        $this->come('docente.arte');
        $this->put("/attivita/{$a->id}", $modulo)->assertSessionHasErrors('fsl_ore');
        $this->put("/attivita/{$a->id}", $modulo + ['fsl_ore' => 20])->assertSessionHasNoErrors();
        $this->assertSame([], $this->daAttivita($a), 'prima della conferma nessuna ora');
        $this->get("/attivita/{$a->id}")->assertOk()->assertSee('Riconosci le ore');

        foreach (['docente.motoria', 'segreteria', 'docente.scienze', 'studente13'] as $chi) {
            $this->come($chi);
            $this->post("/attivita/{$a->id}/scuola-lavoro", ['alunni' => [13]])->assertForbidden();
        }
        $this->come('docente.arte');
        $this->post("/attivita/{$a->id}/scuola-lavoro", [])->assertSessionHasErrors('alunni');
        $this->post("/attivita/{$a->id}/scuola-lavoro", ['alunni' => [1, 13, 25]])->assertSessionHas('ok', 'Ore riconosciute a 2 studenti. 1 non le ricevono: non sono nel triennio o si sono ritirati.');
        $this->assertSame([13 => 1200, 25 => 1200], $this->daAttivita($a));
        // Cambiano le ore e gli studenti: nessun doppione.
        $this->put("/attivita/{$a->id}", $modulo + ['fsl_ore' => 25]);
        $this->assertSame([13 => 1500, 25 => 1500], $this->daAttivita($a));
        $this->post("/attivita/{$a->id}/scuola-lavoro", ['alunni' => [25, 26]]);
        $this->assertSame([25 => 1500, 26 => 1500], $this->daAttivita($a));
        // Chi si ritira perde le ore; la conferma annullata le toglie a tutti.
        $this->put("/attivita/{$a->id}/studenti/26", ['ritirato_il' => '2026-12-01']);
        $this->assertSame([25 => 1500], $this->daAttivita($a));
        $this->delete("/attivita/{$a->id}/studenti/25"); // ha presenze: resta
        $this->post("/attivita/{$a->id}/scuola-lavoro", ['annulla' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $this->daAttivita($a));
        $this->assertNull($a->fresh()->fsl_confermata_il);
        $this->assertSame(0, FormazioneLavoro::where('titolo', 'Laboratorio di teatro')->count());
    }

    // --- Convenzioni

    public function test_dalla_bozza_alla_copia_conforme(): void
    {
        $s = Struttura::firstWhere('nome', 'Officine Digitali Esempio');
        foreach (['docente.inglese', 'docente.scienze', 'studente25'] as $chi) {
            $this->come($chi);
            $this->post("/scuola-lavoro/strutture/{$s->id}/convenzioni", ['dal' => '2026-12-10', 'al' => '2027-12-10'])->assertForbidden();
        }
        $this->come('docente.informatica');
        $this->post("/scuola-lavoro/strutture/{$s->id}/convenzioni", ['dal' => '2026-12-10', 'al' => '2027-12-10'])->assertSessionHasNoErrors();
        $c = Convenzione::latest('id')->first();
        $this->assertSame('bozza', $c->stato);
        $this->assertSame('CONV-2026-0004', $c->codice);
        $this->assertStringContainsString('Officine Digitali Esempio', $c->testo);
        $url = "/scuola-lavoro/convenzioni/{$c->id}";
        $this->get($url)->assertOk()->assertSee('Prepara per la firma');
        // Dalla bozza non si salta alla firma.
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'file' => $this->scansione()])->assertSessionHasErrors();
        $this->put($url, ['dal' => '2026-12-10', 'al' => '2027-12-10', 'testo' => '<p>Testo <strong>nostro</strong></p><script>alert(1)</script>'])->assertSessionHasNoErrors();
        $this->assertSame('<p>Testo <strong>nostro</strong></p>', $c->fresh()->testo);
        $this->post("$url/prepara")->assertSessionHasNoErrors();
        $c = $c->fresh();
        $this->assertSame('da_firmare', $c->stato);
        $this->assertSame(hash('sha256', $c->testo), $c->impronta);
        $this->put($url, ['dal' => '2026-12-10', 'al' => '2027-12-10', 'testo' => '<p>Altro</p>'])->assertStatus(422);
        $pdf = $this->get("$url/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);

        // File non ammessi: contenuto diverso dall'estensione, .p7m dichiarato su carta, PDF senza firma dichiarato digitale.
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'file' => UploadedFile::fake()->createWithContent('finto.pdf', '<?php echo 1;')])->assertSessionHasErrors('file');
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'file' => $this->p7m()])->assertSessionHasErrors('file');
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'digitale', 'file' => $this->scansione()])->assertSessionHasErrors('file');
        $this->post("$url/documenti", ['tipo' => 'firmato', 'file' => $this->scansione()])->assertSessionHasErrors('firma');
        $this->assertSame('da_firmare', $c->fresh()->stato);

        $file = $this->scansione();
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'originale' => 'Armadio 2', 'file' => $file])->assertSessionHasNoErrors();
        $c = $c->fresh();
        $d = $c->firmata;
        $this->assertSame('attiva', $c->stato);
        $this->assertSame(hash('sha256', $file->getContent()), $d->sha256);
        $this->assertSame(User::firstWhere('username', 'docente.informatica')->id, $d->autore_id);
        // Cifrato a riposo, protocollato e fascicolato.
        $this->assertStringNotContainsString('%PDF', Storage::get($d->percorso));
        $r = $c->ultimoProtocollo('convenzione_fsl');
        $this->assertNotNull($r);
        $this->assertSame($file->getContent(), $r->documenti->first()->contenuto());
        $this->assertStringContainsString('Officine Digitali Esempio', $r->fascicoli->first()->oggetto);

        // La dichiarazione spetta a chi conserva gli originali.
        $this->post("/scuola-lavoro/documenti/{$d->id}/conforme", ['originale' => 'Armadio 2', 'confrontata' => 1])->assertForbidden();
        $this->come('segreteria');
        $this->post("/scuola-lavoro/documenti/{$d->id}/conforme", ['originale' => 'Armadio 2'])->assertSessionHasErrors('confrontata');
        $this->post("/scuola-lavoro/documenti/{$d->id}/conforme", ['originale' => 'Armadio 3', 'confrontata' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Armadio 3', true], [$d->fresh()->originale, $d->fresh()->conforme_il !== null]);
        $this->get($url)->assertOk()->assertSee('Copia confrontata con l\'originale', false)->assertSee($d->sha256);

        // Una seconda copia sostituisce la prima, che resta.
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'file' => $this->scansione('seconda.pdf')])->assertSessionHasNoErrors();
        $this->assertNotNull($d->fresh()->sostituito_il);
        $this->assertSame('seconda.pdf', $c->fresh()->firmata->nome);
        $this->assertSame(2, $c->protocolli()->count());
        $this->delete($url)->assertSessionHasErrors();
    }

    public function test_un_file_alterato_non_si_apre(): void
    {
        $this->come('segreteria');
        $this->post('/scuola-lavoro/convenzioni/1/documenti', ['tipo' => 'firmato', 'firma' => 'carta', 'file' => $this->scansione()])->assertSessionHasNoErrors();
        $d = Convenzione::first()->firmata;
        $r = $this->get("/scuola-lavoro/documenti/{$d->id}")->assertOk();
        $this->assertSame($d->sha256, hash('sha256', $r->streamedContent()));
        $this->assertTrue(LogAttivita::where('azione', 'lettura')->where('oggetto', 'Documento')->where('oggetto_id', $d->id)->exists());
        $buono = Storage::get($d->percorso);
        Storage::put($d->percorso, Crypt::encryptString('%PDF-1.7 altro contenuto'));
        $this->get("/scuola-lavoro/documenti/{$d->id}")->assertStatus(409);
        $this->post("/scuola-lavoro/documenti/{$d->id}/conforme", ['originale' => 'x', 'confrontata' => 1])->assertStatus(500);
        Storage::put($d->percorso, 'non cifrato');
        $this->get("/scuola-lavoro/documenti/{$d->id}")->assertStatus(409);
        Storage::put($d->percorso, $buono);
        $this->get("/scuola-lavoro/documenti/{$d->id}")->assertOk();
    }

    public function test_con_una_pubblica_amministrazione_solo_firma_digitale(): void
    {
        $c = Convenzione::whereRelation('struttura', 'tipo', 'pa')->first();
        $url = "/scuola-lavoro/convenzioni/{$c->id}";
        $this->come('docente.informatica');
        $this->get($url)->assertOk()->assertSee('la firma su carta non è valida');
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'file' => $this->scansione()])->assertSessionHasErrors('file');
        $this->assertSame('da_firmare', $c->fresh()->stato);
        $file = $this->p7m();
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'digitale', 'file' => $file])->assertSessionHasNoErrors();
        $d = $c->fresh()->firmata;
        $this->assertSame('application/pkcs7-mime', $d->mime);
        $this->assertSame($file->getContent(), $this->get("/scuola-lavoro/documenti/{$d->id}")->streamedContent(), 'il file resta intatto');
        $this->get($url)->assertSee('Firma non verificata dal registro')->assertDontSee('firma valida');
        // Un PDF con una firma incorporata è ammesso, in base64 anche il .p7m.
        $this->assertSame('application/pkcs7-mime', ConvenzioniFsl::riconosci(chunk_split(base64_encode($file->getContent()))));
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'digitale', 'file' => UploadedFile::fake()->createWithContent('f.pdf', "%PDF-1.7\n/ByteRange [0 1 2 3] /SubFilter /ETSI.CAdES.detached")])->assertSessionHasNoErrors();
        $this->come('segreteria');
        $this->post("/scuola-lavoro/documenti/{$d->id}/conforme", ['originale' => 'x', 'confrontata' => 1])->assertStatus(422);
    }

    public function test_scadenze_e_avvisi(): void
    {
        [$attiva, $scade] = [Convenzione::find(1), Convenzione::find(2)];
        $this->assertSame(['attiva', 'in_scadenza'], [$attiva->stato, $scade->stato]);
        Avviso::query()->delete();
        $this->artisan('registro:scuola-lavoro')->assertSuccessful();
        $n = Avviso::where('titolo', 'Convenzione in scadenza')->count();
        $this->assertSame(4, $n, 'dirigente, DSGA, segreteria e referente di istituto');
        $this->artisan('registro:scuola-lavoro');
        $this->assertSame($n, Avviso::where('titolo', 'Convenzione in scadenza')->count(), 'un solo avviso');
        Carbon::setTestNow($scade->al->copy()->addDay()->setTime(10, 0));
        $this->assertSame('scaduta', $scade->fresh()->stato);
        $this->assertFalse(Convenzione::inVigore()->whereKey($scade->id)->exists());
        $this->artisan('registro:scuola-lavoro');
        $this->artisan('registro:scuola-lavoro');
        $this->assertSame(4, Avviso::where('titolo', 'Convenzione scaduta')->count());
        Carbon::setTestNow(self::OGGI);
        // Chiusa in anticipo: niente nuovi percorsi.
        $this->come('segreteria');
        $this->post('/scuola-lavoro/convenzioni/1/chiudi')->assertSessionHasErrors('motivo');
        $this->post('/scuola-lavoro/convenzioni/1/chiudi', ['motivo' => 'Recesso'])->assertSessionHasNoErrors();
        $this->assertSame('chiusa', $attiva->fresh()->stato);
        $this->assertFalse(Convenzione::inVigore()->whereKey(1)->exists());
        $this->post('/scuola-lavoro/convenzioni/1/chiudi');
        $this->assertSame('attiva', $attiva->fresh()->stato);
    }

    // --- Percorsi

    private function dati(array $altri = []): array
    {
        return $altri + ['convenzione_id' => 1, 'titolo' => 'Assistenza informatica', 'tutor_id' => Docente::firstWhere('cognome', 'Donati')->id, 'tutor_esterno' => 'Lucia Prova', 'dal' => '2026-12-01', 'al' => '2027-02-28', 'ore_previste' => 20, 'attivita' => "Riga 1\n<b>Riga 2</b>"];
    }

    public function test_percorso_dalla_creazione_alle_ore(): void
    {
        $this->come('docente.matematica'); // coordinatore della 3ª A
        $this->post('/scuola-lavoro/percorsi/nuovo/3', $this->dati(['alunni' => [25]]))->assertForbidden();
        $this->post('/scuola-lavoro/percorsi/nuovo/2', $this->dati(['alunni' => [25]]))->assertSessionHasErrors();
        $this->post('/scuola-lavoro/percorsi/nuovo/2', $this->dati(['alunni' => [13], 'convenzione_id' => 3]))->assertSessionHasErrors(); // non firmata
        $this->post('/scuola-lavoro/percorsi/nuovo/2', $this->dati(['alunni' => [13], 'dal' => '2026-09-01']))->assertSessionHasErrors('dal'); // fuori dalla convenzione
        $this->post('/scuola-lavoro/percorsi/nuovo/2', $this->dati(['alunni' => [13, 14, 15, 16]]))->assertSessionHasErrors('alunni'); // 4 posti, uno occupato
        $this->assertSame(1, Percorso::count());
        $this->post('/scuola-lavoro/percorsi/nuovo/2', $this->dati(['alunni' => [13]]))->assertSessionHasNoErrors();
        $p = Percorso::latest('id')->first();
        $this->assertSame('FSL-2026-0002', $p->codice);
        $this->assertStringContainsString('&lt;b&gt;', $p->patto);
        $this->assertTrue(Avviso::where('titolo', 'Sei tutor di un percorso scuola-lavoro')->exists());
        $url = "/scuola-lavoro/percorsi/{$p->id}";
        $giorno = ['data' => '2026-12-09', 'dalle' => '14:00', 'alle' => '18:30', 'pausa' => 30];
        $this->post("$url/giornate", $giorno)->assertSessionHasErrors(); // manca il patto firmato
        $this->post("$url/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'file' => $this->scansione()])->assertSessionHasNoErrors();
        $this->assertNotNull($p->fresh()->ultimoProtocollo('patto_fsl'));

        // Lo studente propone, il tutor convalida.
        $prima = $this->ore(13);
        $this->come('studente14');
        $this->post("$url/giornate", $giorno)->assertForbidden();
        $this->come('genitore13');
        $this->post("$url/giornate", $giorno)->assertForbidden();
        $this->come('studente13');
        $this->post("$url/giornate", $giorno)->assertSessionHasNoErrors();
        $this->post("$url/giornate", ['dalle' => '15:00', 'alle' => '16:00'] + $giorno)->assertSessionHasErrors(); // sovrapposta
        $this->post("$url/giornate", ['data' => '2026-12-11'] + $giorno)->assertSessionHasErrors('data'); // futura
        $this->post("$url/convalida")->assertForbidden();
        $this->assertSame($prima, $this->ore(13));
        $this->come('docente.arte');
        $this->post("$url/convalida")->assertSessionHas('ok', 'Una presenza convalidata.');
        $this->assertSame($prima + 240, $this->ore(13));
        $this->post("$url/giornate", ['data' => '2026-12-08', 'dalle' => '08:00', 'alle' => '17:00'])->assertSessionHasErrors(); // più di 8 ore
        $this->post("$url/giornate", ['data' => '2026-12-08', 'dalle' => '08:00', 'alle' => '16:00'])->assertSessionHasNoErrors();
        $this->assertSame($prima + 720, $this->ore(13));
        $this->assertSame(1, FormazioneLavoro::where('percorso_id', $p->id)->count());
        // Lo studente non toglie una presenza convalidata; il tutor sì, e le ore seguono.
        $g = Giornata::where('percorso_id', $p->id)->orderBy('data')->first();
        $this->come('studente13');
        $this->delete("/scuola-lavoro/giornate/{$g->id}")->assertForbidden();
        $this->come('docente.arte');
        $this->delete("/scuola-lavoro/giornate/{$g->id}")->assertSessionHasNoErrors();
        $this->assertSame($prima + 240, $this->ore(13));

        // Sotto i tre quarti: si conclude senza riconoscere le ore, poi il referente riapre.
        $this->post("$url/concludi", ['livello' => 'base', 'relazione' => 'Testo riservato alla scuola e alla famiglia'])->assertSessionHasNoErrors();
        $this->assertSame($prima, $this->ore(13));
        $this->assertContains('Ha frequentato il 20% delle ore previste: per la validità ne servono almeno i tre quarti.', $this->fsl()->avvisi($p->fresh()));
        $this->post("$url/giornate", $giorno)->assertStatus(422);
        $this->post("$url/riapri")->assertForbidden();
        $this->come('segreteria');
        $this->get($url)->assertOk()->assertDontSee('Testo riservato');
        $this->come('genitore13');
        $this->get($url)->assertOk()->assertSee('Testo riservato');
        $this->come('docente.matematica');
        $this->post("$url/riapri")->assertSessionHasNoErrors();
        $this->assertSame($prima + 240, $this->ore(13));

        // Cambiare i dati richiede un nuovo patto; il vecchio resta.
        $modifica = array_diff_key($this->dati(), ['convenzione_id' => 1]);
        $this->put($url, ['ore_previste' => 30] + $modifica)->assertSessionHasErrors();
        $this->put($url, ['ore_previste' => 30, 'nuovo_patto' => 1] + $modifica)->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->firmata);
        $this->assertSame(1, $p->documenti()->count());
        $this->delete($url)->assertSessionHasErrors();

        $this->come('studente13');
        $this->post("$url/parere", ['voto_studente' => 5, 'parere_studente' => 'Bello'])->assertSessionHasNoErrors();
        $this->come('genitore13');
        $this->post("$url/parere", ['voto_studente' => 1])->assertForbidden();
        foreach (["$url/patto", "$url/presenze", "$url/presenze?vuoto=1"] as $x) {
            $this->assertStringStartsWith('%PDF', $this->get($x)->assertOk()->getContent());
        }
    }

    // --- Collegamenti

    public function test_documento_del_15_maggio_senza_nomi(): void
    {
        $quinta = Classe::find(3);
        DocumentoDidattico::where('tipo', 'documento_maggio')->delete();
        $d = app(Documenti::class)->crea('documento_maggio', $quinta, null, User::firstWhere('username', 'docente.italiano')->id);
        $this->assertStringContainsString('Stage in biblioteca', $d->testo);
        $this->assertStringContainsString('90 ore', $d->testo);
        foreach ($quinta->alunniIl() as $a) {
            $this->assertStringNotContainsString($a->nominativo, $d->testo);
        }
        $this->assertStringNotContainsString('[formazione_lavoro]', $d->testo);
    }

    public function test_scheda_studente_e_pagina_della_famiglia(): void
    {
        $this->come('docente.italiano');
        $this->get('/studenti/25')->assertOk()->assertSee('Attività, percorsi e ore');
        $this->get('/studenti/1')->assertOk()->assertDontSee('Attività, percorsi e ore'); // prima classe
        $this->come('docente.scienze');
        $this->get('/studenti/25')->assertOk()->assertDontSee('Attività, percorsi e ore');
        $this->come('studente1');
        $this->get('/scuola-lavoro')->assertOk()->assertSee('ultimi tre anni');
        $this->come('genitore1'); // un figlio in prima e uno in terza
        $this->get('/scuola-lavoro')->assertRedirect('/scuola-lavoro/studenti/13');
    }

    public function test_menu(): void
    {
        $voce = 'Scuola-lavoro (ex PCTO)';
        foreach (['dirigente' => true, 'docente.inglese' => true, 'docente.scienze' => false, 'studente25' => true, 'studente1' => false, 'docente.arte' => false] as $chi => $si) {
            $this->come($chi);
            $r = $this->get('/')->assertOk();
            $si ? $r->assertSee($voce) : $r->assertDontSee($voce);
        }
        $this->come('docente.arte');
        $this->get('/')->assertSee('Percorsi in azienda');
        $this->come('segreteria');
        $this->get('/')->assertSee('Strutture e convenzioni')->assertDontSee($voce);
    }

    /** Le righe scritte prima di questa sezione restano, con classe, tipo e minuti. */
    public function test_conversione_delle_ore_gia_registrate(): void
    {
        $m = require database_path('migrations/2027_01_07_000200_crea_scuola_lavoro.php');
        FormazioneLavoro::query()->delete();
        DB::table('fsl_giornate')->delete();
        $m->down();
        $this->assertTrue(Schema::hasColumn('formazione_lavoro', 'ore'));
        foreach ([[25, 'Stage', 'Azienda', '2025-06-10', 30], [1, 'Corso', null, '2026-10-01', 10], [13, 'Corso B', '', '2026-10-01', 12]] as [$a, $t, $e, $dal, $ore]) {
            DB::table('formazione_lavoro')->insert(['alunno_id' => $a, 'titolo' => $t, 'ente' => $e, 'dal' => $dal, 'al' => $dal, 'ore' => $ore]);
        }
        $m->up();
        $righe = FormazioneLavoro::orderBy('id')->get();
        $this->assertSame([['struttura', 1800, null, true], ['interna', 600, 1, false], ['interna', 720, 2, true]], $righe->map(fn ($f) => [$f->tipo, $f->minuti, $f->classe_id, $f->nel_triennio])->all());
        $this->assertSame(30.0, $righe[0]->ore);
    }

    public function test_archivio_dei_registri(): void
    {
        $previsti = app(ArchivioRegistri::class)->previsti(anno_corrente())->where('tipo', 'fsl');
        $this->assertSame([2, 3], $previsti->pluck('classe_id')->sort()->values()->all());
        $r = app(ArchivioRegistri::class)->crea(anno_corrente(), $previsti->first());
        $this->assertStringStartsWith('%PDF', app(ArchivioRegistri::class)->leggi($r));
        $this->assertSame(0, Documento::where('soggetto_type', 'x')->count());
    }
}
