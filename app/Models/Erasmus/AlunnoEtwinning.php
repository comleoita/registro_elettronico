<?php

namespace App\Models\Erasmus;

use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Studente di un progetto eTwinning, con il consenso all'uso del TwinSpace. */
class AlunnoEtwinning extends Model
{
    use Tracciabile;

    protected $table = 'etwinning_alunni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['consenso' => 'boolean', 'immagini' => 'boolean', 'risposta_il' => 'datetime'];
    }

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function rispondente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'risposta_da');
    }

    public function scopeDi(Builder $q, User $u): void
    {
        $q->whereIn('alunno_id', $u->famiglia() ? $u->alunniSeguiti()->pluck('id') : []);
    }
}
