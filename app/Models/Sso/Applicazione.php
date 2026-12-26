<?php

namespace App\Models\Sso;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Servizio esterno in cui si entra con le credenziali del registro. */
class Applicazione extends Model
{
    protected $table = 'sso_applicazioni';

    protected $guarded = ['id'];

    protected $hidden = ['segreto'];

    protected function casts(): array
    {
        return ['ritorni' => 'array', 'ruoli' => 'array', 'attiva' => 'boolean'];
    }

    public static function googleAttiva(): bool
    {
        return self::where(['tipo' => 'google', 'attiva' => true])->exists();
    }

    /** Perché questa persona non può entrare, o null se può. */
    public function rifiuto(User $u): ?string
    {
        return match (true) {
            ! in_array($u->ruolo->value, $this->ruoli, true) => "Con il tuo ruolo non è previsto l'accesso a {$this->nome}.",
            $this->tipo === 'google' && ! $u->account_scuola => 'Alla tua utenza non è ancora associato un account Google della scuola: rivolgiti alla segreteria.',
            default => null,
        };
    }
}
