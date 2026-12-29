<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use App\Support\TipoScuola;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Indirizzo extends Model
{
    use Tracciabile;

    protected $table = 'indirizzi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['coorte_da' => 'integer', 'coorte_a' => 'integer', 'personalizzato' => 'boolean'];
    }

    public function materie(): HasMany
    {
        return $this->hasMany(QuadroOrario::class)->orderBy('posizione');
    }

    public function classi(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /** Indirizzi degli ordini di questa scuola, più quello già in uso. */
    public function scopeSceglibili(Builder $q, ?string $altro = null): void
    {
        $q->whereIn('ordine', array_keys(TipoScuola::ordiniPer($altro)))->orderBy('id');
    }

    /** Materie previste in un anno di corso. */
    public function quadro(int $anno): Collection
    {
        return $this->materie->filter(fn ($m) => $m->prevista($anno))->values();
    }

    /** Ore settimanali complessive dell'anno di corso. */
    public function oreAnno(int $anno): ?int
    {
        return isset(explode(' ', $this->ore)[$anno - 1]) ? (int) explode(' ', $this->ore)[$anno - 1] : null;
    }

    public function durata(): int
    {
        return count(explode(' ', $this->ore));
    }

    /** L'ordinamento dipende dall'anno in cui la classe ha iniziato il percorso. */
    public function valePer(int $anno, int $inizioAnnoScolastico): bool
    {
        $coorte = $inizioAnnoScolastico - $anno + 1;

        return $anno <= $this->durata() && ($this->coorte_da === null || $coorte >= $this->coorte_da) && ($this->coorte_a === null || $coorte <= $this->coorte_a);
    }

    /** Nome da proporre per un gruppo: "Liceo scientifico - opzione scienze applicate" diventa "Scienze applicate". */
    public function getNomeBreveAttribute(): string
    {
        $parti = explode(' - ', preg_replace('/ \([^)]*\)$/', '', $this->nome));

        return mb_substr(Str::ucfirst(preg_replace('/^(opzione|articolazione|sezione a|sezione|indirizzo|liceo( delle| del)?) /iu', '', end($parti))), 0, 40);
    }

    public function daVerificare(int $anno): bool
    {
        return in_array((string) $anno, explode(' ', (string) $this->da_verificare), true);
    }

    public function codiciCompresenza(): array
    {
        return array_values(array_filter(explode(',', (string) $this->compresenza)));
    }

    /** Crea le materie del quadro che la scuola non ha ancora in elenco. */
    public function preparaMaterie(int $anno): void
    {
        $esistenti = Materia::pluck('nome')->all();
        foreach ($this->quadro($anno)->reject(fn ($q) => in_array($q->materia, $esistenti, true)) as $q) {
            Materia::create(['nome' => $q->materia, 'tipo' => $q->materia === Materia::MENSA ? 'mensa' : 'ordinaria', 'sigla' => self::sigla($q->materia), 'ordine' => 90 + $q->posizione])
                ->classiConcorso()->sync(ClasseConcorso::whereIn('codice', $q->codici())->pluck('id'));
        }
    }

    private static function sigla(string $nome): string
    {
        $parole = array_values(array_filter(preg_split('/[^a-z]+/i', Str::ascii($nome)), fn ($p) => strlen($p) > 3));
        $base = strtoupper(count($parole) > 1 ? implode('', array_map(fn ($p) => $p[0], array_slice($parole, 0, 5))) : substr($parole[0] ?? $nome, 0, 4));
        $base = strlen($base) < 3 ? strtoupper(substr($parole[0], 0, 2).substr($parole[1] ?? 'X', 0, 2)) : $base;
        for ($s = $base, $n = 2; Materia::where('sigla', $s)->exists(); $n++) {
            $s = $base.$n;
        }

        return $s;
    }
}
