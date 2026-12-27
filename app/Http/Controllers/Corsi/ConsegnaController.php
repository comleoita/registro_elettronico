<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Griglia;
use App\Models\Corsi\Tentativo;
use App\Services\Azioni\Consegne;
use App\Services\Azioni\Voti;
use App\Services\ClasseVirtuale;
use App\Services\CorrezioneQuiz;
use App\Support\GrigliaVoti;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Consegne degli studenti, correzione, restituzione e voti nel registro. */
class ConsegnaController extends Controller
{
    private const MAX_FILE = 10;

    public function __construct(private ClasseVirtuale $servizio, private CorrezioneQuiz $quiz, private Consegne $azioni) {}

    // --- Studente

    /** Salva la bozza oppure consegna. */
    public function salva(Request $request, Elemento $elemento)
    {
        return $this->prosegui($this->azioni->salva($request, $elemento));
    }

    public function ritira(Request $request, Elemento $elemento)
    {
        return $this->prosegui($this->azioni->ritira($request, $elemento));
    }

    /** Messaggio privato fra studente e docenti del corso. */
    public function messaggio(Request $request, Elemento $elemento, Alunno $alunno)
    {
        return $this->prosegui($this->azioni->messaggio($request, $elemento, $alunno));
    }

    // --- Docente

    public function mostra(Request $request, Elemento $elemento, Alunno $alunno)
    {
        $u = $request->user();
        $corso = $elemento->corso;
        $this->consenti(! $u->famiglia() && $elemento->vede($u) && $elemento->valutabile());
        $alunni = $elemento->alunni();
        $consegne = $elemento->consegne()->get()->keyBy('alunno_id');
        abort_unless($alunni->contains('id', $alunno->id) || $consegne->has($alunno->id), 404);
        $c = $consegne[$alunno->id] ?? new Consegna(['elemento_id' => $elemento->id, 'alunno_id' => $alunno->id]);
        $c->setRelation('elemento', $elemento)->loadMissing('votoRegistro');
        $i = $alunni->search(fn ($a) => $a->id === $alunno->id);
        $tentativi = $elemento->tipo === 'quiz' ? $elemento->tentativi()->where('alunno_id', $alunno->id)->get()->each(fn ($t) => $t->setRelation('elemento', $elemento)) : collect();
        $migliore = $this->quiz->migliore($tentativi);

        return view('corsi.correggi', [
            'elemento' => $elemento, 'corso' => $corso, 'alunno' => $alunno, 'consegna' => $c, 'gestisce' => $corso->gestisce($u), 'quiz' => $this->quiz,
            'allegati' => $c->exists && $c->leggibile() ? $c->allegati : collect(), 'messaggi' => $c->exists && $corso->insegna($u) ? $c->messaggi()->with('autore')->get() : collect(),
            'precedente' => $i ? $alunni[$i - 1] : null, 'successivo' => $i === false ? null : ($alunni[$i + 1] ?? null), 'posizione' => $i === false ? null : $i + 1, 'totale' => $alunni->count(),
            'attesa' => $consegne->where('stato', 'consegnata')->count(), 'tentativi' => $tentativi,
            'tentativo' => $tentativi->firstWhere('id', $request->integer('tentativo')) ?? $migliore, 'migliore' => $migliore,
            'scelte' => GrigliaVoti::scelte($corso->scala()),
            'proposta' => $elemento->tipo === 'quiz' ? $this->quiz->proposta($elemento, $migliore) : ($elemento->griglia && ($p = Griglia::parte($elemento->griglia, $c->livelli)) !== null ? $corso->votoPer($p) : null),
        ]);
    }

