<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Commento;
use App\Models\Corsi\Corso;
use App\Services\Azioni\Bacheca;
use App\Services\ClasseVirtuale;
use Illuminate\Http\Request;

/** Annunci del corso e commenti. */
class BachecaController extends Controller
{
    public function __construct(private ClasseVirtuale $servizio, private Bacheca $azioni) {}

    public function pubblica(Request $request, Corso $corso)
    {
        return $this->prosegui($this->azioni->pubblica($request, $corso));
    }

    public function modifica(Request $request, Annuncio $annuncio)
    {
        $this->consenti($annuncio->corso->gestisce($request->user()));

        return view('corsi.annuncio', ['annuncio' => $annuncio, 'corso' => $annuncio->corso]);
    }

    public function aggiorna(Request $request, Annuncio $annuncio)
    {
        $this->consenti($annuncio->corso->gestisce($request->user()));
        $annuncio->fill($this->azioni->valida($request));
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
        return $this->prosegui($this->azioni->commenta($request, $annuncio));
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
        abort_if($commento->eliminato_il !== null, 404);
        $commento->update(['nascosto_il' => $commento->nascosto_il ? null : now()]);

        return $this->fatto($commento->nascosto_il ? 'Commento nascosto agli studenti.' : 'Commento di nuovo visibile.');
    }

    /** Elimina chi lo ha scritto oppure un docente del corso. */
    public function eliminaCommento(Request $request, Commento $commento)
    {
        $a = $this->annuncio($commento);
        $u = $request->user();
        // Un commento nascosto resta al docente: lo studente non può farlo sparire.
        abort_if($commento->eliminato_il !== null, 404);
        $this->consenti($a->corso->gestisce($u) || ($commento->autore_id === $u->id && ! $commento->nascosto_il && $a->corso->commenta($u)));
        $this->azioni->eliminaCommento($commento);

        return $this->fatto('Commento eliminato.');
    }
}
