<?php

namespace App\Models\Protocollo;

use App\Models\User;
use App\Services\Protocollo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/** Documento da protocollare: posta arrivata, proposta del registro o protocollo automatico non riuscito. */
class Attesa extends Model
{
    protected $table = 'protocollo_attese';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['riservata' => 'boolean', 'dati' => 'encrypted:array'];
    }

    public function origine(): MorphTo
    {
        return $this->morphTo();
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function scopeAperte(Builder $q): void
    {
        $q->whereIn('stato', ['attesa', 'in_coda']);
    }

    /** Un documento riservato si può protocollare senza leggerlo: i dettagli li vede chi l'ha caricato e la dirigenza. */
    public function vede(User $u): bool
    {
        return ! $this->riservata || $u->dirigenza() || $this->autore_id === $u->id;
    }

    /** Giorni lavorativi di ritardo: contano solo i documenti arrivati da fuori. */
    public function getRitardoAttribute(): int
    {
        return $this->origine_type || $this->verso !== 'entrata' ? 0 : Protocollo::ritardo(isset($this->dati['arrivata_il']) ? Carbon::parse($this->dati['arrivata_il']) : $this->created_at);
    }

    public function getNomeTipoAttribute(): string
    {
        return config("protocollo.tipi.{$this->tipo}.nome") ?? ($this->tipo === 'posta' ? 'Posta' : 'Documento');
    }
}
