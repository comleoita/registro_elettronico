<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Incarico;
use App\Models\Iscrizione as IscrizioneClasse;
use App\Models\Mensa\Dieta;
use App\Models\Mensa\Disdetta;
use App\Models\Mensa\Iscrizione;
use App\Models\Mensa\Pasto;
use App\Models\Mensa\Piatto;
use App\Models\Mensa\Turno;
use App\Models\PeriodoEstero;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Regole della mensa: chi è atteso a pasto, ora limite, conteggi per la cucina e per il mese. */
class Mensa
{
    public const EVENTO = 'mensa';

    public function oraLimite(): string
    {
        return impostazione('mensa_ora_limite', '10:00');
    }

    /** Vero se per quel giorno si possono ancora fare disdette e conferme ordinarie. */
    public function aperto(Carbon $giorno): bool
    {
        return $giorno->isAfter(today()->endOfDay()) || ($giorno->isSameDay(today()) && now()->format('H:i') < $this->oraLimite());
    }

    /** Vero se in quel giorno la scuola è aperta. */
    public function giornoDiScuola(Carbon $giorno): bool
    {
        $anno = anno_corrente();
        $g = $giorno->format('Y-m-d');

        return $anno && ! $giorno->isSunday() && $g >= $anno->inizio->format('Y-m-d') && $g <= $anno->fine->format('Y-m-d') && ! Chiusura::sospesa($giorno);
    }

    /** I prossimi giorni in cui l'alunno è atteso. @return list<Carbon> */
    public function prossimiGiorni(Iscrizione $i, int $quanti = 10): array
    {
        $anno = anno_corrente();
        $chiusure = Chiusura::where('al', '>=', today()->format('Y-m-d'))->get();
        $giorni = [];
        for ($g = today()->max($i->dal)->copy(); count($giorni) < $quanti && $anno && $g <= $anno->fine; $g->addDay()) {
            if ($i->vale($g) && ! $g->isSunday() && ! $chiusure->contains(fn ($c) => $c->dal <= $g && $c->al >= $g)) {
                $giorni[] = $g->copy();
            }
        }

        return $giorni;
    }

    /** Ora del pasto di ogni classe: quella del turno o quella generale. @return array<int, Turno> */
    public function turni(): array
    {
        $turni = [];
        foreach (Turno::with('classi')->get() as $t) {
            foreach ($t->classi as $c) {
                $turni[$c->id] = $t;
            }
        }

        return $turni;
    }

    public function oraPasto(?Turno $turno): string
    {
        return $turno?->ora ?? impostazione('mensa_ora_pasto', '12:30');
    }

