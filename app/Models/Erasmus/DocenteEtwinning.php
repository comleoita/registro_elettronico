<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Docente registrato a eTwinning sulla piattaforma europea ESEP. */
class DocenteEtwinning extends Model
{
    use Tracciabile;

    protected $table = 'etwinning_docenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'attivo' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
