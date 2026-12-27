<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\PerGruppo;
use App\Models\Concerns\Tracciabile;
use App\Models\Corsi\Elemento;
use App\Observers\OsservaAgenda;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(OsservaAgenda::class)]
class EventoAgenda extends Model
{
    use PerGruppo, Tracciabile;

    protected $table = 'eventi_agenda';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['descrizione' => Formattato::class, 'data' => Giorno::class];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Compito o quiz della classe virtuale da cui nasce l'impegno. */
    public function elemento(): BelongsTo
    {
        return $this->belongsTo(Elemento::class);
    }

    public function getColoreAttribute(): string
    {
        return ['compito' => 'primary', 'verifica' => 'danger', 'comunicazione' => 'success'][$this->tipo] ?? 'secondary';
    }
}