    /**
     * Chi è iscritto in quel giorno, classe per classe, e perché eventualmente non mangia.
     * Con il registro acceso si tolgono gli assenti, chi è in gita, chi esce prima del pasto e chi entra dopo.
     *
     * @param  Collection<int, Classe>  $classi
     * @return Collection<int, Collection<int, object{alunno: Alunno, iscrizione: Iscrizione, motivo: ?string}>> per classe_id
     */
    public function attesi(Collection $classi, Carbon $giorno): Collection
    {
        if (! $this->giornoDiScuola($giorno)) {
            return collect();
        }
        $g = $giorno->format('Y-m-d');
        $inClasse = IscrizioneClasse::whereIn('classe_id', $classi->pluck('id'))->where('dal', '<=', $g)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $g))->pluck('classe_id', 'alunno_id');
        $iscritti = Iscrizione::nelGiorno($giorno)->with('alunno')->get()->filter(fn ($i) => $i->vale($giorno) && isset($inClasse[$i->alunno_id]));
        $ids = $iscritti->pluck('alunno_id')->all();
        $disdette = Disdetta::where('data', $g)->whereIn('alunno_id', $ids)->pluck('alunno_id')->flip();
        $registro = modulo('registro');
        $eventi = $registro ? EventoPresenza::where('data', $g)->whereIn('alunno_id', $ids)->get()->groupBy('alunno_id') : collect();
        $estero = PeriodoEstero::nelGiorno($ids, $giorno);
        $turni = $this->turni();
        $ore = [];
        foreach ($classi as $c) {
            // Numero delle ore di lezione che cominciano prima del pasto.
            $pasto = $this->oraPasto($turni[$c->id] ?? null);
            $ore[$c->id] = $registro ? $c->ore()->filter(fn ($o) => substr($o->inizio, 0, 5) < $pasto)->count() : 0;
        }

        return $iscritti->sortBy(fn ($i) => $i->alunno->nominativo)->groupBy(fn ($i) => $inClasse[$i->alunno_id])->map(fn ($righe, $classe) => $righe->map(function ($i) use ($disdette, $eventi, $estero, $ore, $classe) {
            $suoi = $eventi[$i->alunno_id] ?? collect();
            $prima = $ore[$classe];
            $motivo = match (true) {
                isset($disdette[$i->alunno_id]) => 'pasto disdetto',
                $estero->has($i->alunno_id) => 'all\'estero',
                $suoi->contains('tipo', 'assenza') => 'assente',
                $suoi->contains('tipo', 'gita') => 'in gita',
                $suoi->contains(fn ($e) => $e->tipo === 'uscita' && (int) $e->ora <= $prima) => 'esce prima del pasto',
                $suoi->contains(fn ($e) => $e->tipo === 'ritardo' && (int) $e->ora > $prima + 1) => 'entra dopo il pasto',
                default => null,
            };

            return (object) ['alunno' => $i->alunno, 'iscrizione' => $i, 'motivo' => $motivo];
        })->values());
    }

    /**
     * Un riga per classe: pasti da preparare, pasti da casa, adulti e diete. Vale la conferma, se c'è; altrimenti la previsione.
     *
     * @return Collection<int, object>
     */
    public function foglio(Carbon $giorno): Collection
    {
        $classi = Classe::correnti()->get();
        $attesi = $this->attesi($classi, $giorno);
        $pasti = Pasto::with('alunno')->where('data', $giorno->format('Y-m-d'))->get()->groupBy('classe_id');
        $ids = $attesi->flatten(1)->pluck('alunno.id')->merge($pasti->flatten(1)->pluck('alunno_id'))->filter()->unique();
        $diete = Dieta::approvate()->whereIn('alunno_id', $ids)->get()->groupBy('alunno_id');
        $turni = $this->turni();

        return $classi->map(function (Classe $c) use ($attesi, $pasti, $diete, $turni) {
            $confermati = $pasti[$c->id] ?? collect();
            $alunni = $confermati->whereNotNull('alunno_id');
            $confermata = $alunni->isNotEmpty();
            $mangiano = $confermata ? $alunni->where('presente', true)->map(fn ($p) => [$p->alunno, $p->da_casa])
                : ($attesi[$c->id] ?? collect())->whereNull('motivo')->map(fn ($r) => [$r->alunno, $r->iscrizione->da_casa]);
            $mensa = $mangiano->filter(fn ($r) => ! $r[1]);
            // Le diete sanitarie indicano a chi va il piatto (nome e iniziale del cognome); le altre si contano soltanto.
            $sanitarie = [];
            $altre = [];
            foreach ($mensa as [$a]) {
                foreach ($diete[$a->id] ?? [] as $d) {
                    if ($d->tipo === 'sanitaria') {
                        $sanitarie[] = ['chi' => $a->nome.' '.mb_substr($a->cognome, 0, 1).'.', 'indicazione' => $d->indicazione];
                    } else {
                        $altre[] = $d->indicazione;
                    }
                }
            }

            return (object) [
                'classe' => $c, 'turno' => $turni[$c->id] ?? null, 'confermata' => $confermata, 'pasti' => $mensa->count(), 'da_casa' => $mangiano->count() - $mensa->count(),
                'adulti' => $confermati->whereNotNull('user_id')->where('presente', true)->count(), 'sanitarie' => $sanitarie, 'altre' => array_count_values($altre),
            ];
        })->filter(fn ($r) => $r->pasti + $r->da_casa + $r->adulti > 0)->sortBy(fn ($r) => [$r->classe->sede ?? '', $this->oraPasto($r->turno), $r->classe->nome])->values();
    }

    /** Settimana della rotazione (da 1) in cui cade il giorno. */
    public function settimana(Carbon $giorno): int
    {
        $da = impostazione('mensa_rotazione_dal') ?: anno_corrente()?->inizio;
        $settimane = $this->settimane();
        $n = intdiv((int) Carbon::parse($da ?? $giorno)->startOfWeek()->diffInDays($giorno->copy()->startOfWeek()), 7);

        return (($n % $settimane) + $settimane) % $settimane + 1;
    }

    public function settimane(): int
    {
        return max(1, min(8, (int) impostazione('mensa_settimane', '4')));
    }

    public function piatto(Carbon $giorno): ?Piatto
    {
        return Piatto::where(['settimana' => $this->settimana($giorno), 'giorno' => $giorno->dayOfWeekIso])->first();
    }

    /** Pasti del mese per alunno, con il prezzo se è impostato. */
    public function conteggi(Carbon $mese): Collection
    {
        $pasti = Pasto::whereNotNull('alunno_id')->where('presente', true)->whereBetween('data', [$mese->copy()->startOfMonth()->format('Y-m-d'), $mese->copy()->endOfMonth()->format('Y-m-d')])->get()->groupBy('alunno_id');
        $iscrizioni = Iscrizione::with(['alunno.iscrizioneCorrente.classe', 'fascia'])->where('anno_scolastico_id', anno_corrente()?->id)->get();
        $base = impostazione('mensa_prezzo');

        return $iscrizioni->filter(fn ($i) => isset($pasti[$i->alunno_id]))->map(function ($i) use ($pasti, $base) {
            $n = $pasti[$i->alunno_id]->where('da_casa', false)->count();
            $prezzo = $i->fascia?->prezzo ?? (is_numeric($base) ? (float) $base : null);

            return (object) ['alunno' => $i->alunno, 'classe' => $i->alunno->classe, 'pasti' => $n, 'da_casa' => $pasti[$i->alunno_id]->where('da_casa', true)->count(),
                'fascia' => $i->fascia?->nome, 'prezzo' => $prezzo, 'totale' => $prezzo === null ? null : round($n * $prezzo, 2)];
        })->sortBy(fn ($r) => [$r->classe?->nome, $r->alunno->nominativo])->values();
    }

    /** Chi riceve le richieste: gli incaricati, o dirigenza e segreteria se non ce ne sono. @return Collection<int, int> */
    public function gestori(): Collection
    {
        $incaricati = Incarico::attivi()->where('tipo', 'mensa')->pluck('user_id');

        return $incaricati->isNotEmpty() ? $incaricati : User::where('attivo', true)->whereIn('ruolo', ['dirigente', 'vicedirigente', 'segreteria', 'dsga'])->pluck('id');
    }
}