    /** Salva voto, giudizio, griglia e punti delle risposte; a richiesta restituisce il lavoro. */
    public function valuta(Request $request, Elemento $elemento, Alunno $alunno)
    {
        $this->consenti($elemento->corso->gestisce($request->user()) && $elemento->valutabile() && $elemento->alunni()->contains('id', $alunno->id));
        $scelte = GrigliaVoti::scelte($elemento->corso->scala());
        $dati = $request->validate([
            'voto' => ['nullable', 'string', Rule::in(array_map(strval(...), array_keys($scelte)))], 'giudizio' => 'nullable|string|max:5000',
            'livelli' => 'nullable|array', 'livelli.*' => 'nullable|integer|min:0', 'tentativo' => 'nullable|integer', 'punti' => 'nullable|array', 'punti.*' => 'nullable|numeric|between:0,999',
            'azione' => 'required|in:salva,restituisci',
        ]);
        $c = DB::transaction(function () use ($request, $elemento, $alunno, $dati) {
            $c = Consegna::firstOrCreate(['elemento_id' => $elemento->id, 'alunno_id' => $alunno->id]);
            $c->setRelation('elemento', $elemento);
            if (! empty($dati['tentativo'])) {
                $this->punti($elemento->tentativi()->where('alunno_id', $alunno->id)->findOrFail($dati['tentativo']), $elemento, $dati['punti'] ?? []);
            }
            $livelli = $elemento->griglia ? array_filter(array_map(fn ($l) => $l === null ? null : (int) $l, array_intersect_key($dati['livelli'] ?? [], $elemento->griglia['criteri'])), fn ($l) => $l !== null && isset($elemento->griglia['livelli'][$l])) : [];
            $c->fill(['voto' => $dati['voto'] ?? null, 'giudizio' => $dati['giudizio'] ?? null, 'livelli' => $livelli ?: null]);
            if ($dati['azione'] === 'restituisci') {
                $c->rifare = $elemento->tipo === 'compito' && $request->boolean('rifare');
                if (! $c->valutata() && ! $c->rifare && ! $livelli && $elemento->tipo === 'compito') {
                    throw ValidationException::withMessages(['voto' => 'Prima di restituire scrivi un voto o un giudizio.']);
                }
                $c->fill(['stato' => 'restituita', 'restituita_il' => now()]);
            }
            $c->save();

            return $c;
        });
        if ($dati['azione'] === 'restituisci') {
            $this->avvisaRestituzione($elemento, [$c]);
        }
        $avviso = $c->votoDiverso() ? ' Il voto nel registro è diverso: aggiornalo dalla pagina del compito.' : '';
        $fatto = ($dati['azione'] === 'restituisci' ? 'Lavoro restituito a '.$alunno->nome.'.' : 'Valutazione salvata.').$avviso;
        if ($request->boolean('prossimo') && ($p = $this->prossimo($elemento, $alunno))) {
            return $this->fatto($fatto, 'corsi.correggi', [$elemento, $p]);
        }

        return $this->fatto($fatto, 'corsi.correggi', [$elemento, $alunno]);
    }

    /** Punti dati dal docente alle risposte di un tentativo consegnato. */
    private function punti(Tentativo $t, Elemento $elemento, array $punti): void
    {
        abort_if($t->aperto(), 422, 'Lo studente sta ancora svolgendo il quiz.');
        $punteggi = $t->punteggi;
        foreach ($elemento->domande as $d) {
            if (isset($punti[$d->id])) {
                if ($punti[$d->id] > $d->punti) {
                    throw ValidationException::withMessages(['punti' => 'Il punteggio di una risposta non può superare quello della domanda.']);
                }
                $punteggi[$d->id] = round((float) $punti[$d->id], 2);
            }
        }
        $t->update(['punteggi' => $punteggi]);
    }

    /** Il prossimo lavoro da correggere, ripartendo dall'inizio quando si arriva in fondo. */
    private function prossimo(Elemento $elemento, Alunno $dopo): ?Alunno
    {
        $attesa = $elemento->consegne()->where('stato', 'consegnata')->where('alunno_id', '!=', $dopo->id)->get()->filter(fn ($c) => ! $c->valutata())->pluck('alunno_id')->flip();
        $alunni = $elemento->alunni();
        $i = $alunni->search(fn ($a) => $a->id === $dopo->id);

        return $alunni->slice($i + 1)->concat($alunni->take($i))->first(fn ($a) => $attesa->has($a->id));
    }

    private function avvisaRestituzione(Elemento $e, iterable $consegne): void
    {
        $this->servizio->avvisa(collect($consegne)->map(fn ($c) => $c->alunno->user_id), 'Lavoro restituito - '.$e->corso->nome, $e->titolo, route('corsi.elementi.show', $e));
    }

    /** Restituisce insieme tutti i lavori già valutati. */
    public function restituisci(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->gestisce($request->user()));
        $pronte = $elemento->consegne()->with('alunno')->where('stato', '!=', 'restituita')->get()->filter(fn ($c) => $c->valutata());
        if ($pronte->isEmpty()) {
            return back()->withErrors('Non ci sono lavori valutati da restituire.');
        }
        $pronte->each->update(['stato' => 'restituita', 'restituita_il' => now(), 'rifare' => false]);
        $this->avvisaRestituzione($elemento, $pronte);

