<?php

namespace App\Models\Protocollo;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Come si protocolla un tipo di documento del registro. Nel database ci sono solo le scelte diverse da quelle iniziali. */
class Regola extends Model
{
    use Tracciabile;

    protected $table = 'protocollo_regole';

    protected $primaryKey = 'tipo';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['fascicola' => 'boolean', 'riservata' => 'boolean'];
    }

    public function voce(): BelongsTo
    {
        return $this->belongsTo(Voce::class);
    }

    public static function per(string $tipo): self
    {
        return self::with('voce')->find($tipo) ?? self::iniziale($tipo);
    }

    /** @return Collection<string, self> */
    public static function tutte(): Collection
    {
        $scelte = self::with('voce')->get()->keyBy('tipo');

        return collect(config('protocollo.tipi'))->map(fn ($t, $tipo) => $scelte[$tipo] ?? self::iniziale($tipo));
    }

    private static function iniziale(string $tipo): self
    {
        $t = config("protocollo.tipi.$tipo");
        abort_unless($t, 404);
        $voce = Voce::trova($t['voce']);

        return (new self(['tipo' => $tipo, 'modo' => $t['modo'], 'voce_id' => $voce?->id, 'fascicola' => true, 'riservata' => $t['riservata'] ?? false]))->setRelation('voce', $voce);
    }
}
