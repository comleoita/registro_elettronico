<?php

namespace App\Services\Azioni;

use App\Models\DisponibilitaColloquio;
use App\Models\PrenotazioneColloquio;
use App\Services\Notifiche;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    /**
     * Modifica di una disponibilità da oggi in poi. I posti non scendono sotto le prenotazioni già fatte, salvo zero:
     * chiude il giorno a nuove prenotazioni e chi ha già prenotato resta.
     */
    public function update(Request $request, DisponibilitaColloquio $disponibilita): Esito
    {
        $this->consenti($disponibilita->docente_id === $request->user()->docente->id);
        abort_if($disponibilita->data->lt(today()), 422, 'Un ricevimento passato non si può modificare.');
        $dati = $request->validate([
            'inizio' => 'required|date_format:H:i', 'fine' => 'required|date_format:H:i|after:inizio', 'posti' => 'required|integer|between:0,20',
            'modalita' => 'required|in:presenza,distanza', 'luogo' => 'nullable|string|max:255', 'note' => 'nullable|string|max:255',
        ]) + ['luogo' => null, 'note' => null];
        // Con la riga bloccata una prenotazione non può arrivare fra il conteggio e il salvataggio.
        [$cambiato, $prenotazioni] = DB::transaction(function () use ($disponibilita, $dati) {
            $d = DisponibilitaColloquio::lockForUpdate()->findOrFail($disponibilita->id);
            $prenotazioni = $d->prenotazioni()->with(['genitore', 'alunno'])->get();
            if ($dati['posti'] > 0 && $dati['posti'] < $prenotazioni->count()) {
                throw ValidationException::withMessages(['posti' => "Ci sono già {$prenotazioni->count()} prenotazioni: indica almeno altrettanti posti, oppure zero per non accettarne altre."]);
            }
            $prima = [substr($d->inizio, 0, 5), substr($d->fine, 0, 5), $d->modalita, (string) $d->luogo];
            $d->update($dati);

            return [$prima !== [$dati['inizio'], $dati['fine'], $dati['modalita'], (string) $dati['luogo']], $prenotazioni];
        });
        $disponibilita->refresh();
        // Si avvisa solo di ciò che cambia l'appuntamento: orario, luogo o modalità.
        if ($cambiato && $disponibilita->attiva) {
            $testo = $request->user()->nominativo.', '.$disponibilita->data->format('d/m/Y').' dalle '.$dati['inizio'].' alle '.$dati['fine'].', '
                .($dati['modalita'] === 'presenza' ? 'in presenza' : 'a distanza').($dati['luogo'] ? ': '.$dati['luogo'] : '');
            foreach ($prenotazioni->groupBy('alunno_id') as $alunno => $gruppo) {
                // Lo studente maggiorenne che ha prenotato da sé non ha un genitore collegato.
                $chi = $gruppo->map(fn ($p) => $p->genitore?->user_id ?? $p->alunno->user_id);
                app(Notifiche::class)->invia($chi, 'colloquio', 'Colloquio modificato dal docente', $testo, route('famiglia.show', [$alunno, 'colloqui']));
            }
        }

        return $this->fatto('Disponibilità aggiornata.');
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
