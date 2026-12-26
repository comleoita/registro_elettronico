<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\AvvisoAgenda;
use App\Models\Cattedra;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\DocumentoDidattico;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\GruppoClasse;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\ScrutinioVoto;
use App\Models\User;
use App\Models\Voto;
use App\Services\AvvisiAgenda;
use App\Services\DestinatariCircolare;
use App\Services\Frequenza;
use App\Services\GestoreScrutinio;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use App\Services\Pagella;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** 3ª C della demo: studenti 37-40 nel gruppo Scientifico, 41-44 in Scienze applicate. */
class ClassiArticolateTest extends TestCase
{
    private function classe(): Classe
    {
        return Classe::firstWhere('sezione', 'C');
    }

    private function gruppo(string $nome): GruppoClasse
    {
        return GruppoClasse::firstWhere('nome', $nome);
    }

    private function cattedra(string $sigla, string $docente): Cattedra
    {
        return $this->classe()->cattedre()->whereRelation('materia', 'sigla', $sigla)->whereRelation('docente', 'cognome', $docente)->firstOrFail();
    }

    private function firma(string $docente, Cattedra $c, int $ora, array $altro = [])
    {
        $this->come($docente);

        return $this->post("/registro/{$c->classe_id}/firma", $altro + ['data' => '2026-12-10', 'ora' => $ora, 'ore' => 1, 'materia_id' => $c->materia_id, 'tipo' => 'ordinaria', 'argomento' => 'Argomento '.$docente]);
    }

    public function test_la_segreteria_crea_gruppi_e_assegna_gli_studenti(): void
    {
        $prima = Classe::firstWhere(['anno' => 3, 'sezione' => 'A']);
        $this->come('docente.lettere');
        $this->get("/classi/{$prima->id}/gruppi")->assertForbidden();
        $this->post("/classi/{$prima->id}/gruppi", ['nome' => 'X', 'indirizzo_id' => 1])->assertForbidden();
        $this->come('segreteria');
        $indirizzo = $this->gruppo('Scienze applicate')->indirizzo_id;
        $this->post("/classi/{$prima->id}/gruppi", ['nome' => 'Applicate', 'indirizzo_id' => $indirizzo])->assertSessionHasNoErrors();
        $this->post("/classi/{$prima->id}/gruppi", ['nome' => 'Applicate', 'indirizzo_id' => $indirizzo])->assertSessionHasErrors('nome');
        $nuovo = $prima->gruppi()->first();
        $this->assertSame(30, $nuovo->ore_settimanali);
        $this->put("/classi/{$prima->id}/gruppi/studenti", ['gruppi' => [13 => $nuovo->id]])->assertSessionHasNoErrors();
        $this->assertSame($nuovo->id, Alunno::find(13)->gruppo->id);
        // Il gruppo di un'altra classe non si può usare.
        $this->put("/classi/{$prima->id}/gruppi/studenti", ['gruppi' => [13 => $this->gruppo('Scientifico')->id]])->assertSessionHasErrors();
        $this->delete("/gruppi/{$nuovo->id}")->assertSessionHasNoErrors();
        $this->assertNull(Iscrizione::firstWhere('alunno_id', 13)->gruppo_id);
        // Con cattedre e lezioni non si elimina.
        $this->delete('/gruppi/'.$this->gruppo('Scientifico')->id)->assertSessionHasErrors();
    }

    public function test_cattedra_di_gruppo_e_quadro_orario(): void
    {
        $this->come('segreteria');
        $g = $this->gruppo('Scienze applicate');
        $dati = ['docente_id' => Docente::firstWhere('cognome', 'Lupi')->id, 'materia_id' => $this->cattedra('INF', 'Conte')->materia_id, 'tipo' => 'compresenza', 'ore_settimanali' => 1];
        $this->post('/cattedre', $dati + ['classi' => ["g{$g->id}"]])->assertSessionHasNoErrors();
        $this->assertSame($g->id, Cattedra::latest('id')->first()->gruppo_id);
        $this->post('/cattedre', $dati + ['classi' => ['g999']])->assertSessionHasErrors();
        $this->get('/cattedre')->assertOk()->assertSee('Scienze applicate');
        // Informatica è nel quadro del solo gruppo di scienze applicate.
        $classe = $this->classe();
        $nomi = fn ($id) => $classe->materiePer(Alunno::find($id))->pluck('sigla')->all();
        $this->assertContains('LAT', $nomi(37));
        $this->assertNotContains('INF', $nomi(37));
        $this->assertContains('INF', $nomi(41));
        $this->assertNotContains('LAT', $nomi(41));
    }

