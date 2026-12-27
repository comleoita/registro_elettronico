<?php

namespace App\Models\Recuperi;

use App\Models\Concerns\Tracciabile;
use App\Models\Docente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Docente di una prova: titolare della materia, sostituto nominato d'ufficio o assistente. */
class Incaricato extends Model
{
    use Tracciabile;

    public const RUOLI = ['titolare' => 'Docente della materia', 'sostituto' => 'Sostituto', 'assistente' => 'Assistente'];

    public $timestamps = false;

    protected $table = 'recuperi_docenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confermato' => 'boolean'];
    }

    public function prova(): BelongsTo
    {
        return $this->belongsTo(Prova::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function alPostoDi(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }
}
