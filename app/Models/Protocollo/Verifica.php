<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Esito del controllo delle firme digitali su un file protocollato. */
class Verifica extends Model
{
    public const ESITI = ['valida' => 'Firma valida', 'dubbia' => 'Firma integra, da controllare', 'non_valida' => 'Firma non valida', 'nessuna' => 'Senza firma digitale'];

    protected $table = 'protocollo_verifiche';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['firme' => 'array', 'verificata_il' => 'datetime'];
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class);
    }

    /** Che cosa non torna in una firma, in parole semplici. @return list<string> */
    public static function dubbi(array $f, ?Carbon $quando = null): array
    {
        $quando ??= now();

        return array_values(array_filter([
            $f['qualificata'] ? null : 'certificato non qualificato o certificatore non riconosciuto da AgID',
            $f['al'] < $quando->timestamp ? 'certificato scaduto il '.Carbon::createFromTimestamp($f['al'], config('app.timezone'))->format('d/m/Y') : null,
            $f['dal'] > $quando->timestamp ? 'certificato non ancora valido' : null,
            $f['revoca'] === 'revocato' ? 'certificato revocato' : null,
            $f['qualificata'] && $f['revoca'] === 'ignoto' ? 'revoca non controllata: il certificatore non ha risposto' : null,
        ]));
    }
}
