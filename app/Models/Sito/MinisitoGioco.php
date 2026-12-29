<?php

namespace App\Models\Sito;

use App\Models\User;
use App\Services\Giornalino\Gioco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Un gioco del minisito: si gioca in rete e, nei giornalini, si mette anche nel numero in PDF. */
class MinisitoGioco extends Model
{
    protected $table = 'minisito_giochi';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza', 'versione' => 1];

    protected $casts = ['dati' => 'array', 'pubblicato_il' => 'datetime', 'versione' => 'integer', 'copertina_id' => 'integer'];

    protected static function booted(): void
    {
        static::creating(fn (self $g) => $g->slug ??= self::slugLibero($g));
    }

    private static function slugLibero(self $g): string
    {
        $base = Str::limit(Str::slug($g->titolo) ?: 'gioco', 100, '');
        for ($n = 1; ; $n++) {
            $slug = $n === 1 ? $base : "$base-$n";
            if (! self::where(['minisito_id' => $g->minisito_id, 'slug' => $slug])->exists()) {
                return $slug;
            }
        }
    }

    public function minisito(): BelongsTo
    {
        return $this->belongsTo(Minisito::class);
    }

    public function copertina(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function redattore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Un gioco può uscire in un giorno futuro, come la parola della settimana. */
    public function scopeInLinea(Builder $q): void
    {
        $q->where('stato', 'pubblicato')->where('pubblicato_il', '<=', now());
    }

    public function inLinea(): bool
    {
        return $this->stato === 'pubblicato' && $this->pubblicato_il?->lte(now());
    }

    public function getNomeTipoAttribute(): string
    {
        return Gioco::TIPI[$this->tipo]['nome'] ?? '';
    }

    public function getUrlAttribute(): string
    {
        return $this->minisito->url('giochi/'.$this->slug);
    }

    /** Immagini usate nel gioco, copertina compresa. @return list<int> */
    public function immagini(): array
    {
        return array_values(array_unique(array_filter([$this->copertina_id, ...Gioco::immagini($this->dati ?? [])])));
    }

    /** Ciò che serve al browser per giocare. */
    public function perGiocare(): array
    {
        $file = $this->minisito->file()->immagini()->findMany($this->immagini());

        return ['id' => $this->id.'-'.$this->versione, 'tipo' => $this->tipo, 'titolo' => $this->titolo, 'istruzioni' => $this->istruzioni ?: Gioco::TIPI[$this->tipo]['istruzioni'], 'dati' => $this->dati, 'immagini' => (object) $file->mapWithKeys(fn (File $f) => [$f->id => ['url' => $f->indirizzo, 'alt' => (string) $f->descrizione]])->all()];
    }
}
