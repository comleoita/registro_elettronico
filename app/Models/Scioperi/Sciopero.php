<?php

namespace App\Models\Scioperi;

use App\Casts\Giorno;
use App\Models\Circolare;
use App\Models\Concerns\Tracciabile;
use App\Models\Sito\Contenuto;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Uno sciopero di un giorno: per due giorni di fila si creano due schede. */
class Sciopero extends Model
{
    use Tracciabile;

    public const DURATE = ['giornata' => 'Tutta la giornata', 'prima' => 'Solo la prima ora', 'ultima' => 'Solo l\'ultima ora'];

    public const PERSONALE = ['tutti' => 'Docenti e ATA', 'docenti' => 'Solo docenti', 'ata' => 'Solo ATA'];

    public const ASSENZE = ['normali' => 'Vanno giustificate come sempre', 'giustificate' => 'Si giustificano da sole alla chiusura'];

    public const STATI = ['attivo' => 'In corso', 'chiuso' => 'Chiuso', 'revocato' => 'Revocato'];

    protected $table = 'scioperi';

    protected $guarded = ['id'];

    protected $attributes = ['durata' => 'giornata', 'personale' => 'tutti', 'assenze_alunni' => 'normali', 'stato' => 'attivo'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'risposte_entro' => Giorno::class, 'invitati_il' => 'datetime', 'chiuso_il' => 'datetime', 'nominativi_eliminati_il' => 'datetime', 'totali' => 'array'];
    }

    public function risposte(): HasMany
    {
        return $this->hasMany(Risposta::class);
    }

    public function presenze(): HasMany
    {
        return $this->hasMany(Presenza::class);
    }

    public function classi(): HasMany
    {
        return $this->hasMany(ClasseSciopero::class);
    }

    public function servizi(): HasMany
    {
        return $this->hasMany(Servizio::class);
    }

    public function circolareFamiglie(): BelongsTo
    {
        return $this->belongsTo(Circolare::class);
    }

    public function circolarePersonale(): BelongsTo
    {
        return $this->belongsTo(Circolare::class);
    }

    public function notizia(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class);
    }

    public function attivo(): bool
    {
        return $this->stato === 'attivo';
    }

    public function riguardaDocenti(): bool
    {
        return $this->personale !== 'ata';
    }

    public function riguarda(User $u): bool
    {
        return ($this->personale !== 'ata' && $u->docente?->attivo && $u->docente->inServizio($this->data)) || ($this->personale !== 'docenti' && ($u->segreteria() || $u->ata()));
    }

    public function siRisponde(): bool
    {
        return $this->attivo() && $this->invitati_il !== null && today()->lte($this->risposte_entro ?? $this->data);
    }

    /** Sciopero dei docenti in quel giorno, se non è stato revocato. */
    public function scopeDeiDocenti(Builder $q, Carbon $data): void
    {
        $q->where('data', $data->format('Y-m-d'))->where('stato', '!=', 'revocato')->where('personale', '!=', 'ata');
    }

    public function getNomeAttribute(): string
    {
        return 'Sciopero del '.$this->data->format('d/m/Y');
    }
}
