<?php

namespace App\Services\Sidi;

use App\Models\Cattedra;
use App\Models\CertificazioneCompetenze;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Iscrizione;
use App\Models\ScrutinioEsito;
use App\Services\CreditiTriennio;
use App\Services\ScuolaLavoro;
use App\Support\Valutazione;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Tabelle da tenere accanto al portale quando i dati si scrivono a mano, con il codice SIDI di ogni studente e le parole usate dal Ministero. */
class Prospetti
{
    /** Codice => [nome, descrizione, modulo che serve, serve una classe sola, serve il mese]. */
    public const TUTTI = [
        'studenti' => ['Studenti e classi', 'Chi frequenta, da quando e in quale indirizzo; chi è uscito e perché.', null, false, false],
        'genitori' => ['Genitori e studenti', 'Codice fiscale e recapiti dei genitori per ogni studente.', null, false, false],
        'docenti' => ['Docenti e classi', 'Codice fiscale, email, classi e materie dei docenti in servizio.', null, false, false],
        'assenze' => ['Assenze del mese', 'Giorni di assenza, ritardi e uscite anticipate di ogni studente.', 'registro', false, true],
        'voti' => ['Voti dello scrutinio finale', 'Tabellone di una classe con i voti e le ore di assenza.', 'registro', true, false],
        'esiti' => ['Esiti finali', 'Esito, validità dell\'anno e integrazione di settembre.', 'registro', false, false],
        'crediti' => ['Crediti scolastici', 'Crediti del triennio, anno per anno, con il totale.', 'registro', false, false],
        'competenze' => ['Competenze', 'Livelli certificati di una classe.', 'registro', true, false],
        'lavoro' => ['Ore di scuola-lavoro', 'Ore svolte quest\'anno, presso strutture e a scuola.', 'fsl', false, false],
    ];

    public static function disponibili(): array
    {
        return array_filter(self::TUTTI, fn ($p) => $p[2] === null || modulo($p[2]));
    }

    /**
     * @param  Collection<int, Classe>  $classi
     * @return array{0: string, 1: list<string>, 2: iterable<array>} titolo, colonne e righe
     */
    public function crea(string $quale, Collection $classi, ?Carbon $mese = null): array
    {
        $titolo = 'SIDI: '.self::TUTTI[$quale][0].($classi->count() === 1 ? ' '.$classi->first()->nome : '').($quale === 'assenze' ? ' '.$mese->translatedFormat('F Y') : '');

        return [$titolo, ...$this->$quale($classi, $mese)];
    }

    /** @return Collection<int, Iscrizione> chi frequenta oggi, in ordine di classe */
    private function presenti(Collection $classi): Collection
    {
        return $this->iscrizioni($classi)->filter(fn ($i) => $i->al === null || $i->al->gte(today()));
    }

    private function iscrizioni(Collection $classi): Collection
    {
        $posto = $classi->pluck('id')->flip();

        return Iscrizione::with(['alunno', 'gruppo.indirizzoStudio'])->whereIn('classe_id', $classi->pluck('id'))->orderBy('dal')->get()->keyBy(fn ($i) => $i->classe_id.'-'.$i->alunno_id)
            ->each(fn ($i) => $i->setRelation('classe', $classi->firstWhere('id', $i->classe_id)))
            ->sortBy(fn ($i) => sprintf('%05d', $posto[$i->classe_id]).Str::ascii($i->alunno->nominativo))->values();
    }

    private function testa(Iscrizione $i): array
    {
        return [$i->classe->nome, $i->alunno->codice_sidi, $i->alunno->nominativo];
    }

    private function studenti(Collection $classi): array
    {
        return [['Classe', 'Codice SIDI', 'Studente', 'Codice fiscale', 'Nascita', 'Indirizzo di studio', 'Dal', 'Al', 'Motivo'], $this->iscrizioni($classi)->map(fn ($i) => [...$this->testa($i), $i->alunno->codice_fiscale,
            $i->alunno->data_nascita?->format('d/m/Y'), $i->gruppo?->indirizzoStudio?->nome ?? $i->classe->indirizzoStudio?->nome, $i->dal->format('d/m/Y'), $i->al?->format('d/m/Y'), $i->al ? $i->motivo_uscita : ''])];
    }

