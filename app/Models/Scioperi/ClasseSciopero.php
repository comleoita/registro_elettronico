<?php

namespace App\Models\Scioperi;

use App\Models\Classe;
use App\Models\VariazioneOrario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Che cosa farà una classe quel giorno, secondo il dirigente. */
class ClasseSciopero extends Model
{
    public const DECISIONI = ['regolare' => 'Lezioni regolari', 'entrata' => 'Entra più tardi', 'uscita' => 'Esce prima', 'sospesa' => 'Lezioni sospese'];

    protected $table = 'sciopero_classi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ora' => 'integer'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function variazione(): BelongsTo
    {
        return $this->belongsTo(VariazioneOrario::class);
    }

    public function getTestoAttribute(): string
    {
        return match ($this->decisione) {
            'entrata' => "Entrata alla {$this->ora}ª ora",
            'uscita' => "Uscita dopo la {$this->ora}ª ora",
            default => self::DECISIONI[$this->decisione],
        };
    }
}
