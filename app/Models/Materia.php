<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Materia extends Model
{
    protected $table = 'materie';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fa_media' => 'boolean'];
    }

    public function classiConcorso(): BelongsToMany
    {
        return $this->belongsToMany(ClasseConcorso::class, 'classe_concorso_materia');
    }

    /** Tipi di attività svolte nell'ora di religione, ognuna con i propri alunni. */
    public const RELIGIONE = ['irc', 'alternativa', 'studio'];

    /** Tipi senza voto e fuori dagli scrutini. */
    public const SENZA_VOTO = ['sostegno', 'studio', 'mensa'];

    /** Voce del tempo pieno: ore di scuola coperte dagli insegnanti, senza valutazione. */
    public const MENSA = 'Mensa e ricreazione';

    public function conVoto(): bool
    {
        return ! in_array($this->tipo, self::SENZA_VOTO, true);
    }

    public function oraDiReligione(): bool
    {
        return in_array($this->tipo, self::RELIGIONE, true);
    }

    /** Tipo di ogni materia, letto una volta sola per richiesta. */
    public static function tipoDi(int $id): string
    {
        return once(fn () => self::pluck('tipo', 'id'))[$id] ?? 'ordinaria';
    }

    /** Religione e attività alternativa si valutano con un giudizio (art. 309 D.Lgs. 297/1994, art. 2 c. 7 D.Lgs. 62/2017). */
    public function aGiudizio(): bool
    {
        return in_array($this->tipo, ['irc', 'alternativa'], true);
    }
}
