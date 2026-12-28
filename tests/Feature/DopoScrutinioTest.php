<?php

namespace Tests\Feature;

use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Nota;
use App\Models\User;
use App\Services\GestoreScrutinio;
use Tests\TestCase;

/** Chiuso lo scrutinio, lezioni, assenze e note già valutate non cambiano più. */
class DopoScrutinioTest extends TestCase
{
    public function test_registro_chiuso_fino_al_giorno_dello_scrutinio(): void
    {
        $docente = User::firstWhere('username', 'docente.matematica');
        $classe = $docente->cattedreAttive()->first()->classe;
        $materia = $docente->cattedreAttive()->firstWhere('classe_id', $classe->id)->materia_id;
        Lezione::whereIn('data', ['2026-12-04', '2026-12-09', '2026-12-10'])->delete();
        EventoPresenza::whereIn('data', ['2026-12-04', '2026-12-09'])->delete();
        $a = $classe->alunniIl()->first();
        $lezione = Lezione::create(['classe_id' => $classe->id, 'docente_id' => $docente->docente->id, 'materia_id' => $materia, 'data' => '2026-12-04', 'ora' => 1, 'tipo' => 'ordinaria']);
        $evento = EventoPresenza::create(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => '2026-12-04', 'tipo' => 'assenza', 'registrata_da' => 1]);
        $nota = Nota::create(['classe_id' => $classe->id, 'alunno_id' => $a->id, 'data' => '2026-12-04', 'tipo' => 'disciplinare', 'testo' => 'Prova', 'autore_id' => $docente->id]);
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi[0]);
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now(), 'data' => '2026-12-07']);

        $this->come('docente.matematica');
        $base = "/registro/{$classe->id}";
        $firma = fn ($g) => ['data' => $g, 'ora' => 2, 'ore' => 1, 'materia_id' => $materia, 'tipo' => 'ordinaria'];
        $this->post("$base/firma", $firma('2026-12-04'))->assertSessionHasErrors('data');
        $this->post("$base/presenza", ['data' => '2026-12-04', 'alunni' => [$a->id], 'stato' => 'presente'])->assertSessionHasErrors('data');
        $this->post("$base/presenza-ora", ['data' => '2026-12-04', 'ora' => 1, 'alunno_id' => $a->id, 'stato_ora' => 'presente'])->assertSessionHasErrors('data');
        $this->post("$base/note", ['data' => '2026-12-04', 'tipo' => 'disciplinare', 'testo' => 'Tardiva'])->assertSessionHasErrors('data');
        $this->delete(route('registro.eliminaLezione', $lezione))->assertSessionHasErrors('data');
        $this->post(route('registro.annullaNota', $nota))->assertSessionHasErrors('data');
        $this->assertTrue($lezione->fresh() && $evento->fresh() && $nota->fresh()->annullata_il === null);
        $this->get("$base?data=2026-12-04")->assertOk()->assertSee('Lo scrutinio è chiuso')->assertDontSee('id="cambia-presenza"', false)->assertDontSee('id="modale-firma"', false);

        // Giustificare si può ancora, ma le ore contate non cambiano.
        $this->post(route('registro.giustifica', $evento), ['motivazione' => 'Famiglia', 'deroga' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($evento->fresh()->giustificata());
        $this->assertFalse((bool) $evento->fresh()->deroga);

        // I giorni dopo la seduta restano aperti; il dirigente può sempre correggere.
        $this->post("$base/firma", $firma('2026-12-09'))->assertSessionHasNoErrors();
        $this->come('dirigente');
        $this->post("$base/presenza", ['data' => '2026-12-04', 'alunni' => [$a->id], 'stato' => 'presente'])->assertSessionHasNoErrors();
        $this->assertNull($evento->fresh());
        // Riaperto lo scrutinio, il registro torna modificabile.
        $s->update(['stato' => 'aperto', 'chiuso_il' => null]);
        $this->come('docente.matematica');
        $this->post("$base/firma", $firma('2026-12-04'))->assertSessionHasNoErrors();
    }
}
