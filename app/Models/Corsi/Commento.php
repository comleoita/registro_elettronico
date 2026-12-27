<?php

namespace App\Models\Corsi;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;

/** Commento a un annuncio, con le sue risposte, oppure messaggio privato fra docente e studente su una consegna. */
class Commento extends Model
{
    protected $table = 'corso_commenti';

    protected $guarded = ['id'];

    /** Quante risposte sopra di lui: lo calcola inOrdine(). */
    public int $livello = 0;

    protected function casts(): array
    {
        return ['nascosto_il' => 'datetime', 'eliminato_il' => 'datetime', 'menzioni' => 'array'];
    }

    public function commentabile(): MorphTo
    {
        return $this->morphTo();
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function risposte(): HasMany
    {
        return $this->hasMany(self::class, 'risposta_a');
    }

    /**
     * Ogni commento seguito dalle sue risposte. Agli studenti ciò che è nascosto non si passa, con quello che c'è sotto.
     *
     * @param  Collection<int, self>  $commenti
     * @return Collection<int, self>
     */
    public static function inOrdine(Collection $commenti, bool $nascosti): Collection
    {
        $figli = $commenti->groupBy(fn ($c) => (int) $c->risposta_a);
        $scendi = function (int $padre, int $livello) use (&$scendi, $figli, $nascosti): array {
            $righe = [];
            foreach ($figli[$padre] ?? [] as $c) {
                if ($nascosti || ! $c->nascosto_il) {
                    $c->livello = $livello;
                    array_push($righe, $c, ...$scendi($c->id, $livello + 1));
                }
            }

            return $righe;
        };

        return collect($scendi(0, 0));
    }

    /** Espressione che trova i nomi indicati dopo una chiocciola; i più lunghi prima, "Rossi Mario" non ruba "Rossi Mario Luca". */
    private static function espressione(array $nomi): string
    {
        usort($nomi, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return '/(?<![\p{L}\p{N}])@('.implode('|', array_map(fn ($n) => preg_quote($n, '/'), $nomi)).')(?![\p{L}\p{N}])/iu';
    }

    /**
     * Persone citate nel testo, fra quelle che si possono nominare.
     *
     * @param  Collection<int, object{user: ?int, nome: string}>  $persone
     * @return Collection<int, object{user: ?int, nome: string}>
     */
    public static function citati(string $testo, Collection $persone): Collection
    {
        if ($persone->isEmpty() || ! str_contains($testo, '@') || ! preg_match_all(self::espressione($persone->pluck('nome')->all()), $testo, $trovati)) {
            return collect();
        }
        $nomi = array_map(mb_strtolower(...), $trovati[1]);

        return $persone->filter(fn ($p) => in_array(mb_strtolower($p->nome), $nomi, true))->values();
    }

    /** Testo pronto per la pagina: tutto è reso innocuo, poi si evidenziano le persone nominate. */
    public function getHtmlAttribute(): string
    {
        $testo = e($this->testo);

        return $this->menzioni ? preg_replace(self::espressione(array_map(e(...), $this->menzioni)), '<span class="menzione">@$1</span>', $testo) : $testo;
    }
}
