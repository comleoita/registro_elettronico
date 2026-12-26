<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ora a disposizione: nell'orario del docente compare come una materia, ma senza classe. */
class Disposizione extends Model
{
    public const NOME = 'DISPOSIZIONE';

    public const SIGLA = 'D';

    protected $table = 'disposizioni';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['giorno' => 'integer', 'ora' => 'integer'];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }
}
