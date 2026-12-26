<?php

namespace App\Models\Elezioni;

use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Decreto di nomina di un eletto. */
class Nomina extends Model
{
    use Protocollabile, Tracciabile;

    public const STATI = ['in_carica' => 'In carica', 'rinuncia' => 'Ha rinunciato', 'decaduta' => 'Decaduta', 'cessata' => 'Mandato concluso'];

    protected $table = 'elezioni_nomine';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['decreto', 'created_at', 'updated_at']));
    }

    public function collegio(): BelongsTo
    {
        return $this->belongsTo(Collegio::class);
    }

    public function candidato(): BelongsTo
    {
        return $this->belongsTo(Candidato::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alPostoDi(): BelongsTo
    {
        return $this->belongsTo(self::class, 'al_posto_di_id');
    }

    /** Carica ricoperta, per i decreti e gli avvisi. */
    public function getCaricaAttribute(): string
    {
        $c = $this->collegio;
        $chi = ['docenti' => 'dei docenti', 'ata' => 'del personale ATA', 'genitori' => 'dei genitori', 'studenti' => 'degli studenti'][$c->componente];

        return match ($c->elezione->tipo) {
            'classe' => "Rappresentante $chi nel consiglio di classe della {$c->classe->nome}",
            'istituto' => "Rappresentante $chi nel Consiglio di istituto",
            'consulta' => 'Rappresentante nella Consulta provinciale degli studenti',
            'garanzia' => "Rappresentante $chi nell'Organo di garanzia",
        };
    }
}
