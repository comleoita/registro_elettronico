<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Cattedra;
use App\Models\Lezione;
use App\Models\Modulo;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Richiesta;
use App\Models\SupplenzaOraria;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Percorso di una richiesta: preavviso, approvazioni necessarie, esito, avvisi e protocollo. */
class IterRichieste
{
    public function __construct(private Notifiche $notifiche, private DestinatariCircolare $destinatari) {}

    /** Motivo per cui la richiesta arriva troppo tardi, oppure null. */
    public function tardi(Richiesta $r, Modulo $m): ?string
    {
        $regole = $m->regoleOrario();
        if (! $m->orario() || ! $regole['preavviso']) {
            return null;
        }
        $n = $regole['preavviso'];
        if ($regole['unita'] === 'giorni') {
            return $r->dal->lt(today()->addDays($n)) ? 'La richiesta va inviata almeno '.($n === 1 ? 'il giorno prima' : "$n giorni prima").'.' : null;
        }
        $o = ($r->classe?->ore() ?? OraLezione::get())->firstWhere('numero', $r->ora);
        $momento = Carbon::parse($r->dal->format('Y-m-d').' '.substr((string) ($r->verso === 'uscita' ? $o?->fine : $o?->inizio) ?: '00:00', 0, 5));

        return $momento->lt(now()->addHours($n)) ? 'La richiesta va inviata almeno '.($n === 1 ? 'un\'ora prima' : "$n ore prima").'.' : null;
    }

    /** Segna chi deve approvare. */
    public function avvia(Richiesta $r): void
    {
        $regole = $r->regole;
        if (! $r->orario() || ! $regole) {
            return;
        }
        $docenti = $this->docenti($r);
        $docenti->each(fn ($id) => $r->approvazioni()->create(['user_id' => $id]));
        // Senza docenti da interpellare (per esempio manca il coordinatore) decide l'ufficio.
        if ($regole['ufficio'] || ($regole['docenti'] !== 'nessuno' && $docenti->isEmpty())) {
            $r->approvazioni()->create(['user_id' => null]);
        }
    }

    /** @return Collection<int, int> utenze dei docenti che devono approvare */
    private function docenti(Richiesta $r): Collection
    {
        $ids = match ($r->regole['docenti']) {
            'coordinatore' => collect([$r->classe?->coordinatore?->user_id]),
            'consiglio' => $this->destinatari->utenti(collect([(object) ['gruppo' => 'classe_docenti', 'riferimento_id' => $r->classe_id]])),
            'ore' => $this->docentiDelleOre($r),
            default => collect(),
        };

        return User::whereIn('id', $ids->filter()->unique())->where('attivo', true)->pluck('id');
    }

    /** Docenti delle ore che lo studente perde: chi ha firmato, altrimenti chi fa supplenza, altrimenti chi è in orario. */
    private function docentiDelleOre(Richiesta $r): Collection
    {
        $permanente = $r->codice === 'deroga';
        $giorni = $permanente ? ($r->giorni ?: array_keys(config('registro.giorni'))) : [$r->dal->dayOfWeekIso];
        $g = $r->dal->format('Y-m-d');
        $perse = fn ($q) => $q->where('ora', $r->verso === 'uscita' ? '>' : '<', $r->ora);
        $gruppo = $r->alunno?->iscrizioneCorrente?->gruppo_id;
        $previste = OrarioLezione::with(['cattedra.sostituzioni' => fn ($q) => $q->valideIl($r->dal)])->whereIn('giorno', $giorni)->tap($perse)
            ->whereIn('cattedra_id', Cattedra::valideIl($r->dal)->senzaSostegno()->where('classe_id', $r->classe_id)->where(fn ($q) => $q->whereNull('gruppo_id')->when($gruppo, fn ($w) => $w->orWhere('gruppo_id', $gruppo)))->select('id'))->get()
            ->groupBy('ora')->map(fn ($l) => $l->map(fn ($x) => $x->cattedra->sostituzioni->first()?->supplente_id ?? $x->cattedra->docente_id));
        if (! $permanente) {
            $dove = ['classe_id' => $r->classe_id, 'data' => $g];
            $supplenze = SupplenzaOraria::with('cattedra')->where($dove)->tap($perse)->get();
            foreach ($supplenze as $s) {
                // Cambia solo il docente sostituito: un eventuale compresente resta.
                $previste[$s->ora] = ($previste[$s->ora] ?? collect())->reject(fn ($d) => $d === $s->docente_assente_id)->push($s->supplente_id);
            }
            foreach (Lezione::where($dove)->tap($perse)->get()->groupBy('ora') as $ora => $l) {
                $previste[$ora] = $l->pluck('docente_id');
            }
        }

        return DB::table('docenti')->whereIn('id', $previste->flatten()->filter()->unique())->pluck('user_id');
    }

