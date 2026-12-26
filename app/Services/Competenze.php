<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\CertificazioneCompetenze;
use App\Models\Classe;
use App\Models\Scrutinio;
use App\Models\User;
use Illuminate\Support\Collection;

/** Certificazione delle competenze secondo i modelli nazionali del D.M. 14/2024. */
class Competenze
{
    public function __construct(private GestoreScrutinio $gestore) {}

    /** Modello previsto per la classe, oppure null se in quell'anno non si certifica. */
    public static function modello(Classe $c): ?string
    {
        return match (true) {
            $c->ordine === 'primaria' && $c->anno === 5 => 'primaria',
            $c->ordine === 'primo_grado' && $c->anno === 3 => 'primo_ciclo',
            // Al primo anno della secondaria di II grado la certificazione si rilascia a richiesta (art. 2, c. 5).
            $c->ordine === 'secondo_grado' && in_array($c->anno, [1, 2], true) => 'obbligo',
            default => null,
        };
    }

    public static function prevista(Scrutinio $s): bool
    {
        return $s->periodo->finale && self::modello($s->classe) !== null;
    }

    public static function aRichiesta(Classe $c): bool
    {
        return $c->ordine === 'secondo_grado' && $c->anno === 1;
    }

    /** Righe a cui va assegnato un livello. */
    public static function righe(string $modello): array
    {
        return array_filter(config("competenze.modelli.$modello.righe"), fn ($r) => empty($r['senza_livello']));
    }

    /**
     * Durante lo scrutinio compila chi lo gestisce; dopo la chiusura corregge solo la dirigenza;
     * dopo la pubblicazione nessuno, finché non viene revocata.
     */
    public function modifica(User $u, Scrutinio $s): bool
    {
        return ! $s->pubblicato_il && ($s->chiuso() ? $u->dirigenza() : $u->gestisceScrutinio($s));
    }

    public function visibileAllaFamiglia(CertificazioneCompetenze $c): bool
    {
        return $c->scrutinio->pubblicato_il !== null && $c->da_rilasciare && $this->mancanti($c) === [];
    }

    /** Certificazioni della classe, con una vuota per chi non l'ha ancora: [alunno_id => certificazione]. */
    public function elenco(Scrutinio $s, Collection $alunni): Collection
    {
        $salvate = CertificazioneCompetenze::where('scrutinio_id', $s->id)->get()->keyBy('alunno_id');

        return $alunni->mapWithKeys(fn ($a) => [$a->id => $salvate[$a->id] ?? $this->nuova($s, $a)]);
    }

