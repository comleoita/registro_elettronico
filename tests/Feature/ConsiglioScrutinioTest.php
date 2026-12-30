<?php

namespace Tests\Feature;

use App\Models\AssenzaDocente;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Materia;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\ScrutinioVoto;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Services\GestoreScrutinio;
use App\Services\Riunioni;
use App\Services\SeduteScrutinio;
use Tests\TestCase;

class ConsiglioScrutinioTest extends TestCase
{
    private function apri(): Scrutinio
    {
        return app(GestoreScrutinio::class)->apri(Classe::firstWhere('anno', 3), anno_corrente()->periodi[0]);
    }

    /** @return array{Docente, Docente, Docente} assente, sostituto e un altro docente libero, tutti con utenza */
    private function docenti(Scrutinio $s): array
    {
        $consiglio = app(GestoreScrutinio::class)->consiglio($s);
        $assente = $consiglio->firstWhere('docente.cognome', 'Donati')['docente'];
        $liberi = app(GestoreScrutinio::class)->sostituti($s, $consiglio)->filter(fn ($d) => $d->user?->ruolo->value === 'docente')->values();
        while ($liberi->count() < 2) {
            $n = $liberi->count();
            $u = User::create(['username' => "libero$n", 'nome' => 'Libero', 'cognome' => "Prova$n", 'codice_fiscale' => $this->fiscale('Prova', 'Libero', '1980-01-01'), 'email' => "libero$n@example.org", 'password' => 'Registro2026', 'ruolo' => 'docente', 'attivo' => true]);
            $d = Docente::create(['nome' => 'Libero', 'cognome' => "Prova$n", 'user_id' => $u->id, 'attivo' => true]);
            $d->contratti()->create(['tipo' => 'indeterminato', 'dal' => '2026-09-01', 'ore_settimanali' => 18]);
            $liberi->push($d);
        }

        return [$assente, $liberi[0], $liberi[1]];
    }

    public function test_docenti_materie_e_sostituto_di_un_altra_materia(): void
    {
        $s = $this->apri();
        [$assente, $sostituto, $altro] = $this->docenti($s);
        $gestore = app(GestoreScrutinio::class);
        $url = fn (Docente $d) => "/scrutini/{$s->id}/consiglio/{$d->id}";
        $this->come($sostituto->user->username);
        $this->get("/scrutini/{$s->id}")->assertForbidden();

        $this->come('docente.matematica');
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('Docenti del Consiglio')->assertSee($assente->nominativo)->assertSee('Segna assente');
        $this->put($url($assente), [])->assertSessionHasNoErrors();
        $this->get("/scrutini/{$s->id}")->assertSee('Assente, manca il sostituto');
        $manca = fn () => collect($gestore->problemi($s->fresh()))->contains(fn ($p) => str_contains($p, 'va nominato il sostituto'));
        $this->assertTrue($manca());

        // Chi è già nel Consiglio non può sostituire: i componenti sarebbero uno in meno.
        $this->put($url($assente), ['sostituito_da_id' => $assente->id])->assertSessionHasErrors('sostituito_da_id');
        $this->put($url($assente), ['sostituito_da_id' => Docente::firstWhere('cognome', 'Pace')->id])->assertSessionHasErrors('sostituito_da_id');
        $this->put($url($altro), [])->assertNotFound();
        $this->put($url($assente), ['sostituito_da_id' => $sostituto->id])->assertSessionHasNoErrors();
        $this->assertFalse($manca());
        $this->put($url(Docente::firstWhere('cognome', 'Pace')), ['sostituito_da_id' => $sostituto->id])->assertSessionHasErrors('sostituito_da_id');
        $this->get("/scrutini/{$s->id}")->assertSee('lo sostituisce')->assertSee($sostituto->nominativo);
        $this->assertStringContainsString("sostituito da {$sostituto->nominativo}", $gestore->sostituzioni($s->fresh())->sole());
        $this->get("/scrutini/{$s->id}/stampa/verbale")->assertOk();

        // Il sostituto vede il tabellone e propone solo nelle materie di chi rappresenta.
        $sostituto = $sostituto->user->username;
        $this->come($sostituto);
        $this->get('/scrutini')->assertOk()->assertSee('Scrutini in cui sostituisci un collega');
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('In questo scrutinio sostituisci')->assertDontSee('Segna assente');
        $arte = $s->classe->cattedre()->where('docente_id', $assente->id)->whereRelation('materia', 'tipo', '!=', 'civica')->value('materia_id');
        $this->put("/scrutini/{$s->id}/alunni/13/voti/$arte", ['proposto' => 8])->assertSessionHasNoErrors();
        $this->assertSame(8, ScrutinioVoto::where('materia_id', $arte)->sole()->proposto);
        $this->put("/scrutini/{$s->id}/alunni/13/voti/".Materia::firstWhere('sigla', 'MAT')->id, ['proposto' => 8])->assertForbidden();
        $this->put($url($assente), ['presente' => 1])->assertForbidden();

        $this->come('docente.matematica');
        $this->put($url($assente), ['presente' => 1])->assertSessionHasNoErrors();
        $this->come($sostituto);
        $this->get("/scrutini/{$s->id}")->assertForbidden();
    }

    public function test_assenza_registrata_e_sostituto_non_disponibile(): void
    {
        $s = $this->apri();
        $s->update(['data' => '2026-12-10']);
        [$assente, $sostituto] = $this->docenti($s);
        foreach ([$assente, $sostituto] as $d) {
            AssenzaDocente::create(['docente_id' => $d->id, 'dal' => '2026-12-10', 'al' => '2026-12-10', 'motivo' => 'malattia']);
        }
        $this->come('docente.matematica');
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee("risultano assenti: {$assente->nominativo}");
        $this->put("/scrutini/{$s->id}/consiglio/{$assente->id}", ['sostituito_da_id' => $sostituto->id])->assertSessionHasErrors('sostituito_da_id');
    }

    public function test_il_sostituto_entra_nella_riunione_e_ne_esce_se_cambia(): void
    {
        $s = $this->apri();
        [$assente, $uno, $due] = $this->docenti($s);
        $r = Riunione::create(['tipo_id' => TipoRiunione::firstWhere('scrutinio', true)->id, 'anno_scolastico_id' => anno_corrente()->id, 'classe_id' => $s->classe_id, 'periodo_id' => $s->periodo_id,
            'titolo' => 'Scrutinio', 'data' => '2026-12-10', 'inizio' => '15:00', 'fine' => '16:00', 'stato' => 'in_corso']);
        app(Riunioni::class)->aggiungi($r, $assente->user, 'membro');
        $servizio = app(SeduteScrutinio::class);
        $servizio->sostituisci($s, $assente, false, $uno);
        $p = fn (Docente $d) => $r->partecipanti()->firstWhere('user_id', $d->user_id)?->presenza;
        $this->assertSame(['giustificato', 'presente', null], [$p($assente), $p($uno), $p($due)]);
        $servizio->sostituisci($s, $assente, false, $due);
        $this->assertSame([null, 'presente'], [$p($uno), $p($due)]);
        $this->assertFalse($r->partecipanti()->where('user_id', $uno->user_id)->exists());
        $servizio->sostituisci($s, $assente, true, null);
        $this->assertSame('presente', $p($assente));
        $this->assertFalse($r->partecipanti()->where('user_id', $due->user_id)->exists());
    }
}
