<?php

namespace App\Models;

use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Certificato rilasciato dalla segreteria: dopo l'emissione non cambia più, si può solo annullare. */
class Certificato extends Model
{
    use Protocollabile, Tracciabile;

    /** Tipo => titolo stampato. */
    public const TIPI = [
        'iscrizione' => 'Certificato di iscrizione',
        'frequenza' => 'Certificato di iscrizione e frequenza',
        'esito' => 'Certificato con voti e risultato finale',
        'esame' => 'Certificato di superamento dell\'esame di Stato',
        'sostitutivo' => 'Certificato sostitutivo del diploma del primo ciclo',
        'servizio' => 'Certificato di servizio',
        'altro' => 'Altro certificato',
    ];

    public const REGISTRI = ['studio' => 'Certificati di studio', 'servizio' => 'Certificati di servizio'];

    public const USI = ['privato' => 'A un privato, in Italia', 'estero' => 'All\'estero'];

    /** Diciture dell'art. 40 del D.P.R. 445/2000: senza, il certificato è nullo. Quello sostitutivo del diploma non la porta. */
    private const DICITURE = [
        'privato' => 'Il presente certificato non può essere prodotto agli organi della pubblica amministrazione o ai privati gestori di pubblici servizi.',
        'estero' => 'Ai sensi dell\'art. 40, D.P.R. 28 dicembre 2000, n. 445, il presente certificato è rilasciato solo per l\'estero.',
    ];

    protected $table = 'certificati';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => 'encrypted', 'numero' => 'integer', 'anno' => 'integer', 'emesso_il' => 'datetime', 'annullato_il' => 'datetime', 'visibile' => 'boolean', 'firma_a_mano' => 'boolean'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emesso_da');
    }

    public function getDicituraAttribute(): ?string
    {
        return self::DICITURE[$this->uso] ?? null;
    }

    public function getNumeroCompletoAttribute(): string
    {
        return $this->numero.'/'.$this->anno;
    }

    public function getNomeFileAttribute(): string
    {
        return Str::slug('certificato '.$this->registro.' '.$this->numero.' '.$this->anno.' '.$this->intestatario).'.pdf';
    }

    /** Segreteria e dirigenza; gli interessati solo se è stato reso disponibile nel registro. */
    public function visibileA(User $u): bool
    {
        return $u->gestione() || ($this->visibile && ! $this->annullato_il && ($this->alunno_id
            ? $u->famiglia() && $u->alunniSeguiti()->contains('id', $this->alunno_id)
            : $this->user_id === $u->id));
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (array_filter(explode(' ', trim((string) $testo))) as $p) {
            $q->where(fn ($w) => $w->where('intestatario', 'like', "%$p%")->orWhere('codice_fiscale', 'like', "%$p%")->when(ctype_digit($p), fn ($x) => $x->orWhere('numero', (int) $p)));
        }
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'gettone', 'codice_fiscale', 'created_at', 'updated_at']));
    }
}
