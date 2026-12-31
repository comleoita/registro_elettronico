<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Elemento;
use App\Services\ClasseVirtuale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Classe virtuale: lavori degli studenti. Vale per le pagine e per le API. */
class Consegne extends Azione
{
    public const MAX_FILE = 10;

    public function __construct(private ClasseVirtuale $servizio) {}

    /** Lo studente a cui è assegnato: solo lui lavora alla consegna, mai il genitore. */
    public function studente(Request $request, Elemento $elemento): Alunno
    {
        $a = $request->user()->alunno;
        $this->consenti($request->user()->famiglia() && $a !== null && $elemento->assegnatoA($a));

        return $a;
    }

    /** Salva la bozza oppure consegna. */
    public function salva(Request $request, Elemento $elemento): Esito
    {
        $a = $this->studente($request, $elemento);
        abort_unless($elemento->tipo === 'compito' && $elemento->da_consegnare, 404);
        $dati = $request->validate(['testo' => 'nullable|string|max:100000', 'allegati' => 'nullable|array|max:'.self::MAX_FILE, 'allegati.*' => self::REGOLE_FILE, 'togli' => 'nullable|array', 'togli.*' => 'integer', 'azione' => 'required|in:bozza,consegna']);
        $c = Consegna::firstOrCreate(['elemento_id' => $elemento->id, 'alunno_id' => $a->id]);
        $c->setRelation('elemento', $elemento);
        if (! $c->modificabile()) {
            throw ValidationException::withMessages(['consegna' => $c->stato === 'bozza' ? 'La consegna è chiusa.' : 'Hai già consegnato: per cambiare qualcosa ritira prima la consegna.']);
        }
        $togli = $c->allegati()->whereIn('id', $dati['togli'] ?? [])->get();
        $file = $c->allegati()->count() - $togli->count() + count($request->file('allegati', []));
        if ($file > self::MAX_FILE) {
            throw ValidationException::withMessages(['allegati' => 'Puoi consegnare al massimo '.self::MAX_FILE.' file.']);
        }
        $c->testo = $dati['testo'] ?? null;
        $consegna = $dati['azione'] === 'consegna';
        if ($consegna && $c->testo === null && $file === 0) {
            throw ValidationException::withMessages(['consegna' => 'Scrivi qualcosa o aggiungi un file prima di consegnare.']);
        }
        // Un lavoro da rifare resta al docente com'era finché non viene consegnato di nuovo.
        if (! $consegna && $c->stato === 'restituita') {
            throw ValidationException::withMessages(['consegna' => 'Il lavoro è da rifare: consegnalo quando è pronto.']);
        }
        foreach ($togli as $f) {
            Storage::delete($f->percorso);
            $f->delete();
        }
        $this->allega($request, $c);
        if ($consegna) {
            $c->fill(['stato' => 'consegnata', 'consegnata_il' => now(), 'invii' => $c->invii + 1, 'in_ritardo' => ! $c->rifare && $elemento->scaduto(), 'rifare' => false]);
        }
        $c->save();

        return $this->fatto($consegna ? 'Consegnato.' : 'Bozza salvata: ricordati di consegnare.', 'corsi.elementi.show', $elemento);
    }

    public function ritira(Request $request, Elemento $elemento): Esito
    {
        $a = $this->studente($request, $elemento);
        $c = $elemento->consegne()->where('alunno_id', $a->id)->firstOrFail();
        $errore = match (true) {
            $elemento->tipo !== 'compito' || $c->stato !== 'consegnata' => 'Non c\'è una consegna da ritirare.',
            $c->valutata() => 'Il docente ha già iniziato a correggere: non puoi più ritirare la consegna.',
            ! $elemento->aperto() => 'La consegna è chiusa: non puoi più ritirarla.',
            default => null,
        };
        if ($errore) {
            $this->rifiuta($errore);
        }
        $c->update(['stato' => 'bozza', 'consegnata_il' => null, 'in_ritardo' => false]);

        return $this->fatto('Consegna ritirata: modificala e consegna di nuovo.', 'corsi.elementi.show', $elemento);
    }

    /** Messaggio privato fra studente e chi conduce il corso. */
    public function messaggio(Request $request, Elemento $elemento, Alunno $alunno): Esito
    {
        $u = $request->user();
        $docente = $elemento->corso->gestisce($u);
        $this->consenti($elemento->corso->scrivibile() && ($docente ? $elemento->alunni()->contains('id', $alunno->id) : $u->alunno?->id === $alunno->id && $elemento->assegnatoA($alunno)));
        $dati = $request->validate(['testo' => 'required|string|max:2000']);
        $c = Consegna::firstOrCreate(['elemento_id' => $elemento->id, 'alunno_id' => $alunno->id]);
        $c->messaggi()->create($dati + ['autore_id' => $u->id]);
        if ($docente) {
            $this->servizio->avvisa([$alunno->user_id], ($u->dirigenza() ? 'Messaggio di '.$u->nominativo : 'Messaggio del docente').' - '.$elemento->corso->nome, $elemento->titolo, route('corsi.elementi.show', $elemento));
        } else {
            $docenti = $elemento->corso->docenti()->reject(fn ($d) => $d->sostegno)->map(fn ($d) => $d->user->id);
            $autore = $elemento->autore;
            $this->servizio->avvisa($docenti->contains($elemento->autore_id) || ($autore?->attivo && $autore->dirigenza()) ? [$elemento->autore_id] : $docenti, 'Messaggio di '.$alunno->nominativo, $elemento->titolo.' - '.$elemento->corso->nome, route('corsi.correggi', [$elemento, $alunno]));
        }

        return $this->fatto('Messaggio inviato.');
    }
}
