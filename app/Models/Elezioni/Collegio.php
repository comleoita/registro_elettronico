<?php

namespace App\Models\Elezioni;

use App\Models\Classe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Una componente (per esempio i genitori della 1ª A) che elegge i propri rappresentanti. */
class Collegio extends Model
{
    public $timestamps = false;

    protected $table = 'elezioni_collegi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['esito' => 'array'];
    }

    public function elezione(): BelongsTo
    {
        return $this->belongsTo(Elezione::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function elettori(): HasMany
    {
        return $this->hasMany(Elettore::class)->orderBy('nome')->orderBy('id');
    }

    public function liste(): HasMany
    {
        return $this->hasMany(Lista::class)->orderByRaw('numero is null')->orderBy('numero')->orderBy('id');
    }

    public function candidati(): HasMany
    {
        return $this->hasMany(Candidato::class)->orderBy('ordine')->orderBy('id');
    }

    public function nomine(): HasMany
    {
        return $this->hasMany(Nomina::class)->orderBy('id');
    }

    public function schede()
    {
        return DB::table('elezioni_schede')->where('collegio_id', $this->id);
    }

    public function getComponenteNomeAttribute(): string
    {
        return config("elezioni.componenti.{$this->componente}");
    }

    public function getNomeAttribute(): string
    {
        return $this->componente_nome.($this->classe ? ' '.$this->classe->nome : '');
    }

    /** Una preferenza fino a tre posti, due oltre (art. 40 O.M. 215/1991); senza liste la metà dei posti (art. 22). */
    public static function preferenzePreviste(int $seggi, string $modo): int
    {
        return $modo === 'liste' ? ($seggi <= 3 ? 1 : 2) : max(1, intdiv($seggi, 2));
    }

    /** Firme per presentare una lista (art. 32 O.M. 215/1991). */
    public function firmeNecessarie(): int
    {
        $n = $this->elettori()->ammessi()->count();

        return $n <= 20 ? min(2, max(1, $n)) : ($n <= 200 ? (int) ceil($n / 10) : 20);
    }

    /** Una lista può avere fino al doppio dei candidati da eleggere. */
    public function candidatiMassimi(): int
    {
        return $this->seggi * 2;
    }

    /**
     * Consiglio di istituto, art. 6 cc. 8 e 9 O.M. 215/1991: "diritto" se gli elettori non superano i posti e ne fanno parte tutti,
     * "a_sorte" se sono uno in più. All'apertura del voto la situazione si congela in "esito".
     */
    public function senzaVoto(): ?string
    {
        if (isset($this->esito['diritto'])) {
            return 'diritto';
        }
        if (isset($this->esito['a_sorte'])) {
            return 'a_sorte';
        }

        return $this->elezione->aperta_il ? null : $this->senzaVotoSecondoElettori();
    }

    public function senzaVotoSecondoElettori(): ?string
    {
        if ($this->elezione->tipo !== 'istituto') {
            return null;
        }
        $n = $this->elettori()->ammessi()->count();

        return match (true) {
            $n > 0 && $n <= $this->seggi => 'diritto',
            $n === $this->seggi + 1 => 'a_sorte',
            default => null,
        };
    }

    public function diDiritto(): bool
    {
        return (bool) ($this->esito['diritto'] ?? false);
    }

    /** Nome della componente dentro una frase: solo la sigla resta maiuscola. */
    public function getInFraseAttribute(): string
    {
        return $this->componente === 'ata' ? 'personale ATA' : mb_strtolower($this->componente_nome);
    }

    /** Pochi votanti: i voti dei singoli non si scrivono da nessuna parte. */
    public function votiNascosti(): bool
    {
        return (bool) ($this->esito['nascosti'] ?? false);
    }

    /** Il numero di schede deve sempre essere uguale a quello di chi ha votato. */
    public function coincide(): bool
    {
        return $this->votanti === $this->schede;
    }
}
