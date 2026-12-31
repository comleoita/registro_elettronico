<?php

namespace Tests\Feature;

use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\PresenzaOra;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GiornoSenzaLezioneTest extends TestCase
{
    public function test_presenze_nl_e_non_modificabili(): void
    {
        $classe = Classe::firstWhere('anno', 1);
        $giovedi = Carbon::parse('2026-10-08');
        $domenica = Carbon::parse('2026-10-11');
        Carbon::setTestNow('2026-10-12 09:00:00');
        Chiusura::query()->delete();
        $this->come('dirigente');
        $pagina = fn (Carbon $g) => $this->get(route('registro.show', [$classe, 'data' => $g->format('Y-m-d')]))->assertOk();
        $pagina($giovedi)->assertSee('data-modale="#cambia-presenza"', false)->assertSee('p-presente"><b>P</b>', false)->assertDontSee('<b>NL</b>', false);

        Chiusura::create(['dal' => $giovedi->format('Y-m-d'), 'al' => $giovedi->format('Y-m-d'), 'descrizione' => 'Festa patronale']);
        $a = $classe->alunniIl($giovedi)->first();
        foreach ([$giovedi, $domenica] as $g) {
            $pagina($g)->assertSee('<b>NL</b>No lezione', false)->assertDontSee('<b>P</b>', false)->assertDontSee('data-modale="#cambia-presenza"', false)->assertDontSee('data-modale="#cambia-ora"', false);
            $data = $g->format('Y-m-d');
            $prima = [EventoPresenza::count(), PresenzaOra::count()];
            $this->post(route('registro.presenza', $classe), ['data' => $data, 'alunni' => [$a->id], 'stato' => 'assente'])->assertSessionHasErrors();
            // Con una lezione già firmata lo ferma il giorno, senza lezione non c'è un'ora da cambiare.
            $r = $this->post(route('registro.presenzaOra', $classe), ['data' => $data, 'alunno_id' => $a->id, 'ora' => 1, 'stato_ora' => 'assente']);
            $g->isSunday() ? $r->assertForbidden() : $r->assertSessionHasErrors('data');
            $this->assertSame($prima, [EventoPresenza::count(), PresenzaOra::count()]);
        }
        $pagina($giovedi)->assertSee('Lezioni sospese: Festa patronale.');
    }
}