    private function genitori(Collection $classi): array
    {
        $iscrizioni = $this->presenti($classi);
        $iscrizioni->pluck('alunno')->pipe(fn ($a) => (new \Illuminate\Database\Eloquent\Collection($a->all()))->load('genitori'));

        return [['Classe', 'Codice SIDI', 'Studente', 'CF studente', 'Genitore', 'CF genitore', 'Email', 'Telefono'], $iscrizioni->flatMap(fn ($i) => $i->alunno->genitori->map(fn ($g) => [...$this->testa($i),
            $i->alunno->codice_fiscale, "$g->cognome $g->nome", $g->codice_fiscale, $g->email, $g->cellulare ?: $g->telefono]))];
    }

    private function docenti(Collection $classi): array
    {
        return [['Docente', 'Codice fiscale', 'Email', 'Classe', 'Sede', 'Materie'], Cattedra::with(['docente.user', 'materia'])->valideIl()->whereIn('classe_id', $classi->pluck('id'))->get()->groupBy(fn ($c) => "$c->docente_id-$c->classe_id")
            ->map(function ($g) use ($classi) {
                [$d, $c] = [$g[0]->docente, $classi->firstWhere('id', $g[0]->classe_id)];

                return [$d->nominativo, $d->codice_fiscale, $d->user?->email ?? $d->email, $c->nome, $c->sede, $g->pluck('materia.nome')->unique()->implode(', ')];
            })->sortBy(fn ($r) => Str::ascii($r[0]))->values()];
    }

    private function assenze(Collection $classi, Carbon $mese): array
    {
        $iscrizioni = $this->iscrizioni($classi)->filter(fn ($i) => $i->dal->lte($mese->copy()->endOfMonth()) && ($i->al === null || $i->al->gte($mese)));
        // Con la classe di quel giorno: chi si è spostato compare una volta per classe, con i suoi giorni.
        $eventi = EventoPresenza::whereIn('classe_id', $classi->pluck('id'))->whereIn('tipo', ['assenza', 'ritardo', 'uscita'])->whereBetween('data', [$mese->format('Y-m-d'), $mese->copy()->endOfMonth()->format('Y-m-d')])
            ->selectRaw('classe_id, alunno_id, tipo, count(distinct data) as n')->groupBy('classe_id', 'alunno_id', 'tipo')->get()->groupBy(fn ($e) => $e->classe_id.'-'.$e->alunno_id)->map->pluck('n', 'tipo');

        return [['Classe', 'Codice SIDI', 'Studente', 'Giorni di assenza', 'Ritardi', 'Uscite anticipate'], $iscrizioni->map(function ($i) use ($eventi) {
            $e = $eventi[$i->classe_id.'-'.$i->alunno_id] ?? [];

            return [...$this->testa($i), $e['assenza'] ?? 0, $e['ritardo'] ?? 0, $e['uscita'] ?? 0];
        })];
    }

    private function voti(Collection $classi): array
    {
        $c = $classi->first();
        $s = Scrutini::finale($c);
        if (! $s) {
            return [['Codice SIDI', 'Studente'], []];
        }
        $materie = $s->materie();
        $voti = $s->voti->groupBy('alunno_id');
        $esiti = $s->esiti->keyBy('alunno_id');

        return [['Codice SIDI', 'Studente', ...$materie->map(fn ($m) => $m->sigla ?: $m->nome), 'Comportamento'], $this->scrutinati($classi, [$c->id => $s])->map(function ($i) use ($c, $materie, $voti, $esiti) {
            $sue = $c->materiePer($i->alunno, $materie)->pluck('id');

            return [$i->alunno->codice_sidi, $i->alunno->nominativo, ...$materie->map(function ($m) use ($i, $c, $sue, $voti) {
                $v = ($voti[$i->alunno_id] ?? collect())->firstWhere('materia_id', $m->id);
                $testo = $v?->non_classificato ? 'N.C.' : Valutazione::finale($v?->definitivo, $c->ordine, $m->tipo);

                return $sue->contains($m->id) && $testo !== '' ? $testo.' ('.($v->ore_assenza ?? 0).' h)' : '';
            }), Valutazione::finale($esiti[$i->alunno_id]?->comportamento ?? null, $c->ordine, 'ordinaria')];
        })];
    }

    /** Studenti ancora presenti il giorno dello scrutinio. */
    private function scrutinati(Collection $classi, array $scrutini): Collection
    {
        return $this->iscrizioni($classi)->filter(fn ($i) => isset($scrutini[$i->classe_id]) && ($i->al === null || $i->al->gte($scrutini[$i->classe_id]->data ?? today())))->values();
    }

