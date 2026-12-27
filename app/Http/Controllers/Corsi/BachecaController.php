<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Commento;
use App\Models\Corsi\Corso;
use App\Services\ClasseVirtuale;
use Illuminate\Http\Request;

/** Annunci del corso e commenti. */
class BachecaController extends Controller
{
    public function __construct(private ClasseVirtuale $servizio) {}

    private function valida(Request $request): array
    {
        $dati = $request->validate(['testo' => 'required|string|max:50000', 'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE]);

        return ['testo' => $dati['testo'], 'commenti' => $request->boolean('commenti'), 'in_alto' => $request->boolean('in_alto')];
    }

    public function pubblica(Request $request, Corso $corso)
    {
        $this->consenti($corso->gestisce($request->user()));
        $a = $corso->annunci()->make($this->valida($request) + ['autore_id' => $request->user()->id]);
        if ($a->testo === null) {
            return back()->withInput()->withErrors('Scrivi il testo dell\'annuncio.');
        }
        $a->save();
        $this->allega($request, $a);
        $this->servizio->avvisa($corso->alunni()->pluck('user_id'), 'Nuovo annuncio - '.$corso->nome, trim(html_entity_decode(strip_tags(str_replace('</p>', ' ', $a->testo)))), route('corsi.show', $corso));

        return $this->fatto('Annuncio pubblicato.', 'corsi.show', $corso);
    }

    public function modifica(Request $request, Annuncio $annuncio)
    {
        $this->consenti($annuncio->corso->gestisce($request->user()));

        return view('corsi.annuncio', ['annuncio' => $annuncio, 'corso' => $annuncio->corso]);
    }

    public function aggiorna(Request $request, Annuncio $annuncio)
    {
        $this->consenti($annuncio->corso->gestisce($request->user()));
        $annuncio->fill($this->valida($request));
        if ($annuncio->testo === null) {
            return back()->withInput()->withErrors('Scrivi il testo dell\'annuncio.');
        }
        $annuncio->save();
        $this->allega($request, $annuncio);

        return $this->fatto('Annuncio modificato.', 'corsi.show', $annuncio->corso);
    }

    public function elimina(Request $request, Annuncio $annuncio)
    {
        $this->consenti($annuncio->corso->gestisce($request->user()));
        $this->servizio->eliminaAnnuncio($annuncio);

        return $this->fatto('Annuncio eliminato.', 'corsi.show', $annuncio->corso);
    }

    public function commenta(Request $request, Annuncio $annuncio)
    {
        $this->consenti($annuncio->commentabile($request->user()));
        $annuncio->messaggi()->create($request->validate(['testo' => 'required|string|max:2000']) + ['autore_id' => $request->user()->id]);

        return redirect(route('corsi.show', $annuncio->corso).'#annuncio-'.$annuncio->id);
    }

    private function annuncio(Commento $commento): Annuncio
    {
        abort_unless($commento->commentabile instanceof Annuncio, 404);

        return $commento->commentabile;
    }

    /** I docenti nascondono o mostrano di nuovo un commento. */
    public function nascondi(Request $request, Commento $commento)
    {
        $this->consenti($this->annuncio($commento)->corso->gestisce($request->user()));
        $commento->update(['nascosto_il' => $commento->nascosto_il ? null : now()]);

        return $this->fatto($commento->nascosto_il ? 'Commento nascosto agli studenti.' : 'Commento di nuovo visibile.');
    }

    /** Elimina chi lo ha scritto oppure un docente del corso. */
    public function eliminaCommento(Request $request, Commento $commento)
    {
        $a = $this->annuncio($commento);
        $u = $request->user();
        // Un commento nascosto resta al docente: lo studente non può farlo sparire.
        $this->consenti($a->corso->gestisce($u) || ($commento->autore_id === $u->id && ! $commento->nascosto_il && $a->corso->commenta($u)));
        $commento->delete();

        return $this->fatto('Commento eliminato.');
    }
}
