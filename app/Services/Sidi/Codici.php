<?php

namespace App\Services\Sidi;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\Plesso;
use App\Models\Sidi\Codice;
use App\Support\CodiceFiscale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Codici con cui il SIDI chiama sedi, classi, indirizzi, materie e Stati. Li assegna il Ministero:
 * la scuola li copia dal portale, il registro non li inventa e segnala quelli che mancano.
 */
class Codici
{
    /** Tipo => lunghezza massima nel tracciato. */
    public const TIPI = ['prenotazione' => 5, 'scuola' => 10, 'sede' => 9, 'indirizzo' => 9, 'piano' => 21, 'materia' => 13, 'stato' => 9];

    /** Dati del programma di segreteria, uguali per tutta la scuola: chiave => [etichetta, formato]. */
    public const PACCHETTO = [
        'sidi_fornitore' => ['Codice del fornitore', '/^[A-Z0-9]{4}$/'],
        'sidi_versione_frequenze' => ['Versione certificata per le frequenze', '/^\d{8}$/'],
        'sidi_versione_scrutini' => ['Versione certificata per gli scrutini', '/^\d{8}$/'],
        'sidi_versione_esiti' => ['Versione certificata per gli esiti', '/^\d{8}$/'],
        'sidi_file_scrutini' => ['Nome del file interno degli scrutini', '/^\d{3}TB_[A-Z_]{3,40}\.TXT$/'],
        'sidi_autonomia' => ['Codice della Disciplina dell\'autonomia', '/^[A-Z0-9]{1,13}$/'],
    ];

    public const COMPORTAMENTO = 'comportamento';

    /** @var array<string, array<string, string>>|null */
    private ?array $tutti = null;

    public function di(string $tipo, string|int|null $riferimento): ?string
    {
        $this->tutti ??= Codice::all()->groupBy('tipo')->map(fn ($g) => $g->pluck('codice', 'riferimento')->all())->all();

        return $riferimento === null ? null : $this->tutti[$tipo][(string) $riferimento] ?? null;
    }

    /** Codice meccanografico della classe (quello "debole"): il suo, quello del plesso o quello dell'istituto. */
    public function scuola(Classe $c): string
    {
        return strtoupper($this->di('scuola', $c->id) ?? ($c->sede ? once(fn () => Plesso::pluck('codice', 'nome')->all())[$c->sede] ?? null : null) ?: (string) impostazione('istituto_codice'));
    }

    /** @return Collection<string, Collection<int, Classe>> classi dell'anno per codice meccanografico */
    public function scuole(): Collection
    {
        return Classe::correnti()->with(['indirizzoStudio', 'gruppi.indirizzoStudio', 'annoScolastico'])->orderBy('anno')->orderBy('sezione')->get()
            ->groupBy(fn ($c) => $this->scuola($c))->sortKeys();
    }

    public function sede(Classe $c): ?string
    {
        return $this->di('sede', $c->sede ?: '-');
    }

    public function indirizzo(Classe $c, Alunno $a): ?string
    {
        return $this->di('indirizzo', $c->gruppoDi($a)?->indirizzo_id ?? $c->indirizzo_id);
    }

    public function piano(Classe $c, Alunno $a): ?string
    {
        $g = $c->gruppoDi($a);

        return ($g ? $this->di('piano', "g{$g->id}") : null) ?? $this->di('piano', "c{$c->id}");
    }

    public function stato(?string $nome): ?string
    {
        return $this->di('stato', self::chiave($nome));
    }

    public static function chiave(?string $nome): ?string
    {
        $n = trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii((string) $nome))));

        return $n === '' ? null : mb_substr($n, 0, 100);
    }

    /** Numero progressivo della scuola nel programma locale: una volta dato non cambia più. */
    public function locale(string $scuola): string
    {
        if ($n = $this->di('locale', $scuola)) {
            return $n;
        }
        $n = str_pad((string) (Codice::where('tipo', 'locale')->count() + 1), 4, '0', STR_PAD_LEFT);
        Codice::create(['tipo' => 'locale', 'riferimento' => $scuola, 'codice' => $n]);
        $this->tutti = null;

        return $n;
    }

    /** Voci a cui serve un codice, solo quelle usate quest'anno. @return array<string, array<string, string>> tipo => riferimento => nome */
    public function voci(): array
    {
        $classi = $this->scuole()->flatten(1);
        $indirizzi = $classi->pluck('indirizzo_id')->merge($classi->flatMap->gruppi->pluck('indirizzo_id'))->filter()->unique();
        $materie = Materia::whereIn('id', DB::table('cattedre')->whereIn('classe_id', $classi->pluck('id'))->select('materia_id'))->whereNotIn('tipo', ['sostegno', 'studio'])->orderBy('ordine')->orderBy('nome')->get();
        $stati = [];
        foreach (Alunno::whereHas('iscrizioni', fn ($q) => $q->whereIn('classe_id', $classi->pluck('id')))->get(['id', 'cittadinanza', 'codice_fiscale', 'luogo_nascita']) as $a) {
            foreach ([$a->cittadinanza, self::natoAllEstero($a) ? $a->luogo_nascita : null] as $s) {
                if ($k = self::chiave($s)) {
                    $stati[$k] ??= $s;
                }
            }
        }
        ksort($stati);

        return [
            'prenotazione' => $this->scuole()->keys()->filter()->mapWithKeys(fn ($s) => [$s => $s])->all(),
            'sede' => $classi->map(fn ($c) => $c->sede ?: '-')->unique()->mapWithKeys(fn ($s) => [$s => $s === '-' ? 'Sede unica' : $s])->all(),
            'indirizzo' => Indirizzo::whereIn('id', $indirizzi)->orderBy('id')->pluck('nome', 'id')->all(),
            'piano' => $classi->flatMap(fn ($c) => $c->articolata() ? $c->gruppi->mapWithKeys(fn ($g) => ["g{$g->id}" => $c->nome.' '.$g->nome])->all() : ["c{$c->id}" => $c->nome_completo])->all(),
            'scuola' => $classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo])->all(),
            'materia' => $materie->pluck('nome', 'id')->all() + [self::COMPORTAMENTO => 'Comportamento'],
            'stato' => $stati,
        ];
    }

    public static function natoAllEstero(Alunno $a): bool
    {
        return (CodiceFiscale::dati($a->codice_fiscale)['belfiore'][0] ?? '') === 'Z';
    }

    /** @param array<string, array<string, ?string>> $valori */
    public function salva(array $valori): void
    {
        DB::transaction(function () use ($valori) {
            foreach (array_intersect_key($valori, self::TIPI) as $tipo => $righe) {
                foreach ($righe as $rif => $codice) {
                    $codice = strtoupper(trim((string) $codice));
                    $c = Codice::firstOrNew(['tipo' => $tipo, 'riferimento' => (string) $rif]);
                    if ($codice === '') {
                        $c->exists && $c->delete();
                    } elseif ($c->codice !== $codice) {
                        $c->fill(['codice' => $codice])->save();
                    }
                }
            }
        });
        $this->tutti = null;
    }

    public function salvaPacchetto(array $valori): void
    {
        foreach (array_keys(self::PACCHETTO) as $k) {
            Impostazione::scrivi($k, strtoupper(trim((string) ($valori[$k] ?? ''))));
        }
    }
}
