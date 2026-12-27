<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\FormazioneLavoro;
use App\Models\Fsl\Percorso;
use App\Services\ScuolaLavoro;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Formazione scuola-lavoro (ex PCTO): ore della classe, situazione dello studente e presenze nei percorsi. */
class Formazione extends Azione
{
    /** Ore al giorno accettate presso una struttura. */
    private const MASSIMO = 8;

    public const MESSAGGI = ['al.before_or_equal' => 'Si registrano solo attività già concluse: la data di fine non può essere futura.', 'alunni.required' => 'Scegli almeno uno studente.', 'dal.after' => 'Controlla la data di inizio.'];

    public function __construct(private ScuolaLavoro $fsl) {}

    public static function regole(): array
    {
        return ['tipo' => ['required', Rule::in(array_keys(FormazioneLavoro::TIPI))], 'titolo' => 'required|string|max:160', 'ente' => 'nullable|string|max:160', 'dal' => 'required|date|after:2015-08-31', 'al' => 'required|date|after_or_equal:dal|before_or_equal:today',
            'ore' => ['required', 'numeric', 'between:0.25,500'], 'note' => 'nullable|string|max:200'];
    }

    public static function esito(array $e): string
    {
        return ($e['create'] === 1 ? 'Ore registrate per uno studente.' : "Ore registrate per {$e['create']} studenti.")
            .($e['saltate'] ? " {$e['saltate']} avevano già questa attività e non sono cambiati." : '')
            .($e['fuori'] ? ' Le ore svolte prima del triennio restano visibili ma non contano nel monte ore.' : '');
    }

    /** Riepilogo delle classi seguite. */
    public function classi(Request $request): Collection
    {
        return $this->fsl->sintesi($request->user()->classiFsl());
    }

    /** Situazione di ogni studente della classe. */
    public function classe(Request $request, Classe $classe): Collection
    {
        $this->consenti($request->user()->gestisceFslClasse($classe));
        $classe->load(['indirizzoStudio', 'annoScolastico']);
        abort_unless($this->fsl->nelTriennio($classe), 404, 'La formazione scuola-lavoro riguarda gli ultimi tre anni.');

        return $this->fsl->quadro(collect([$classe]))->first() ?? collect();
    }

    /** @return array{alunno: Alunno, situazione: ?array, percorsi: Collection} */
    public function studente(Request $request, Alunno $alunno): array
    {
        $this->consenti($request->user()->vedeFsl($alunno));
        $alunno->load(['iscrizioneCorrente.classe.indirizzoStudio', 'iscrizioneCorrente.gruppo.indirizzoStudio', 'formazioneLavoro' => fn ($q) => $q->orderByDesc('dal')]);

        return ['alunno' => $alunno, 'situazione' => $this->fsl->alunno($alunno), 'percorsi' => $alunno->percorsiFsl()->with(['convenzione.struttura', 'tutor', 'documenti', 'giornate'])->get()];
    }

    /** Le stesse ore per più studenti della classe. */
    public function oreClasse(Request $request, Classe $classe): Esito
    {
        $this->consenti($request->user()->gestisceFslClasse($classe));
        $dati = $request->validate(self::regole() + ['alunni' => 'required|array', 'alunni.*' => 'integer'], self::MESSAGGI);
        $ids = $classe->alunniIl()->pluck('id')->intersect($dati['alunni']);
        if ($ids->count() !== count(array_unique($dati['alunni']))) {
            $this->rifiuta('Uno degli studenti scelti non è in questa classe.');
        }

        return $this->fatto(self::esito($this->fsl->aggiungi($ids, array_diff_key($dati, ['alunni' => 1]), $request->user())));
    }

    /** Lo studente propone le proprie giornate; quelle scritte da tutor e referenti sono già convalidate. */
    public function giornata(Request $request, Percorso $percorso): Esito
    {
        $u = $request->user();
        $gestisce = $percorso->gestisce($u);
        $this->consenti($gestisce || $u->alunno?->id === $percorso->alunno_id);
        abort_if($percorso->chiuso_il, 422, 'Il percorso è concluso.');
        $dati = $request->validate([
            'data' => ['required', 'date', 'after_or_equal:'.$percorso->dal->format('Y-m-d'), 'before_or_equal:'.min(today(), $percorso->al)->format('Y-m-d')], 'dalle' => 'required|date_format:H:i', 'alle' => 'required|date_format:H:i|after:dalle', 'pausa' => 'nullable|integer|between:0,240', 'attivita' => 'nullable|string|max:300',
        ], ['data.after_or_equal' => 'Il percorso inizia il '.$percorso->dal->format('d/m/Y').'.', 'data.before_or_equal' => 'La data non può essere futura né successiva alla fine del percorso.', 'alle.after' => 'L\'ora di uscita deve seguire quella di entrata.']);
        if (! $percorso->firmata) {
            $this->rifiuta('Prima delle presenze serve il patto formativo firmato.');
        }
        $minuti = (int) Carbon::parse($dati['dalle'])->diffInMinutes(Carbon::parse($dati['alle'])) - (int) ($dati['pausa'] ?? 0);
        $giorno = $percorso->giornate()->where('data', Carbon::parse($dati['data'])->format('Y-m-d'))->get();
        $errore = match (true) {
            $minuti < 15 => 'La pausa è più lunga della presenza.',
            $giorno->contains(fn ($g) => $dati['dalle'] < $g->alle && $dati['alle'] > $g->dalle) => 'In questo orario c\'è già una presenza.',
            $giorno->sum('minuti') + $minuti > self::MASSIMO * 60 => 'Si registrano al massimo '.self::MASSIMO.' ore al giorno.',
            default => null,
        };
        if ($errore) {
            $this->rifiuta($errore);
        }
        $g = $percorso->giornate()->create(array_diff_key($dati, ['pausa' => 1]) + ['minuti' => $minuti, 'autore_id' => $u->id]);
        if ($gestisce) {
            $this->fsl->convalida($percorso, $u, $g);
        }

        return $this->fatto($gestisce ? 'Presenza registrata.' : 'Presenza inviata: conta dopo la convalida del tutor.');
    }

    public function convalida(Request $request, Percorso $percorso): Esito
    {
        $this->consenti($percorso->gestisce($request->user()));
        abort_if($percorso->chiuso_il, 422, 'Il percorso è concluso.');
        $solo = $request->integer('giornata') ? $percorso->giornate()->findOrFail($request->integer('giornata')) : null;
        $n = $this->fsl->convalida($percorso, $request->user(), $solo);

        return $this->fatto($n === 1 ? 'Una presenza convalidata.' : "$n presenze convalidate.");
    }
}
