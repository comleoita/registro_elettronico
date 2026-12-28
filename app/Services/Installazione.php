<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Impostazione;
use App\Models\User;
use App\Support\ModuliRegistro;
use Database\Seeders\DatiBaseSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Dati di base e utenza del dirigente: la usano sia l'installazione grafica sia il comando registro:installa. */
class Installazione
{
    public function __construct(private Credenziali $credenziali) {}

    public function fatta(): bool
    {
        return User::where('ruolo', Ruolo::Dirigente)->exists();
    }

    /**
     * @param  list<string>|null  $moduli  codici da ModuliRegistro::TUTTI; null li accende tutti
     * @return array{username: string, password: string} la password è temporanea e si cambia al primo accesso
     */
    public function esegui(string $scuola, string $cognome, string $nome, bool $sito, ?array $moduli = null): array
    {
        if ($this->fatta()) {
            throw new RuntimeException('Il registro è già installato: esiste un dirigente scolastico.');
        }
        $password = $this->credenziali->temporanea();
        $u = DB::transaction(function () use ($scuola, $cognome, $nome, $password, $moduli) {
            (new DatiBaseSeeder)->run();
            Impostazione::scrivi('istituto_nome', $scuola);
            ModuliRegistro::scegli($moduli ?? array_keys(ModuliRegistro::TUTTI));
            Impostazione::scrivi('istituto_dirigente', "$nome $cognome");

            return User::create(['username' => $this->credenziali->username($cognome, $nome), 'cognome' => $cognome, 'nome' => $nome, 'ruolo' => Ruolo::Dirigente, 'password' => $password]);
        });
        if ($sito && ModuliRegistro::acceso('sito')) {
            app(Sito::class)->attiva(true);
        }

        return ['username' => $u->username, 'password' => $password];
    }
}
