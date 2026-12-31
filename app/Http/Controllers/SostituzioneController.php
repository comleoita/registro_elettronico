<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\OraLezione;
use App\Models\SupplenzaOraria;
use App\Models\VariazioneOrario;
use App\Services\Azioni\SostituzioniGiorno;
use App\Services\EsportaTabella;
use App\Services\Sostituzioni;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Sostituzioni giornaliere: riservate alla dirigenza, perché mostrano i motivi delle assenze. Docenti e studenti vedono solo il foglio del giorno. */
class SostituzioneController extends Controller
{
    public function __construct(private SostituzioniGiorno $azioni) {}

    public function index(Request $request)
    {
        return view('sostituzioni.index', $this->azioni->index($request));
    }

    public function genera(Request $request)
    {
        return $this->prosegui($this->azioni->genera($request));
    }

    /** Toglie solo gli abbinamenti automatici, per rifarli dopo un cambiamento. */
    public function azzera(Request $request)
    {
        return $this->prosegui($this->azioni->azzera($request));
    }

    public function store(Request $request)
    {
        return $this->prosegui($this->azioni->store($request));
    }

    public function destroy(SupplenzaOraria $supplenza)
    {
        return $this->prosegui($this->azioni->destroy($supplenza));
    }

    /** Entrata posticipata o uscita anticipata di una classe, comunicata in agenda. */
    public function riduci(Request $request)
    {
        return $this->prosegui($this->azioni->riduci($request));
    }

    public function ripristina(VariazioneOrario $variazione)
    {
        return $this->prosegui($this->azioni->ripristina($variazione));
    }

    public function avvisa(Request $request)
    {
        return $this->prosegui($this->azioni->avvisa($request));
    }

    /** Foglio A3 da esporre: solo chi sostituisce, dove e la firma. Nessun assente, motivo o compenso. */
    public function stampa(Request $request, string $quale)
    {
        $q = $this->azioni->quadro($request);
        $dati = ['q' => $q, 'ore' => OraLezione::get()->keyBy('numero')];

        return Pdf::loadView($quale === 'esporre' ? 'pdf.sostituzioni' : 'pdf.sostituzioni-dirigenza', $dati)->setPaper('a3', $quale === 'esporre' ? 'portrait' : 'landscape')
            ->download('sostituzioni-'.($quale === 'esporre' ? '' : 'dirigenza-').$q->data->format('Y-m-d').'.pdf');
    }

    /** Foglio del giorno per docenti e studenti. */
    public function giorno(Request $request)
    {
        return view('sostituzioni.giorno', $this->azioni->giorno($request));
    }

    public function giornoPdf(Request $request)
    {
        $dati = $this->azioni->giorno($request);
        abort_if($dati['q']->sciopero !== null, 404);

        return Pdf::loadView('pdf.sostituzioni', $dati + ['a4' => true])->setPaper('a4')->download('sostituzioni-'.$dati['q']->data->format('Y-m-d').'.pdf');
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        $q = $this->azioni->quadro($request);

        return $esporta->risposta($formato, 'Sostituzioni del '.$q->data->format('d-m-Y'), ['Ora', 'Classe', 'Aula', 'Materia', 'Docente assente', 'Motivo', 'Stato', 'Sostituto', 'Tipo'],
            $q->righe->map(fn ($r) => [$r->ora.'ª', $r->nome, $r->locale, $r->materia, $r->assenze->map(fn ($a) => $a->docente->nominativo)->join(', '), $r->assenze->map(fn ($a) => etichetta('motivi_assenza_docente', $a->motivo))->join(', '),
                Sostituzioni::STATI[$r->stato], $r->supplenza?->supplente->nominativo, $r->supplenza ? etichetta('tipi_supplenza', $r->supplenza->tipo) : '']));
    }
}
