<?php

namespace App\Http\Controllers;

use App\Models\Circolare;
use App\Services\Azioni\Circolari;
use App\Services\CopieProtocollate;
use App\Services\EsportaTabella;
use App\Services\Protocollo;
use App\Services\Sito;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CircolareController extends Controller
{
    public function __construct(private Circolari $azioni) {}

    public function index(Request $request)
    {
        return view('circolari.index', $this->azioni->index($request));
    }

    public function create(Request $request)
    {
        return view('circolari.form', ['circolare' => new Circolare(['tipo' => $request->user()->gestione() ? 'circolare' : 'comunicazione'])] + $this->azioni->opzioni($request));
    }

    /** Dopo la pubblicazione si può ancora mettere la circolare sul sito o toglierla. */
    public function sito(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->sito($request, $circolare));
    }

    public function store(Request $request)
    {
        return $this->prosegui($this->azioni->store($request));
    }

    public function edit(Request $request, Circolare $circolare)
    {
        $this->azioni->gestibile($request, $circolare);
        abort_if($circolare->pubblicata_il, 422, 'Una circolare pubblicata non si può modificare.');
        abort_if($circolare->inFirma(), 422, 'La circolare è in coda per la firma: per modificarla toglila dalla coda.');

        return view('circolari.form', ['circolare' => $circolare->load('regole', 'allegati')] + $this->azioni->opzioni($request));
    }

    public function update(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->update($request, $circolare));
    }

    /** Il numero progressivo si assegna alla pubblicazione, per anno scolastico e per tipo: le bozze non lasciano buchi. */
    public function pubblica(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->pubblica($request, $circolare));
    }

    public function ritira(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->ritira($request, $circolare));
    }

    public function aggiorna(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->aggiorna($request, $circolare));
    }

    public function show(Request $request, Circolare $circolare)
    {
        return view('circolari.show', $this->azioni->show($request, $circolare));
    }

    public function rispondi(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->rispondi($request, $circolare));
    }

    public function esporta(Request $request, Circolare $circolare, string $formato, EsportaTabella $esporta)
    {
        $this->azioni->gestibile($request, $circolare);

        return $esporta->risposta($formato, "Prese visione {$circolare->protocollo}", ['Nominativo', 'Ruolo', 'Letta il', 'Confermata il', 'Adesione'],
            $circolare->destinatari()->orderBy('cognome')->orderBy('nome')->get()->map(fn ($d) => [$d->nominativo, $d->ruolo->etichetta(), $d->pivot->letta_il, $d->pivot->confermata_il, $d->pivot->adesione === null ? '' : ($d->pivot->adesione ? 'Sì' : 'No')]));
    }

    public function pdf(Request $request, Circolare $circolare)
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $circolare->autore_id === $u->id || ($circolare->pubblicata_il && $circolare->destinatari()->where('users.id', $u->id)->exists()));

        $nome = Str::slug($circolare->protocollo).'.pdf';
        $bozza = fn () => Pdf::loadView('pdf.circolare', ['circolare' => $circolare->load('regole', 'autore')])->download($nome);

        return $circolare->pubblicata_il || $circolare->inFirma() ? app(CopieProtocollate::class)->scarica($circolare->tipo === 'circolare' ? 'circolare' : 'comunicazione', $circolare, $nome, $bozza) : $bozza();
    }

    /**
     * Una bozza si cancella e basta. Una circolare pubblicata sparisce per tutti, anche dal sito, e libera il suo numero;
     * nel protocollo la registrazione resta, annullata e con il motivo: quel numero non si riassegna (art. 54, D.P.R. 445/2000).
     */
    public function destroy(Request $request, Circolare $circolare)
    {
        return $this->prosegui($this->azioni->destroy($request, $circolare));
    }
}
