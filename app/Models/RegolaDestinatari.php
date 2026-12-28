<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegolaDestinatari extends Model
{
    protected $table = 'circolare_regole';

    protected $guarded = ['id'];

    public $timestamps = false;

    /** Gli ordini di scuola non hanno una tabella: nelle regole vale la loro posizione nell'elenco, da 1. */
    public static function ordine(?int $id): ?string
    {
        return array_keys(config('registro.ordini'))[$id - 1] ?? null;
    }

    public function getEtichettaAttribute(): string
    {
        [$nome, $tipo] = config('registro.gruppi_destinatari')[$this->gruppo];
        $rif = match ($tipo) {
            'plesso' => Plesso::find($this->riferimento_id)?->nome,
            'ordine' => etichetta('ordini', self::ordine($this->riferimento_id)),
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
