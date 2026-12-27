<?php

namespace App\Models\Recuperi;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Concerns\Tracciabile;
use App\Models\ScrutinioVoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Studente extends Model
{
    use Tracciabile;

    public $timestamps = false;

    protected $table = 'recuperi_studenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['presente' => 'boolean', 'voto' => 'integer'];
    }

    public function prova(): BelongsTo
    {
        return $this->belongsTo(Prova::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function votoDiScrutinio(): BelongsTo
    {
        return $this->belongsTo(ScrutinioVoto::class, 'scrutinio_voto_id');
    }
}