    private function finali(Collection $classi): array
    {
        return $classi->mapWithKeys(fn ($c) => [$c->id => Scrutini::finale($c)])->filter()->all();
    }

    private function esiti(Collection $classi): array
    {
        $s = $this->finali($classi);

        return [['Classe', 'Codice SIDI', 'Studente', 'Esito', 'Validità dell\'anno', 'Integrazione'], $this->scrutinati($classi, $s)->map(function ($i) use ($s) {
            /** @var ?ScrutinioEsito $e */
            $e = $s[$i->classe_id]->esiti->firstWhere('alunno_id', $i->alunno_id);
            $esito = Scrutini::esito($i->classe, $e);
            $dopo = Scrutini::integrazione($e);

            return [...$this->testa($i), Scrutini::NOMI_ESITI[$esito] ?? config("registro.esiti.{$e?->esito}", ''), $e ? Scrutini::VALIDITA[Scrutini::validita($e)] : '', $dopo ? Scrutini::NOMI_ESITI[$dopo] : ''];
        })];
    }

    private function crediti(Collection $classi): array
    {
        $classi = $classi->filter->haCredito();
        $s = $this->finali($classi);
        $iscritti = $this->presenti($classi)->groupBy('classe_id');

        return [['Classe', 'Codice SIDI', 'Studente', ...array_values(CreditiTriennio::ANNI), 'Totale'], $classi->flatMap(function ($c) use ($s, $iscritti) {
            $gruppo = $iscritti[$c->id] ?? collect();
            $prima = app(CreditiTriennio::class)->precedenti($c, $gruppo->pluck('alunno'));

            return $gruppo->map(function ($i) use ($c, $s, $prima) {
                $anni = array_map(fn ($x) => $x['credito'], $prima[$i->alunno_id] ?? []);
                $ora = ($s[$c->id] ?? null)?->esiti->firstWhere('alunno_id', $i->alunno_id)?->credito;
                if ($ora !== null) {
                    $anni[$c->anno] = $ora;
                }

                return [...$this->testa($i), $anni[3] ?? '', $anni[4] ?? '', $anni[5] ?? '', $anni ? array_sum($anni) : ''];
            });
        })];
    }

    private function competenze(Collection $classi): array
    {
        $c = $classi->first();
        $elenco = CertificazioneCompetenze::whereHas('scrutinio', fn ($q) => $q->where('classe_id', $c->id))->where('da_rilasciare', true)->get()->keyBy('alunno_id');
        $righe = config('competenze.modelli.'.$elenco->first()?->modello.'.righe', []);
        $nomi = [];
        foreach ($righe as $k => $r) {
            if (empty($r['senza_livello'])) {
                $nomi[$k] = $r[0] ?: ucfirst(str_replace('_', ' ', $k));
            }
        }

        return [['Codice SIDI', 'Studente', ...array_values($nomi)], $this->iscrizioni($classi)->filter(fn ($i) => isset($elenco[$i->alunno_id]))->map(function ($i) use ($elenco, $nomi) {
            $x = $elenco[$i->alunno_id];

            return [$i->alunno->codice_sidi, $i->alunno->nominativo, ...array_map(fn ($k) => trim(($x->livelli[$k] ?? '').' '.(! empty($x->lingue[$k]) ? "({$x->lingue[$k]})" : '')), array_keys($nomi))];
        })];
    }

    private function lavoro(Collection $classi): array
    {
        $ore = app(ScuolaLavoro::class)->righe($classi, $classi->first()?->annoScolastico)->groupBy('alunno_id');

        return [['Classe', 'Codice SIDI', 'Studente', 'Ore presso strutture', 'Altre ore', 'Totale'], $this->presenti($classi)->filter(fn ($i) => isset($ore[$i->alunno_id]))->map(function ($i) use ($ore) {
            $fuori = $ore[$i->alunno_id]->where('tipo', 'struttura')->sum('minuti');
            $tutte = $ore[$i->alunno_id]->sum('minuti');

            return [...$this->testa($i), ScuolaLavoro::ore($fuori), ScuolaLavoro::ore($tutte - $fuori), ScuolaLavoro::ore($tutte)];
        })];
    }
}