    public function test_due_docenti_firmano_la_stessa_ora_per_gruppi_diversi(): void
    {
        Lezione::where('data', '2026-12-10')->delete();
        $lat = $this->cattedra('LAT', 'Grassi');
        $sci = $this->cattedra('SCI', 'Lupi');
        $this->firma('docente.lettere', $lat, 6)->assertSessionHasNoErrors();
        $this->firma('docente.biologia', $sci, 6)->assertSessionHasNoErrors();
        $this->assertSame(2, Lezione::where('data', '2026-12-10')->where('ora', 6)->whereNotNull('gruppo_id')->count());
        // Una materia di tutta la classe si sovrappone a entrambe.
        $this->firma('docente.fisica', $this->cattedra('MAT', 'Zanetti'), 6)->assertSessionHasErrors();
        $this->come('dirigente');
        $this->get("/registro/{$lat->classe_id}?data=2026-12-10")->assertOk()->assertSee('Argomento docente.lettere')->assertSee('Argomento docente.biologia');
        // Ogni famiglia legge solo la lezione del proprio gruppo.
        $this->come('genitore37');
        $this->get('/famiglia/37/lezioni')->assertOk()->assertSee('Argomento docente.lettere')->assertDontSee('Argomento docente.biologia');
        $this->come('studente41');
        $this->get('/famiglia/41/lezioni')->assertOk()->assertSee('Argomento docente.biologia')->assertDontSee('Argomento docente.lettere');
    }

