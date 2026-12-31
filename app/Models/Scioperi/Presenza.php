<?php

namespace App\Models\Scioperi;

use Illuminate\Database\Eloquent\Model;

/** Stato scritto a mano per una persona ("d12" un docente, "u7" un'altra utenza). Vale più delle firme nel registro. */
class Presenza extends Model
{
    public const STATI = ['presente' => 'Presente', 'sciopero' => 'In sciopero', 'assente' => 'Assente per altro motivo'];

    protected $table = 'sciopero_presenze';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stato' => 'encrypted'];
    }
}
