<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\OraLezione;
use App\Models\Plesso;
use App\Services\DestinatariCircolare;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use App\Support\TipoScuola;
use Tests\TestCase;

class PlessiTest extends TestCase
{
    private function classe(string $ordine, string $sede, int $anno = 1): Classe
    {
        $i = Indirizzo::firstWhere('codice', $ordine === 'primaria' ? 'SP' : 'SM-30');

        return Classe::create(['anno_scolastico_id' => anno_corrente()->id, 'anno' => $anno, 'sezione' => 'Z', 'ordine' => $ordine, 'sede' => $sede, 'indirizzo_id' => $i->id, 'indirizzo' => $i->nome, 'ore_settimanali' => 30]);
    }

    public function test_il_tipo_di_scuola_limita_ordini_e_indirizzi_e_non_esclude_classi_esistenti(): void
    {
        $this->come('dirigente');
        $this->put('/impostazioni/plessi/tipo', ['istituto_tipo' => 'comprensivo'])->assertSessionHasErrors('istituto_tipo');
        Classe::query()->update(['ordine' => 'primo_grado', 'anno' => 1]);
        $this->put('/impostazioni/plessi/tipo', ['istituto_tipo' => 'comprensivo'])->assertSessionHasNoErrors();
        $this->assertSame(['primaria', 'primo_grado'], array_keys(TipoScuola::ordini()));
        $this->assertEqualsCanonicalizing(['primaria', 'primo_grado'], Indirizzo::sceglibili()->reorder()->distinct()->pluck('ordine')->all());
        $this->assertTrue(Materia::where('nome', 'Italiano')->exists());
        $this->get('/impostazioni/plessi')->assertOk()->assertSee('Istituto comprensivo');
        $this->come('segreteria');
        $this->put('/impostazioni/plessi/tipo', ['istituto_tipo' => 'omnicomprensivo'])->assertForbidden();
    }

    public function test_plessi_diversi_possono_avere_la_stessa_classe_e_i_nomi_si_distinguono(): void
    {
        $this->come('segreteria');
        $this->post('/impostazioni/plessi', ['nome' => 'Rodari', 'codice' => 'rmee80701a', 'ordini' => ['primaria']])->assertSessionHasNoErrors();
        $this->post('/impostazioni/plessi', ['nome' => 'Collodi'])->assertSessionHasNoErrors();
        $sp = Indirizzo::firstWhere('codice', 'SP');
        $dati = ['anno' => 1, 'sezione' => 'Q', 'ordine' => 'primaria', 'indirizzo_id' => $sp->id, 'ore_settimanali' => 27, 'sede' => 'Rodari'];
        $this->post('/classi', $dati)->assertSessionHasNoErrors();
        $this->post('/classi', $dati)->assertSessionHasErrors('sezione');
        $this->post('/classi', ['sede' => 'Collodi'] + $dati)->assertSessionHasNoErrors();
        $this->post('/classi', ['sede' => 'Inventato', 'sezione' => 'R'] + $dati)->assertSessionHasErrors('sede');
        $this->assertSame('1ª Q primaria Rodari', Classe::firstWhere('sede', 'Rodari')->nome);
        $this->get('/classi?plesso=Collodi')->assertOk()->assertSee('1ª Q primaria Collodi')->assertDontSee('1ª Q primaria Rodari');
        $this->get('/docenti?plesso=Collodi')->assertOk()->assertSee('Nessun docente trovato');

        $p = Plesso::firstWhere('nome', 'Rodari');
        $this->assertSame('RMEE80701A', $p->codice);
        $this->put("/impostazioni/plessi/{$p->id}", ['nome' => 'Gianni Rodari'])->assertSessionHasNoErrors();
        $this->assertTrue(Classe::where('sede', 'Gianni Rodari')->exists());
        $this->delete("/impostazioni/plessi/{$p->id}")->assertSessionHasErrors();
    }

