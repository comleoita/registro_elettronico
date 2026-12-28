<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Support\GrigliaVoti;
use App\Support\Valutazione;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voto extends Model
{
    use Tracciabile;

    protected $table = 'voti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'valore' => 'float', 'peso' => 'integer', 'colonna' => 'integer', 'recuperato' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $v) {
            // Un voto spostato in un altro periodo o tipo cambia anche colonna.
            $spostato = $v->exists && ($v->isDirty('tipo') || ($v->isDirty('data') && Periodo::per($v->getOriginal('data'))?->id !== Periodo::per($v->data)?->id));
            if ($v->colonna === null || $spostato) {
                $v->colonna = GrigliaVoti::libera($v);
            }
        });
    }

    /** Voti degli studenti della classe, compresi quelli presi nello stesso anno in un'altra classe prima di un trasferimento. */
    public function scopePerClasse(Builder $q, Classe $c): void
    {
        $q->whereIn('classe_id', $c->dellAnno())
            ->where(fn ($w) => $w->where('classe_id', $c->id)->orWhereIn('alunno_id', Iscrizione::where('classe_id', $c->id)->whereNull('al')->select('alunno_id')));
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function getTestoAttribute(): string
    {
        return $this->codice ?? ($this->aGiudizio() ? Valutazione::finale(Valutazione::arrotonda($this->valore), $this->classe->ordine, Materia::tipoDi($this->materia_id)) : Valutazione::formatta($this->valore, $this->classe->ordine));
    }

    /** Vero se si sceglie un giudizio da un elenco invece di scrivere un voto. */
    public function aGiudizio(): bool
    {
        return ! isset(Valutazione::scala($this->classe->ordine, Materia::tipoDi($this->materia_id))[1]);
    }

    /** Valore da proporre quando si corregge il voto. */
    public function getDaCorreggereAttribute(): string
    {
        return $this->codice ?? ($this->aGiudizio() ? (string) max(5, min(10, Valutazione::arrotonda($this->valore))) : $this->testo);
    }

    /** Giorni dall'inserimento entro cui il docente può correggere un voto: li decide il dirigente. */
    public static function giorniModifica(): int
    {
        return (int) impostazione('voti_giorni_modifica', (string) config('registro.giorni_modifica_voti'));
    }

    public function neiTermini(): bool
    {
        return $this->created_at === null || $this->created_at->copy()->addDays(self::giorniModifica())->endOfDay()->isFuture();
    }

    /** Valori per la finestra di modifica. */
    public function perModale(): array
    {
        return ['azione' => route('voti.update', $this), 'titolo' => 'Voto di '.$this->alunno->nominativo, 'campi' => [
            'voto' => $this->da_correggere, 'data' => $this->data->format('Y-m-d'), 'tipo' => $this->tipo,
            'peso' => $this->peso, 'descrizione' => $this->descrizione, 'commento' => $this->commento, 'nota_interna' => $this->nota_interna, 'recuperato' => $this->recuperato,
        ]];
    }

    /** Classe CSS del distintivo: verde da 6 in su, rosso sotto, grigio per i codici. */
    public function getColoreAttribute(): string
    {
        return $this->valore === null ? 'secondary' : (Valutazione::insufficiente($this->valore, $this->classe->ordine, Materia::tipoDi($this->materia_id)) ? 'danger' : 'success');
    }
}
