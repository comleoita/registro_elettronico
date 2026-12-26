<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrarioLezione extends Model
{
    protected $table = 'orario';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['giorno' => 'integer', 'ora' => 'integer', 'bloccata' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Chi prende una lezione a quell'ora non è più a disposizione.
        static::created(fn (self $l) => Disposizione::where(['docente_id' => $l->cattedra->docente_id, 'giorno' => $l->giorno, 'ora' => $l->ora])->delete());
    }

    public function aulaAssegnata(): BelongsTo
    {
        return $this->belongsTo(Aula::class, 'aula_id');
    }

    public function getLocaleAttribute(): ?string
    {
        return $this->aulaAssegnata?->nome ?? $this->aula;
    }

    /** Lezioni delle classi dell'anno in corso. */
    public function scopeCorrenti(Builder $q): void
    {
        $q->whereIn('cattedra_id', Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->select('id'));
    }

    public function cattedra(): BelongsTo
    {
        return $this->belongsTo(Cattedra::class);
    }
}