    public function test_il_plesso_puo_avere_un_suo_orario_delle_ore(): void
    {
        $n = OraLezione::count();
        $ore = array_map(fn ($i) => ['inizio' => sprintf('%02d:30', 7 + $i), 'fine' => sprintf('%02d:30', 8 + $i)], range(1, $n));
        $this->come('segreteria');
        $this->post('/impostazioni/plessi', ['nome' => 'Corto', 'ore' => array_slice($ore, 0, 2)])->assertSessionHasErrors('ore');
        $this->post('/impostazioni/plessi', ['nome' => 'Rodari', 'ore' => $ore])->assertSessionHasNoErrors();
        $this->assertSame('08:30', $this->classe('primaria', 'Rodari')->ore()[0]->inizio);
        $this->assertSame(OraLezione::firstWhere('numero', 1)->inizio, $this->classe('primaria', 'Altro')->ore()[0]->inizio);
    }

    public function test_le_circolari_raggiungono_un_plesso_o_un_ordine(): void
    {
        $rodari = $this->classe('primaria', 'Rodari');
        $media = $this->classe('primo_grado', 'Verdi');
        $materia = Materia::firstWhere('nome', 'Matematica');
        [$d1, $d2] = Docente::whereNotNull('user_id')->where('tempo_determinato', false)->where('attivo', true)->limit(2)->get();
        Cattedra::create(['docente_id' => $d1->id, 'classe_id' => $rodari->id, 'materia_id' => $materia->id, 'tipo' => 'titolare', 'ore_settimanali' => 5]);
        Cattedra::create(['docente_id' => $d2->id, 'classe_id' => $media->id, 'materia_id' => $materia->id, 'tipo' => 'titolare', 'ore_settimanali' => 5]);
        $a = Alunno::whereNotNull('user_id')->first();
        $a->iscrizioni()->create(['classe_id' => $rodari->id, 'dal' => anno_corrente()->inizio]);
        $verso = fn (string $g, int $id) => app(DestinatariCircolare::class)->utenti([(object) ['gruppo' => $g, 'riferimento_id' => $id]])->all();
        $p = Plesso::firstWhere('nome', 'Rodari')->id;
        $this->assertSame([$d1->user_id], $verso('plesso_docenti', $p));
        $this->assertSame([$a->user_id], $verso('plesso_studenti', $p));
        $this->assertSame([$d2->user_id], $verso('ordine_docenti', 2));
        $this->come('dirigente');
        $this->get('/circolari/nuova')->assertOk()->assertSee('Docenti del plesso')->assertSee('Genitori dell&#039;ordine di scuola', false);
    }

    public function test_una_sede_scritta_in_un_aula_diventa_un_plesso(): void
    {
        Aula::create(['nome' => 'Palestra nuova', 'tipo' => 'palestra', 'sede' => 'Via Roma', 'classi_insieme' => 1]);
        $this->assertTrue(Plesso::where('nome', 'Via Roma')->exists());
    }

    /** Liceo e professionale: la 1ª e la 5ª in due plessi, con gli stessi docenti. */
    private function liceoEProfessionale(array $professionale = []): array
    {
        $l = Plesso::create(['nome' => 'Liceo']);
        $p = Plesso::create(['nome' => 'Professionale'] + $professionale);
        Classe::correnti()->where('anno', '!=', 5)->update(['sede' => 'Liceo']);
        Classe::correnti()->where('anno', 5)->update(['sede' => 'Professionale']);

        return [$l, $p];
    }

    public function test_nello_stesso_edificio_i_docenti_passano_da_un_plesso_all_altro_senza_ora_libera(): void
    {
        [$l, $p] = $this->liceoEProfessionale();
        $this->assertGreaterThan(1, count(array_unique(array_column((new Problema)->attivita, 'sede'))));
        $this->assertFalse(Plesso::vicini('Liceo', 'Professionale'));
        $this->come('segreteria');
        $this->put("/impostazioni/plessi/{$p->id}", ['nome' => 'Professionale', 'stesso_edificio_id' => $p->id])->assertSessionHasErrors('stesso_edificio_id');
        $this->put("/impostazioni/plessi/{$p->id}", ['nome' => 'Professionale', 'stesso_edificio_id' => $l->id])->assertSessionHasNoErrors();
        $this->get('/impostazioni/plessi')->assertOk()->assertSee('Nello stesso edificio o cortile di');
        $this->assertTrue(Plesso::vicini('Professionale', 'Liceo'));
        $this->assertCount(1, array_unique(array_column((new Problema)->attivita, 'sede')));
        // Anche un locale dell'altro plesso va bene.
        Aula::where('tipo', 'palestra')->update(['sede' => 'Liceo']);
        $motoria = Cattedra::whereRelation('materia', 'sigla', 'MOT')->whereRelation('classe', 'anno', 5)->first();
        $this->assertTrue((new Problema)->localiPer($motoria)->isNotEmpty());
    }