    public function test_appello_e_voti_limitati_al_gruppo(): void
    {
        $sci = $this->cattedra('SCI', 'Lupi');
        $url = "/registro/{$sci->classe_id}";
        $this->come('docente.biologia');
        $nel = fn (int $id) => Alunno::find($id)->nominativo;
        $this->get("$url?data=2026-12-10")->assertOk()->assertSee($nel(41))->assertDontSee($nel(37));
        $this->post("$url/presenza", ['data' => '2026-12-10', 'alunni' => [41, 37], 'stato' => 'assente'])->assertForbidden();
        $this->post("$url/presenza", ['data' => '2026-12-10', 'alunni' => [41], 'stato' => 'assente'])->assertSessionHasNoErrors();
        $this->assertTrue(EventoPresenza::where('alunno_id', 41)->where('data', '2026-12-10')->exists());
        $this->assertFalse(EventoPresenza::where('alunno_id', 37)->where('data', '2026-12-10')->exists());
        $this->post("$url/note", ['data' => '2026-12-10', 'tipo' => array_key_first(config('registro.tipi_nota')), 'testo' => 'Nota', 'alunni' => [37]])->assertForbidden();
        $voto = ['data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 100];
        $this->post("/voti/{$sci->id}", $voto + ['voti' => [41 => '8']])->assertSessionHasNoErrors();
        $this->post("/voti/{$sci->id}", $voto + ['voti' => [37 => '8']])->assertStatus(422);
        $this->get("/voti/{$sci->id}")->assertOk()->assertSee($nel(41))->assertDontSee($nel(37));
        // La stessa materia nell'altro gruppo è di un altro docente.
        $altrui = Voto::where('alunno_id', 37)->where('materia_id', $sci->materia_id)->first();
        $this->get("/voti/voce/{$altrui->id}")->assertForbidden();
        $this->get('/voti/'.$this->cattedra('SCI', 'Pace')->id)->assertForbidden();
    }

    public function test_compiti_al_gruppo(): void
    {
        $this->come('docente.informatica');
        $this->post('/agenda', ['data' => '2026-12-15', 'titolo' => 'Diagramma', 'tipo' => 'compito', 'cattedra_id' => $this->cattedra('INF', 'Conte')->id])->assertSessionHasNoErrors();
        $this->assertSame($this->gruppo('Scienze applicate')->id, EventoAgenda::firstWhere('titolo', 'Diagramma')->gruppo_id);
        $this->come('genitore41');
        $this->get('/famiglia/41/agenda')->assertOk()->assertSee('Diagramma')->assertDontSee('Versione a pagina 40');
        $this->come('genitore37');
        $this->get('/famiglia/37/agenda')->assertOk()->assertDontSee('Diagramma')->assertSee('Versione a pagina 40');
    }

    public function test_avvisi_dell_agenda_solo_agli_interessati(): void
    {
        AvvisoAgenda::query()->delete();
        $this->come('docente.informatica');
        foreach (['INF' => 'Diagramma', 'ALT' => 'Lettura'] as $sigla => $titolo) {
            $this->post('/agenda', ['data' => '2026-12-15', 'titolo' => $titolo, 'tipo' => 'compito', 'cattedra_id' => $this->cattedra($sigla, 'Conte')->id])->assertSessionHasNoErrors();
        }
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->assertSame(2, app(AvvisiAgenda::class)->invia());
        $chi = fn (string $t) => User::whereIn('id', Avviso::where('testo', 'like', "%$t%")->pluck('user_id'))->pluck('username')->all();
        $this->assertEqualsCanonicalizing(['studente41', 'genitore41', 'studente42', 'genitore42', 'studente43', 'genitore43', 'studente44', 'genitore44'], $chi('Diagramma'));
        $this->assertEqualsCanonicalizing(['studente38', 'genitore38'], $chi('Lettura'));
    }

    public function test_pulsante_firma_con_gruppo_e_sostegno(): void
    {
        Lezione::where('data', '2026-12-10')->delete();
        $lat = $this->cattedra('LAT', 'Grassi');
        $url = "/registro/{$lat->classe_id}?data=2026-12-10";
        $this->firma('docente.lettere', $lat, 6);
        // Il collega dell'altro gruppo trova ancora la sua ora da firmare, con materia e gruppo già scelti.
        $this->come('docente.biologia');
        $sci = $this->cattedra('SCI', 'Lupi');
        $this->get($url)->assertOk()->assertSee('"materia_id":'.$sci->materia_id.',"gruppo_id":'.$sci->gruppo_id);
        // Anche il docente di sostegno firma un'ora già firmata dal collega.
        $this->firma('docente.fisica', $this->cattedra('MAT', 'Zanetti'), 3)->assertSessionHasNoErrors();
        $this->get($url)->assertDontSee('"tipo":"sostegno"', false);
        $this->come('docente.sostegno');
        $this->get($url)->assertOk()->assertSee('"ora":3')->assertSee('"tipo":"sostegno"');
    }

    public function test_programmi_pubblicati_solo_al_gruppo_e_mai_quelli_di_sostegno(): void
    {
        $classe = $this->classe();
        $sostegno = $classe->cattedre()->where('tipo', 'sostegno')->first();
        foreach ([$this->cattedra('INF', 'Conte'), $this->cattedra('LAT', 'Grassi'), $sostegno] as $c) {
            DocumentoDidattico::create(['anno_scolastico_id' => $classe->anno_scolastico_id, 'tipo' => 'programma_svolto', 'chiave' => DocumentoDidattico::chiave('programma_svolto', $c->id), 'classe_id' => $classe->id, 'materia_id' => $c->materia_id, 'cattedra_id' => $c->id, 'autore_id' => $c->docente->user_id, 'testo' => '<p>Prova</p>', 'stato' => 'approvato', 'pubblicato_il' => now()]);
        }
        $visti = fn (int $id) => DocumentoDidattico::perFamiglia(Alunno::find($id), $classe)->map(fn ($d) => $d->materia->sigla)->all();
        $this->assertSame(['LAT'], $visti(37));
        $this->assertSame(['INF'], $visti(41));
    }

    public function test_assenze_calcolate_sulle_ore_del_gruppo(): void
    {
        $classe = $this->classe();
        EventoPresenza::where('classe_id', $classe->id)->delete();
        // L'ora in più di un solo gruppo pesa solo sui suoi studenti.
        $this->cattedra('INF', 'Conte')->orario()->create(['giorno' => 4, 'ora' => 7]);
        foreach ([37, 41] as $id) {
            EventoPresenza::create(['alunno_id' => $id, 'classe_id' => $classe->id, 'data' => '2026-12-10', 'tipo' => 'assenza']);
        }
        $r = app(Frequenza::class)->riepilogo($classe, $classe->alunniIl());
        $this->assertSame([6, 7], [$r[37]['ore'], $r[41]['ore']]);
        $materia = $this->cattedra('SCI', 'Lupi')->materia_id;
        Lezione::where('data', '2026-12-10')->delete();
        Lezione::create(['classe_id' => $classe->id, 'docente_id' => Docente::firstWhere('cognome', 'Lupi')->id, 'materia_id' => $materia, 'gruppo_id' => $this->gruppo('Scienze applicate')->id, 'data' => '2026-12-10', 'ora' => 6, 'tipo' => 'ordinaria']);
        $this->assertSame([41 => 1], app(Frequenza::class)->orePerMateria($classe, $materia, today(), today()));
    }

    public function test_scrutinio_con_le_materie_di_ogni_alunno(): void
    {
        $classe = $this->classe();
        $gestore = app(GestoreScrutinio::class);
        $s = $gestore->apri($classe, anno_corrente()->periodi[0]);
        $lat = $this->cattedra('LAT', 'Grassi')->materia_id;
        $this->come('dirigente');
        $this->get("/scrutini/{$s->id}")->assertOk();
        $this->put("/scrutini/{$s->id}/alunni/37/voti/$lat", ['definitivo' => 7])->assertSessionHasNoErrors();
        $this->put("/scrutini/{$s->id}/alunni/41/voti/$lat", ['definitivo' => 7]);
        $this->assertFalse(ScrutinioVoto::where(['alunno_id' => 41, 'materia_id' => $lat])->exists());
        $problemi = implode(' ', $gestore->problemi($s->fresh()));
        $this->assertStringNotContainsString(Alunno::find(41)->nominativo.': Lingua e cultura latina', $problemi);
        foreach (['tabellone', 'verbale', 'pagelle'] as $d) {
            $this->get("/scrutini/{$s->id}/stampa/$d")->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $materie = app(Pagella::class)->materie($classe, Alunno::find(41), $classe->materie(), collect([$s]))->pluck('sigla');
        $this->assertTrue($materie->contains('INF') && ! $materie->contains('LAT'));
        $this->assertStringContainsString('scienze applicate', Alunno::find(41)->indirizzo_frequentato);
        $this->assertStringNotContainsString('scienze applicate', Alunno::find(37)->indirizzo_frequentato);
        // Se cambia gruppo, i voti delle materie che non segue più si tolgono dallo scrutinio aperto.
        Iscrizione::firstWhere('alunno_id', 37)->update(['gruppo_id' => $this->gruppo('Scienze applicate')->id]);
        $this->assertFalse(ScrutinioVoto::where(['alunno_id' => 37, 'materia_id' => $lat])->exists());
    }

    public function test_circolari_al_gruppo(): void
    {
        $g = $this->gruppo('Scienze applicate');
        $utenti = fn (string $gruppo) => User::whereIn('id', app(DestinatariCircolare::class)->utenti([(object) ['gruppo' => $gruppo, 'riferimento_id' => $g->id]]))->pluck('username')->all();
        $this->assertEqualsCanonicalizing(['studente41', 'studente42', 'studente43', 'studente44'], $utenti('gruppo_studenti'));
        $this->assertEqualsCanonicalizing(['genitore41', 'genitore42', 'genitore43', 'genitore44'], $utenti('gruppo_genitori'));
        $this->assertContains('docente.biologia', $utenti('gruppo_docenti'));
        $this->assertNotContains('docente.scienze', $utenti('gruppo_docenti'));
        $dati = ['tipo' => 'comunicazione', 'titolo' => 'Gruppo', 'testo' => 'Testo', 'azione' => 'pubblica', 'destinatari' => ["gruppo_studenti:{$g->id}"]];
        $this->come('docente.fisica');
        $this->post('/circolari', $dati)->assertSessionHasNoErrors();
        $this->assertSame('Studenti del gruppo di una classe articolata: 3ª C Scienze applicate', Circolare::latest('id')->first()->regole[0]->etichetta);
        // Chi non insegna nella classe non può scrivere al gruppo.
        $this->come('docente.matematica');
        $this->post('/circolari', $dati)->assertSessionHasErrors('destinatari');
    }

    public function test_orario_automatico_mette_i_gruppi_in_contemporanea(): void
    {
        $this->assertSame([], array_filter((new Problema)->controlli(), fn ($c) => $c[0] === 'errore'));
        $v = app(Generatore::class)->genera('Prova', 6);
        $this->assertSame([], $v->esito['mancanti']);
        $righe = $v->lezioni()->with('cattedra.materia')->get()->filter(fn ($l) => $l->cattedra->classe_id === $this->classe()->id && ! $l->cattedra->sostegno());
        foreach ($righe->groupBy(fn ($l) => "$l->giorno-$l->ora") as $cella) {
            $this->assertCount($cella->count(), $cella->pluck('cattedra.docente_id')->unique());
            if ($cella->contains(fn ($l) => $l->cattedra->gruppo_id !== null)) {
                $this->assertCount(2, $cella->pluck('cattedra.gruppo_id')->filter()->unique(), 'Un gruppo resta senza lezione');
                $this->assertCount(2, $cella->pluck('aula_id')->filter()->unique(), 'I gruppi sono nella stessa aula');
            } elseif ($cella->contains(fn ($l) => $l->cattedra->materia->oraDiReligione())) {
                $this->assertCount(2, $cella);
                $this->assertCount(2, $cella->pluck('aula_id')->filter()->unique());
            } else {
                $this->assertCount(1, $cella);
            }
        }
        $this->assertCount(30, $righe->groupBy(fn ($l) => "$l->giorno-$l->ora"));
        // Con un'ora bloccata il resto si ricompone senza perdere ore.
        $fissa = $righe->first(fn ($l) => $l->cattedra->materia->sigla === 'LAT');
        $w = app(Generatore::class)->genera('Con blocco', 6, null, [$fissa]);
        $this->assertSame([], $w->esito['mancanti']);
        $this->assertTrue($w->lezioni()->where(['cattedra_id' => $fissa->cattedra_id, 'giorno' => $fissa->giorno, 'ora' => $fissa->ora])->exists());
        $this->come('dirigente');
        $this->get("/orari/stampa/classe/{$this->classe()->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/orari?tipo=classe&id='.$this->classe()->id)->assertOk()->assertSee('(Scienze applicate)');
    }

    public function test_ore_diverse_nei_gruppi_sono_segnalate(): void
    {
        $this->cattedra('INF', 'Conte')->update(['ore_settimanali' => 3]);
        $this->assertStringContainsString('i gruppi hanno un numero diverso di ore', implode(' ', array_column((new Problema)->controlli(), 1)));
    }

    public function test_supplenza_di_un_gruppo_non_copre_l_altro(): void
    {
        $this->come('segreteria');
        foreach (['Grassi', 'Lupi'] as $c) {
            $this->post('/supplenze/assenze', ['docente_id' => Docente::firstWhere('cognome', $c)->id, 'dal' => '2026-12-10', 'al' => '2026-12-10', 'motivo' => array_key_first(config('registro.motivi_assenza_docente'))])->assertSessionHasNoErrors();
        }
        $this->come('dirigente');
        $righe = fn () => $this->get('/sostituzioni?data=2026-12-10')->assertOk()->viewData('righe')->where('ora', 6)->where('classe.id', $this->classe()->id)->keyBy(fn ($r) => Docente::find($r->docente_assente_id)->cognome);
        $this->assertSame(['scoperta', 'scoperta'], [$righe()['Grassi']->stato, $righe()['Lupi']->stato]);
        $this->post('/sostituzioni/ore', ['data' => '2026-12-10', 'ora' => 6, 'cattedra_id' => $righe()['Grassi']->cattedra_id, 'supplente_id' => Docente::firstWhere('cognome', 'Donati')->id])->assertSessionHasNoErrors();
        $this->assertSame(['pagamento', 'scoperta'], [$righe()['Grassi']->stato, $righe()['Lupi']->stato]);
    }

    public function test_le_classi_normali_non_cambiano(): void
    {
        $classe = Classe::firstWhere('anno', 1);
        $this->assertFalse($classe->articolata());
        $this->come('segreteria');
        $this->get("/classi/{$classe->id}")->assertOk()->assertDontSee('Scienze applicate');
        $a = $classe->alunniIl()->first();
        $this->assertEqualsCanonicalizing($classe->materie()->pluck('id')->all(), $classe->materiePer($a)->pluck('id')->all());
        $this->assertSame($classe->ore_settimanali, $classe->orePer($a));
        $this->assertNull($a->gruppo);
    }
}