    /** Cambia una supplenza o arriva una firma: l'approvazione passa a chi è davvero in classe. */
    public function riallinea(int $classe, mixed $data): void
    {
        $g = Carbon::parse($data)->format('Y-m-d');
        $attesa = Richiesta::whereIn('codice', ['uscita', 'entrata'])->where(['stato' => 'inviata', 'classe_id' => $classe, 'dal' => $g])->get()->filter(fn ($r) => ($r->regole['docenti'] ?? null) === 'ore');
        foreach ($attesa as $r) {
            $docenti = $this->docenti($r);
            if ($docenti->isEmpty()) {
                continue;
            }
            $r->approvazioni()->whereNotNull('user_id')->whereNull('esito')->whereNotIn('user_id', $docenti)->delete();
            $nuovi = $docenti->diff($r->approvazioni()->pluck('user_id'));
            $nuovi->each(fn ($id) => $r->approvazioni()->create(['user_id' => $id]));
            $nuovi->isNotEmpty() && $this->notifiche->invia(User::whereIn('id', $nuovi)->get(), 'richiesta', $r->titolo.' da approvare', trim($r->alunno?->nominativo.' '.$r->classe?->nome), route('moduli.richieste.show', $r));
            if (! $r->approvazioni()->whereNull('esito')->exists()) {
                $this->applica($r, 'accolta', null, null);
            }
        }
    }

    /** Chi va avvisato di una nuova richiesta con approvazioni. */
    public function approvatori(Richiesta $r): Collection
    {
        $righe = $r->approvazioni()->get();

        return User::where('attivo', true)->where(fn ($q) => $q->whereIn('id', $righe->pluck('user_id')->filter())
            ->when($righe->contains('user_id', null), fn ($w) => $w->orWhereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])))->get();
    }

    /**
     * Registra la decisione di chi deve approvare. Basta un rifiuto per respingere; si accoglie quando hanno approvato tutti.
     *
     * @param  bool  $perTutti  la dirigenza decide senza attendere gli altri
     * @return string stato della richiesta dopo la decisione
     */
    public function decidi(Richiesta $r, string $esito, ?string $nota, User $u, bool $perTutti = false): string
    {
        $finale = DB::transaction(function () use ($r, $esito, $nota, $u, $perTutti) {
            $r = Richiesta::whereKey($r->id)->lockForUpdate()->first();
            abort_unless($r->stato === 'inviata', 422, 'La richiesta è già stata decisa.');
            $sue = $r->approvazioni()->get()->filter->spettaA($u);
            abort_if($sue->isEmpty() && ! ($perTutti && $u->dirigenza()), 422, 'La tua approvazione non è richiesta.');
            $sue->each->update(['esito' => $esito, 'nota' => $nota, 'decisa_da' => $u->id, 'decisa_il' => now()]);

            return $esito === 'respinta' ? 'respinta' : ($perTutti || ! $r->approvazioni()->whereNull('esito')->exists() ? 'accolta' : 'inviata');
        });
        if ($finale !== 'inviata') {
            $this->applica($r->refresh(), $finale, $nota, $u);
        }

        return $finale;
    }

    /** Esito definitivo, con avvisi e protocollo. */
    public function applica(Richiesta $r, string $stato, ?string $nota, ?User $u): void
    {
        DB::transaction(fn () => $r->segna($stato, $nota, $u));
        $this->notifiche->invia([$r->autore], 'richiesta', "{$r->titolo}: ".mb_strtolower(Richiesta::STATI[$stato]), $r->alunno?->nominativo ?? '', route('moduli.richieste.show', $r));
        $this->avvisaCollega($r, $stato === 'accolta' ? 'scambia l\'ora con te: richiesta accolta' : 'non scambia più l\'ora con te: richiesta respinta');
        if ($r->codice !== Modulo::EVACUAZIONE) {
            $this->protocolla($r, true);
        }
    }

    public function avvisaCollega(Richiesta $r, string $testo): void
    {
        if ($utente = $r->collega?->user) {
            $this->notifiche->invia([$utente], 'richiesta', $r->titolo, "{$r->autore->nominativo} $testo, {$r->periodo}", route('moduli.richieste.show', $r));
        }
    }

    /** Per entrate e uscite decide il dirigente; quelle permanenti si protocollano sempre. */
    public function protocolla(Richiesta $r, bool $esito = false): void
    {
        $modo = $r->orario() && $r->regole ? ($r->regole['protocolla'] ? 'automatico' : 'no') : null;
        app(Protocollo::class)->evento(DocumentiProtocollo::tipoRichiesta($r, $esito), $r->fresh(), modo: $modo);
    }
}