        return $this->fatto($pronte->count() === 1 ? 'Un lavoro restituito.' : $pronte->count().' lavori restituiti.');
    }

    public function altroTentativo(Request $request, Elemento $elemento, Alunno $alunno)
    {
        $this->consenti($elemento->corso->gestisce($request->user()) && $elemento->tipo === 'quiz' && $elemento->alunni()->contains('id', $alunno->id));
        if (! $elemento->aperto()) {
            return back()->withErrors('Il quiz è chiuso: prima sposta la scadenza.');
        }
        $c = Consegna::firstOrCreate(['elemento_id' => $elemento->id, 'alunno_id' => $alunno->id]);
        $c->fill(['tentativi_extra' => $c->tentativi_extra + 1] + ($c->stato === 'restituita' ? ['stato' => 'consegnata'] : []))->save();
        $this->servizio->avvisa([$alunno->user_id], 'Nuovo tentativo - '.$elemento->corso->nome, $elemento->titolo.': puoi svolgere di nuovo il quiz.', route('corsi.elementi.show', $elemento));

        return $this->fatto('Tentativo in più concesso a '.$alunno->nome.'.');
    }

    /**
     * Riporta nel registro i voti dei lavori restituiti. Date, periodi, scrutini chiusi e termini di modifica
     * li controlla la stessa parte del registro che gestisce la griglia dei voti.
     */
    public function registro(Request $request, Elemento $elemento, Voti $voti)
    {
        $u = $request->user();
        $corso = $elemento->corso;
        $cattedra = $corso->gestisce($u) ? $corso->cattedraVoti($u) : null;
        $this->consenti($cattedra !== null && $elemento->valutabile());
        $dati = $request->validate(['tipo' => 'required|string', 'data' => 'required|date', 'peso' => 'required|integer', 'descrizione' => 'nullable|string|max:255']);
        $consegne = $elemento->consegne()->with(['votoRegistro.classe', 'votoRegistro.alunno', 'alunno'])->where('stato', 'restituita')->whereNotNull('voto')->get();
        $commento = fn ($c) => $request->boolean('commento') && filled($c->giudizio) ? Str::limit($c->giudizio, 990) : null;
        $nuovi = $consegne->whereNull('voto_id')->whereIn('alunno_id', $cattedra->alunniIl($dati['data'])->pluck('id'))->keyBy('alunno_id');
        $rifiutati = [];
        $aggiornati = 0;
        DB::transaction(function () use ($voti, $u, $cattedra, $dati, $nuovi, $commento, $elemento) {
            if ($nuovi->isEmpty()) {
                return;
            }
            $creati = $voti->registra($u, $cattedra, ['descrizione' => filled($dati['descrizione'] ?? null) ? $dati['descrizione'] : $elemento->titolo, 'voti' => $nuovi->map->voto->all(), 'commenti' => $nuovi->map($commento)->all()] + $dati);
            $creati->each(fn ($v) => $nuovi[$v->alunno_id]->update(['voto_id' => $v->id]));
        });
        foreach ($consegne->filter(fn ($c) => $c->votoDiverso()) as $c) {
            $v = $c->votoRegistro;
            try {
                $voti->correggi($request, $v, ['voto' => $c->voto, 'data' => $v->data->format('Y-m-d'), 'recuperato' => $v->recuperato, 'commento' => $commento($c) ?? $v->commento] + $v->only(['tipo', 'peso', 'descrizione', 'nota_interna']));
                $aggiornati++;
            } catch (ValidationException $e) {
                $rifiutati[] = $c->alunno->nominativo.': '.$e->getMessage();
            }
        }
        if ($rifiutati) {
            return back()->withErrors($rifiutati);
        }

        return $nuovi->isEmpty() && ! $aggiornati ? back()->withErrors('Non ci sono voti nuovi da riportare: prima restituisci i lavori con un voto.')
            : $this->fatto(implode(' ', array_filter([$nuovi->isEmpty() ? '' : ($nuovi->count() === 1 ? 'Un voto riportato' : $nuovi->count().' voti riportati').' nel registro.', $aggiornati ? ($aggiornati === 1 ? 'Un voto aggiornato.' : "$aggiornati voti aggiornati.") : ''])));
    }

    /** Tutte le consegne in un archivio, una cartella per studente. */
    public function zip(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->insegna($request->user()) && $elemento->tipo === 'compito');
        $consegne = $elemento->consegne()->with(['alunno', 'allegati'])->get()->filter(fn ($c) => $c->leggibile());
        if ($consegne->isEmpty()) {
            return back()->withErrors('Nessuno ha ancora consegnato.');
        }
        $pulito = fn (string $n) => trim(mb_substr(preg_replace(['/[^\pL\pN ._-]+/u', '/\.{2,}/'], '_', $n), 0, 100), ' .') ?: 'file';
        $file = tempnam(sys_get_temp_dir(), 'consegne');
        $zip = new ZipArchive;
        abort_unless($zip->open($file, ZipArchive::OVERWRITE) === true, 500, 'Archivio non creato.');
        $cartelle = [];
        foreach ($consegne as $c) {
            $nome = $pulito($c->alunno->nominativo);
            // Due omonimi hanno cartelle diverse.
            $cartella = isset($cartelle[$nome]) ? "$nome $c->alunno_id" : $nome;
            $cartelle[$nome] = true;
            if ($c->testo !== null) {
                $zip->addFromString("$cartella/Testo.html", '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>'.e($c->alunno->nominativo).'</title></head><body>'.$c->testo.'</body></html>');
            }
            foreach ($c->allegati->values() as $i => $a) {
                if (Storage::exists($a->percorso)) {
                    $zip->addFile(Storage::path($a->percorso), "$cartella/".($i + 1).' '.$pulito($a->nome));
                }
            }
        }
        $zip->close();

        return response()->download($file, $pulito($elemento->titolo).'.zip')->deleteFileAfterSend();
    }
}
