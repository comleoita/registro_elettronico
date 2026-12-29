<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Persona maggiorenne che un genitore delega a ritirare l'alunno. */
class DelegaRitiro extends Model
{
    use Tracciabile {
        datiPerLog as private datiComuni;
    }

    public const STATI = ['attesa' => 'Da approvare', 'attiva' => 'Attiva', 'respinta' => 'Non approvata', 'revocata' => 'Revocata'];

    protected $table = 'deleghe_ritiro';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'documento' => 'encrypted', 'telefono' => 'encrypted', 'decisa_il' => 'datetime'];
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($this->datiComuni($dati), ['documento' => 1, 'telefono' => 1]);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function richiedente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chiesta_da');
    }

    /** Deleghe che oggi permettono il ritiro. */
    public function scopeValide(Builder $q): void
    {
        $oggi = today()->format('Y-m-d');
        $q->where('stato', 'attiva')->where('dal', '<=', $oggi)->where('al', '>=', $oggi);
    }

    /** Ancora utili: valide, future o da approvare. */
    public function scopeAperte(Builder $q): void
    {
        $q->whereIn('stato', ['attesa', 'attiva'])->where('al', '>=', today()->format('Y-m-d'));
    }

    public function getNomeStatoAttribute(): string
    {
        return $this->stato === 'attiva' && $this->dal->isFuture() ? 'Dal '.$this->dal->format('d/m/Y') : self::STATI[$this->stato];
    }
}
