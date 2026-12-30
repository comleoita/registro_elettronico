<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Nota;
use App\Services\ArchivioRegistri;
use App\Services\Azioni\Registro;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class RegistroController extends Controller
{
    public function __construct(private Registro $azioni) {}

    public function index(Request $request)
    {
        return view('registro.index', $this->azioni->index($request));
    }

    /** Dati utili in classe: nascita, telefoni, entrate e uscite permanenti approvate. */
    public function studente(Request $request, Classe $classe, Alunno $alunno)
    {
        return view($request->ajax() ? 'registro.parti.studente' : 'registro.studente', $this->azioni->studente($request, $classe, $alunno));
    }

    public function show(Request $request, Classe $classe)
    {
        return view('registro.show', $this->azioni->show($request, $classe));
    }

    public function firma(Request $request, Classe $classe)
    {
        return $this->prosegui($this->azioni->firma($request, $classe));
    }

    public function correggiLezione(Request $request, Lezione $lezione)
    {
        return $this->prosegui($this->azioni->correggiLezione($request, $lezione));
    }

    public function eliminaLezione(Request $request, Lezione $lezione)
    {
        return $this->prosegui($this->azioni->eliminaLezione($request, $lezione));
    }

    /** Presenza di uno o più studenti nella giornata. */
    public function presenza(Request $request, Classe $classe)
    {
        return $this->prosegui($this->azioni->presenza($request, $classe));
    }

    /** Stato di uno studente in una sola ora già firmata. */
    public function presenzaOra(Request $request, Classe $classe)
    {
        return $this->prosegui($this->azioni->presenzaOra($request, $classe));
    }

    /** Giustificazione da parte della scuola (libretto cartaceo, telefonata) ed eventuale deroga al limite di assenze. */
    public function giustifica(Request $request, EventoPresenza $evento)
    {
        return $this->prosegui($this->azioni->giustifica($request, $evento));
    }

    public function nota(Request $request, Classe $classe)
    {
        return $this->prosegui($this->azioni->nota($request, $classe));
    }

    /** Le note non si cancellano: restano in archivio come annullate e non sono più visibili alle famiglie. */
    public function annullaNota(Request $request, Nota $nota)
    {
        return $this->prosegui($this->azioni->annullaNota($request, $nota));
    }

    /** Registro di classe in PDF per il periodo scelto. */
    public function stampa(Request $request, Classe $classe, ArchivioRegistri $archivio)
    {
        $u = $request->user();
        $this->consenti($u->vedeRegistro($classe));
        $dati = $request->validate(['dal' => 'required|date_format:Y-m-d', 'al' => 'required|date_format:Y-m-d|after_or_equal:dal']);
        set_time_limit(120);
        $pdf = $archivio->stampaClasse($classe, Carbon::parse($dati['dal']), Carbon::parse($dati['al']), $u->alunniVisibili($classe));

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.Str::slug('registro '.$classe->nome).'.pdf"']);
    }

    public function argomenti(Request $request, Classe $classe)
    {
        return view('registro.argomenti', $this->azioni->argomenti($request, $classe));
    }
}
