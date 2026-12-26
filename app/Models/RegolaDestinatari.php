<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegolaDestinatari extends Model
{
    protected $table = 'circolare_regole';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function getEtichettaAttribute(): string
    {
        [$nome, $tipo] = config('registro.gruppi_destinatari')[$this->gruppo];
        $rif = match ($tipo) {
            'classe' => Classe::find($this->riferimento_id)?->nome,
            'gruppo' => GruppoClasse::with('classe')->find($this->riferimento_id)?->nome_completo,
            'materia' => Materia::find($this->riferimento_id)?->nome,
            'docente' => Docente::find($this->riferimento_id)?->nominativo,
            'alunno' => Alunno::find($this->riferimento_id)?->nominativo,
            default => null,
        };

        return $nome.($rif ? ": $rif" : '');
    }
}
