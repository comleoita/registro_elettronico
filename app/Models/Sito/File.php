<?php

namespace App\Models\Sito;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** File del sito: dell'archivio, oppure di un solo contenuto (allegato o foto della galleria). */
class File extends Model
{
    use SoftDeletes;

    public const IMMAGINI = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    protected $table = 'sito_file';

    protected $guarded = ['id'];

    public function contenuto(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class)->withTrashed();
    }

    public function minisito(): BelongsTo
    {
        return $this->belongsTo(Minisito::class)->withTrashed();
    }

    /** File comuni del sito della scuola: né di un solo contenuto né di un minisito. */
    public function scopeArchivio(Builder $q): void
    {
        $q->whereNull('contenuto_id')->whereNull('minisito_id');
    }

    public function scopeImmagini(Builder $q): void
    {
        $q->whereIn('mime', self::IMMAGINI);
    }

    public function scopeSenzaImmagini(Builder $q): void
    {
        $q->whereNotIn('mime', self::IMMAGINI);
    }

    /** Ogni parola va trovata nel nome, nella descrizione, nelle parole chiave o nella cartella. */
    public function scopeCerca(Builder $q, string $testo): void
    {
        foreach (array_filter(preg_split('/[\s,]+/u', $testo)) as $p) {
            $p = str_replace(['%', '_'], '', $p);
            $q->where(fn ($w) => $w->where('nome', 'like', "%$p%")->orWhere('etichetta', 'like', "%$p%")->orWhere('descrizione', 'like', "%$p%")->orWhere('parole', 'like', "%$p%")->orWhere('cartella', 'like', "%$p%"));
        }
    }

    /** Regola di validazione: un'immagine o un file dell'archivio della scuola, oppure del minisito indicato. */
    public static function esiste(?Minisito $m = null): Exists
    {
        return Rule::exists('sito_file', 'id')->whereNull('contenuto_id')->whereNull('deleted_at')->where(fn ($q) => $m ? $q->where('minisito_id', $m->id) : $q->whereNull('minisito_id'));
    }

    public function immagine(): bool
    {
        return in_array($this->mime, self::IMMAGINI, true);
    }

    /** Percorso senza dominio: i testi restano validi anche se cambia l'indirizzo del sito. */
    public function getIndirizzoAttribute(): string
    {
        $est = strtolower(pathinfo($this->nome, PATHINFO_EXTENSION));

        return route('sito.file', [$this->id, (Str::slug(pathinfo($this->nome, PATHINFO_FILENAME)) ?: 'file').($est ? ".$est" : '')], false);
    }

    public function getPesoAttribute(): string
    {
        return $this->dimensione >= 1048576 ? number_format($this->dimensione / 1048576, 1, ',', '').' MB' : max(1, (int) round($this->dimensione / 1024)).' KB';
    }

    public function getEstensioneAttribute(): string
    {
        return strtoupper(pathinfo($this->nome, PATHINFO_EXTENSION));
    }

    /** Copia ridotta per gli elenchi. */
    public function getMiniaturaAttribute(): string
    {
        return route('sito.miniatura', $this->id, false);
    }

    /** Titolo da mostrare: il nome dato al caricamento, la descrizione, oppure il nome del file. */
    public function getTitoloAttribute(): string
    {
        return $this->etichetta ?: $this->descrizione ?: pathinfo($this->nome, PATHINFO_FILENAME);
    }

    public function vede(?User $u): bool
    {
        if ($this->minisito_id) {
            return $this->minisito && ($this->minisito->mostraFile($this) || (! $this->minisito->trashed() && $this->minisito->redige($u)) || (bool) $u?->gestisceSito());
        }

        return $this->contenuto_id === null || ($this->contenuto && ! $this->contenuto->trashed() && $this->contenuto->vede($u)) || (bool) $u?->gestisceSito();
    }
}
