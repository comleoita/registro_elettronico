<?php

namespace App\Models\Fsl;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use App\Support\Collegamento as Indirizzo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Indirizzo riservato e a scadenza con cui il legale rappresentante firma una convenzione. */
class Collegamento extends Model
{
    use Tracciabile;

    /** Dati sbagliati oltre i quali il collegamento si chiude. */
    public const TENTATIVI = 5;

    public const DURATE = [7 => '7 giorni', 15 => '15 giorni', 30 => '30 giorni', 60 => '60 giorni'];

    public const MOTIVI = ['annullato' => 'Annullato dalla scuola', 'bloccato' => 'Bloccato: troppi dati sbagliati', 'sostituito' => 'Sostituito da uno nuovo'];

    protected $table = 'fsl_collegamenti';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'impronta_token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'scade_il' => 'datetime', 'inviato_il' => 'datetime', 'confermato_il' => 'datetime', 'firmato_il' => 'datetime', 'chiuso_il' => 'datetime'];
    }

    public function convenzione(): BelongsTo
    {
        return $this->belongsTo(Convenzione::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function conToken(string $token): ?self
    {
        return static::with('convenzione.struttura')->firstWhere('impronta_token', hash('sha256', $token));
    }

    /** Si può ancora firmare. */
    public function aperto(): bool
    {
        return ! $this->chiuso_il && ! $this->firmato_il && $this->scade_il->isFuture();
    }

    public function indirizzo(): string
    {
        return Indirizzo::verso('convenzione.firma', $this->token);
    }

    public function getSituazioneAttribute(): string
    {
        return match (true) {
            $this->firmato_il !== null => 'Firmato il '.$this->firmato_il->format('d/m/Y \a\l\l\e H:i'),
            $this->chiuso_il !== null => self::MOTIVI[$this->motivo] ?? 'Chiuso',
            $this->scade_il->isPast() => 'Scaduto il '.$this->scade_il->format('d/m/Y'),
            $this->confermato_il !== null => 'Aperto dal legale rappresentante, non ancora firmato',
            default => 'In attesa',
        };
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['token', 'impronta_token', 'codice_fiscale', 'identificativo', 'percorso', 'created_at', 'updated_at']));
    }
}
