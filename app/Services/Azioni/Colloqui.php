<?php

namespace App\Services\Azioni;

use App\Models\DisponibilitaColloquio;
use App\Models\PrenotazioneColloquio;
use App\Services\Notifiche;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Disponibilità e prenotazioni dei colloqui, dalla parte del docente. Vale per le pagine e per le API. */
class Colloqui extends Azione
{
    public function index(Request $request): array
    {
        return ['disponibilita' => DisponibilitaColloquio::with(['prenotazioni.genitore', 'prenotazioni.alunno.iscrizioneCorrente.classe'])
            ->where('docente_id', $request->user()->docente->id)->where('data', '>=', today()->subDays(30)->format('Y-m-d'))->orderBy('data')->orderBy('inizio')->get()];
    }

    public function store(Request $request): Esito
    {
        $dati = $request->validate([
            'data' => 'required|date|after:today', 'inizio' => 'required|date_format:H:i', 'fine' => 'required|date_format:H:i|after:inizio', 'posti' => 'required|integer|between:1,20',
            'modalita' => 'required|in:presenza,distanza', 'luogo' => 'nullable|string|max:255', 'note' => 'nullable|string|max:255', 'ripeti' => 'required|integer|between:1,20',
        ]);
        $ripeti = $dati['ripeti'];
        unset($dati['ripeti']);
        for ($i = 0; $i < $ripeti; $i++) {
            DisponibilitaColloquio::create(['docente_id' => $request->user()->docente->id, 'data' => Carbon::parse($dati['data'])->addWeeks($i)] + $dati);
        }

        return $this->fatto('Disponibilità inserita.');
    }

    public function destroy(Request $request, DisponibilitaColloquio $disponibilita): Esito
    {
        $this->consenti($disponibilita->docente_id === $request->user()->docente->id);
        // Con prenotazioni esistenti il ricevimento si sospende, così le famiglie lo vedono come annullato.
        $prenotazioni = $disponibilita->prenotazioni()->with('genitore')->get();
        $prenotazioni->isNotEmpty() ? $disponibilita->update(['attiva' => ! $disponibilita->attiva]) : $disponibilita->delete();
        foreach ($disponibilita->data->gte(today()) ? $prenotazioni->groupBy('alunno_id') : [] as $alunno => $gruppo) {
            app(Notifiche::class)->invia($gruppo->pluck('genitore.user_id'), 'colloquio', $disponibilita->attiva ? 'Colloquio confermato' : 'Colloquio annullato dal docente',
                $request->user()->nominativo.', '.$disponibilita->data->format('d/m/Y').' alle '.substr($disponibilita->inizio, 0, 5), route('famiglia.show', [$alunno, 'colloqui']));
        }

        return $this->fatto('Disponibilità aggiornata.');
    }

    public function esito(Request $request, PrenotazioneColloquio $prenotazione): Esito
    {
        $this->consenti($prenotazione->disponibilita->docente_id === $request->user()->docente->id);
        $prenotazione->update($request->validate(['esito' => 'nullable|string|max:255']));

        return $this->fatto('Annotazione salvata.');
    }
}
