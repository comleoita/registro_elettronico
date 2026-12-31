<?php

namespace App\Models\Corsi;

use App\Casts\Formattato;
use App\Models\Materia;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Domanda di un quiz o dell'archivio. In "dati" ci sono anche le risposte giuste: allo studente si passa
 * soltanto ciò che restituisce perStudente(), mai il modello intero.
 */
class Domanda extends Model
{
    public const TIPI = ['scelta' => 'Scelta singola', 'multipla' => 'Scelta multipla', 'vf' => 'Vero o falso', 'breve' => 'Risposta breve', 'numerica' => 'Numerica', 'abbina' => 'Abbinamento', 'aperta' => 'Aperta'];

    protected $table = 'corso_domande';

    protected $guarded = ['id'];

    protected $hidden = ['dati', 'spiegazione'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'dati' => 'array', 'punti' => 'float', 'condivisa' => 'boolean'];
    }

    public function elemento(): BelongsTo
    {
        return $this->belongsTo(Elemento::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getBreveAttribute(): string
    {
        return mb_strimwidth(trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>'], ' ', $this->testo)))) ?: 'Domanda con immagine', 0, 140, '…');
    }

    /** Archivio di un docente: le sue domande e quelle condivise dai colleghi delle stesse materie. */
    public function scopeArchivio(Builder $q, User $u): void
    {
        $q->whereNull('elemento_id')->where(fn ($w) => $w->where('user_id', $u->id)
            ->orWhere(fn ($x) => $x->where('condivisa', true)->whereIn('materia_id', $u->cattedreAttive()->pluck('materia_id')->unique())));
    }

    /** Serve per le immagini nel testo: lo studente le apre solo dopo aver iniziato il quiz. */
    public function vede(User $u): bool
    {
        if (! $this->elemento) {
            return $u->conduceCorsi() && self::archivio($u)->whereKey($this->id)->exists();
        }

        return $u->famiglia()
            ? $u->alunno && $this->elemento->assegnatoA($u->alunno) && $this->elemento->tentativi()->where('alunno_id', $u->alunno->id)->exists()
            : $this->elemento->vede($u);
    }

    public function chiusa(): bool
    {
        return $this->tipo !== 'aperta';
    }
}
