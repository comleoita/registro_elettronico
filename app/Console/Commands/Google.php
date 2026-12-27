<?php

namespace App\Console\Commands;

use App\Enums\Ruolo;
use App\Models\User;
use App\Services\Google\Allineamento;
use App\Services\Google\Directory;
use App\Services\Notifiche;
use Illuminate\Console\Command;
use RuntimeException;

class Google extends Command
{
    protected $signature = 'registro:google';

    protected $description = 'Aggiorna unità, gruppi e account di Google Workspace, se la scuola lo ha attivato';

    public function handle(Directory $google, Allineamento $allineamento, Notifiche $notifiche): int
    {
        if (impostazione('google_ogni_notte') !== '1' || ! $google->configurata()) {
            return self::SUCCESS;
        }
        try {
            $avviso = $allineamento->daSolo();
        } catch (RuntimeException $e) {
            $avviso = 'Aggiornamento di Google non riuscito: '.$e->getMessage();
        }
        if ($avviso) {
            $notifiche->invia(User::where(['ruolo' => Ruolo::Dirigente, 'attivo' => true])->pluck('id'), 'comunicazione', 'Google Workspace', $avviso, route('impostazioni.google'));
            $this->warn($avviso);
        }

        return self::SUCCESS;
    }
}