    public function nuova(Scrutinio $s, Alunno $a): CertificazioneCompetenze
    {
        $modello = self::modello($s->classe);

        // Al termine del primo ciclo spetta solo a chi supera l'esame: si conferma dopo l'esame.
        return new CertificazioneCompetenze(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'modello' => $modello, 'livelli' => [], 'lingue' => $this->lingue($s->classe, $modello),
            'da_rilasciare' => $modello !== 'primo_ciclo' && ! self::aRichiesta($s->classe)]);
    }

    /** Lingue insegnate nella classe, per compilare le righe che le chiedono. */
    private function lingue(Classe $c, string $modello): array
    {
        $nomi = $this->materieDi($c)->pluck('nome');
        $trova = fn (string $regex) => $nomi->map(fn ($n) => preg_match($regex, $n, $m) ? $m[0] : null)->filter()->first();
        $seconda = match (mb_strtolower((string) $trova('/frances|tedesc|spagnol/iu'))) {
            'frances' => 'Francese', 'tedesc' => 'Tedesco', 'spagnol' => 'Spagnolo', default => null,
        };

        return array_filter($modello === 'obbligo' ? ['lingua1' => $trova('/ingles/iu') ? 'Inglese' : null, 'lingua2' => $seconda] : ['seconda_lingua' => $modello === 'primo_ciclo' ? $seconda : null]);
    }

    private array $materie = [];

    private function materieDi(Classe $c): Collection
    {
        return $this->materie[$c->id] ??= $c->materie();
    }

    /** @return string[] competenze ancora senza livello, o lingue senza nome */
    public function mancanti(CertificazioneCompetenze $c): array
    {
        $manca = [];
        foreach (self::righe($c->modello) as $k => $r) {
            $livello = $c->livelli[$k] ?? null;
            $lingua = isset($r['lingua']) ? ($c->lingue[$k] ?? null) : null;
            if (! empty($r['facoltativa']) && ! $livello && ! $lingua) {
                continue;
            }
            if (! $livello) {
                $manca[] = self::nomeRiga($k, $r);
            } elseif (isset($r['lingua']) && ! $lingua) {
                $manca[] = 'nome della lingua';
            }
        }

        return $manca;
    }

    public static function nomeRiga(string $chiave, array $riga): string
    {
        return $riga[0] ?: ['seconda_lingua' => 'Seconda lingua comunitaria', 'lingua1' => 'Prima lingua', 'lingua2' => 'Seconda lingua', 'lingua3' => 'Terza lingua'][$chiave];
    }

    /** Livelli suggeriti dai voti di scrutinio: [alunno_id => [riga => livello]]. Decide sempre il consiglio di classe. */
    public function proposte(Scrutinio $s, Collection $alunni): array
    {
        $voti = $s->voti()->with('materia')->get()->groupBy('alunno_id');
        $comportamento = $s->esiti()->pluck('comportamento', 'alunno_id');
        $righe = array_keys(self::righe(self::modello($s->classe)));
        $fonti = config('competenze.materie');

        return $alunni->mapWithKeys(function ($a) use ($voti, $comportamento, $righe, $fonti) {
            $suoi = ($voti[$a->id] ?? collect())->filter(fn ($v) => $v->materia->tipo !== 'irc' && ($v->definitivo ?? $v->proposto) !== null)
                ->map(fn ($v) => ['nome' => $v->materia->nome, 'voto' => $v->definitivo ?? $v->proposto]);
            $comp = $comportamento[$a->id] ?? null;
            $livelli = [];
            foreach ($righe as $r) {
                $valori = match ($r) {
                    'personale' => collect([$comp]),
                    'imprenditoriale' => $suoi->pluck('voto')->push($comp),
                    'lingua3' => collect(),
                    default => $suoi->filter(fn ($v) => preg_match($fonti[['lingua1' => 'inglese', 'lingua2' => 'seconda_lingua'][$r] ?? $r], $v['nome']))->pluck('voto')->when($r === 'cittadinanza', fn ($c) => $c->push($comp)),
                };
                $livelli[$r] = $this->livello($valori->filter(fn ($v) => $v !== null)->avg());
            }

            return [$a->id => array_filter($livelli)];
        })->all();
    }

    private function livello(int|float|null $media): ?string
    {
        if ($media === null) {
            return null;
        }
        foreach (config('competenze.soglie') as $l => $minimo) {
            if ($media >= $minimo) {
                return $l;
            }
        }

        return null;
    }

    /** Completa con le proposte solo i livelli vuoti. */
    public function completa(Scrutinio $s): int
    {
        $alunni = $this->gestore->alunni($s);
        $proposte = $this->proposte($s, $alunni);
        $n = 0;
        foreach ($this->elenco($s, $alunni) as $id => $c) {
            $livelli = array_filter($c->livelli ?? []) + $proposte[$id];
            // Una lingua facoltativa senza nome non si propone.
            foreach (self::righe($c->modello) as $k => $r) {
                if (! empty($r['facoltativa']) && empty($c->lingue[$k]) && empty($c->livelli[$k])) {
                    unset($livelli[$k]);
                }
            }
            if ($livelli != ($c->livelli ?? [])) {
                $c->fill(['livelli' => $livelli])->save();
                $n++;
            }
        }

        return $n;
    }
}