    public function test_ore_con_orari_diversi_non_si_accavallano_per_lo_stesso_docente(): void
    {
        // Il professionale comincia mezz'ora dopo: la sua 1ª ora cade a cavallo fra 1ª e 2ª del liceo.
        $ore = OraLezione::orderBy('numero')->get()->map(fn ($o) => ['inizio' => date('H:i', strtotime($o->inizio) + 1800), 'fine' => date('H:i', strtotime($o->fine) + 1800)])->all();
        [$l, $p] = $this->liceoEProfessionale(['ore' => $ore]);
        $p->update(['stesso_edificio_id' => $l->id]);
        $this->assertTrue(Plesso::accavalla('Professionale', 1, 'Liceo', 2));
        $this->assertFalse(Plesso::accavalla('Professionale', 2, 'Liceo', 1));
        $this->assertFalse(Plesso::accavalla('Liceo', 1, 'Liceo', 2));
        $v = app(Generatore::class)->genera('Prova', 10);
        $lezioni = $v->lezioni()->with('cattedra.classe')->get();
        $this->assertGreaterThan(50, $lezioni->count());
        $urti = 0;
        foreach ($lezioni->groupBy(fn ($x) => $x->giorno.'-'.$x->cattedra->docente_id) as $giorno) {
            foreach ($giorno as $a) {
                $urti += $giorno->filter(fn ($b) => $b->id !== $a->id && Plesso::accavalla($a->cattedra->classe->sede, $a->ora, $b->cattedra->classe->sede, $b->ora))->count();
            }
        }
        $this->assertSame(0, $urti);
        $this->assertTrue($lezioni->groupBy('cattedra.docente_id')->contains(fn ($x) => $x->pluck('cattedra.classe.sede')->unique()->count() > 1), 'Nessun docente lavora in tutti e due i plessi');
    }

    public function test_tempo_scuola_della_primaria(): void
    {
        $ore = ['SP-24' => [24, 26], 'SP' => [27, 29], 'SP-30' => [30, 32], 'SP-40' => [40, 40]];
        foreach ($ore as $codice => [$prima, $quinta]) {
            $i = Indirizzo::firstWhere('codice', $codice);
            $this->assertSame([$prima, $quinta], [$i->oreAnno(1), $i->oreAnno(5)], $codice);
            $this->assertSame($codice === 'SP-40', $i->quadro(1)->contains('materia', Materia::MENSA));
        }
        // La mensa conta come ore di scuola ma non ha voto né posto nello scrutinio.
        $pieno = Indirizzo::firstWhere('codice', 'SP-40');
        $pieno->preparaMaterie(1);
        $m = Materia::firstWhere('nome', Materia::MENSA);
        $this->assertSame('mensa', $m->tipo);
        $this->assertFalse($m->conVoto());
        $c = Classe::firstOrFail();
        $c->update(['ordine' => 'primaria', 'indirizzo_id' => $pieno->id, 'ore_settimanali' => 40]);
        Cattedra::create(['docente_id' => $c->cattedre()->value('docente_id'), 'classe_id' => $c->id, 'materia_id' => $m->id, 'tipo' => 'titolare', 'ore_settimanali' => 5]);
        $this->assertFalse($c->materie()->contains('id', $m->id));
        $this->come('dirigente');
        $this->get("/classi/{$c->id}")->assertOk()->assertSee(Materia::MENSA);
        $this->get('/impostazioni/materie')->assertOk();
    }
}
