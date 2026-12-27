<?php

namespace App\Models\Elezioni;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Iscritto nell'elenco degli elettori. Non è tracciato: nel registro delle attività non resta quando ha votato. */
class Elettore extends Model
{
    public $timestamps = false;

    protected $table = 'elezioni_elettori';

    protected $guarded = ['id'];

    protected $hidden = ['codice', 'codice_scade', 'documento_numero'];

    protected function casts(): array
    {
        return ['ha_votato' => 'boolean', 'aggiunto' => 'boolean', 'codice_scade' => 'datetime', 'documento_numero' => 'encrypted'];
    }

    public function collegio(): BelongsTo
    {
        return $this->belongsTo(Collegio::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Documento mostrato al seggio, per esempio "Patente AB1234567". */
    public function documento(): ?string
    {
        return $this->documento_tipo ? ($this->documento_altro ?: config("elezioni.documenti.{$this->documento_tipo}")).' '.$this->documento_numero : null;
    }

    /** Chi può votare con questo codice, se non è scaduto. */
    public function scopeConCodice(Builder $q, string $impronta): void
    {
        $q->where('codice', $impronta)->where('ha_votato', false)->where(fn ($w) => $w->whereNull('codice_scade')->orWhere('codice_scade', '>', now()));
    }

    public function scopeAmmessi(Builder $q): void
    {
        $q->whereNull('elezioni_elettori.escluso');
    }

    public function scopeDi(Builder $q, User $u): void
    {
        $q->where('elezioni_elettori.user_id', $u->id)->whereNull('elezioni_elettori.escluso');
    }
}
