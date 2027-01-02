<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Enums\Ruolo;
use App\Http\Middleware\ControllaUtente;
use App\Models\Concerns\ConAnagrafica;
use App\Models\Concerns\HaPermessi;
use App\Models\Concerns\Tracciabile;
use App\Services\Api\Dispositivi;
use FirmaTessera\Contratti\Firmatario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements Firmatario
{
    use ConAnagrafica, HaPermessi, Tracciabile;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'codice_fiscale', 'sesso', 'data_nascita', 'luogo_nascita', 'provincia_nascita', 'indirizzo', 'cap', 'comune', 'provincia', 'telefono', 'cellulare', 'foto'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'ruolo' => Ruolo::class, 'attivo' => 'boolean', 'cambio_password' => 'boolean', 'ultimo_accesso' => 'datetime', 'email_verificata_il' => 'datetime', 'data_nascita' => Giorno::class];
    }

    protected static function booted(): void
    {
        // Un indirizzo cambiato da altri va confermato di nuovo prima di riceverci qualcosa.
        static::updating(function (self $u) {
            if ($u->isDirty('email') && ! $u->isDirty('email_verificata_il')) {
                $u->email_verificata_il = null;
            }
        });
        // Con una nuova password o senza utenza anche le app vanno scollegate, come le sessioni.
        static::updated(function (self $u) {
            if ($u->wasChanged('password') || ($u->wasChanged('attivo') && ! $u->attivo)) {
                app(Dispositivi::class)->revocaUtente($u, $u->attivo ? 'La password è cambiata.' : 'Utenza disattivata.');
            }
        });
    }

    public function getNominativoAttribute(): string
    {
        return $this->cognome.' '.$this->nome;
    }

    public function docente(): HasOne
    {
        return $this->hasOne(Docente::class);
    }

    public function alunno(): HasOne
    {
        return $this->hasOne(Alunno::class);
    }

    /** Codice fiscale dell'utenza o, se manca, quello scritto in anagrafica. */
    public function fiscale(): ?string
    {
        return ($this->codice_fiscale ?: $this->docente?->codice_fiscale ?: $this->alunno?->codice_fiscale ?: $this->genitore?->codice_fiscale) ?: null;
    }

    /** Codice fiscale con cui si riconosce la firma digitale. */
    public function codiceFiscaleFirma(): ?string
    {
        return $this->fiscale();
    }

    public function nomeFirma(): string
    {
        return $this->nominativo;
    }

    public function puoFirmare(): bool
    {
        return $this->personale() && ControllaUtente::bloccato($this) === null;
    }

    /** Altre utenze attive della stessa persona, per esempio docente e genitore: hanno lo stesso codice fiscale. */
    public function altriProfili(): Collection
    {
        return $this->codice_fiscale ? self::whereRaw('lower(codice_fiscale) = ?', [mb_strtolower($this->codice_fiscale)])->whereKeyNot($this->id)->where('attivo', true)->orderBy('id')->get() : new Collection;
    }

    public function genitore(): HasOne
    {
        return $this->hasOne(Genitore::class);
    }

    public function circolari(): BelongsToMany
    {
        return $this->belongsToMany(Circolare::class, 'circolare_utente')->withPivot('letta_il', 'confermata_il', 'adesione');
    }

    /** Il dirigente e chi ha ricevuto da lui l'incarico per gli scioperi. */
    public function scopeGestoriScioperi(Builder $q): void
    {
        $q->where('attivo', true)->where(fn ($w) => $w->where('ruolo', Ruolo::Dirigente)->orWhereIn('id', Incarico::attivi()->where('tipo', 'scioperi')->select('user_id')));
    }
}
