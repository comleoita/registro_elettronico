<?php

namespace Tests;

use App\Models\User;
use App\Support\CodiceFiscale;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;

abstract class TestCase extends BaseTestCase
{
    /** Codice fiscale inventato: ogni chiamata usa un comune diverso, che non esiste. */
    protected function fiscale(string $cognome, string $nome, string $nascita = '2010-01-01', string $sesso = 'M'): string
    {
        static $n = 899;

        return CodiceFiscale::calcola($cognome, $nome, $sesso, $nascita, 'Z'.$n--);
    }

    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DemoSeeder::class;

    /** Giovedì di lezione: la demo e i test non dipendono dal giorno in cui si eseguono. */
    protected const OGGI = '2026-12-10 10:00:00';

    protected function beforeRefreshingDatabase(): void
    {
        Carbon::setTestNow(self::OGGI);
        if (! RefreshDatabaseState::$migrated) {
            Storage::fake(); // i file creati dai dati dimostrativi non restano nell'archivio vero
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::OGGI);
        Cache::flush();
    }

    /** Ogni richiesta riparte senza i valori memorizzati con once(), come in produzione. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Once::flush();
        if ($u = auth()->user()) {
            $this->actingAs(User::find($u->id));
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function come(string $username): User
    {
        $u = User::firstWhere('username', $username);
        $this->actingAs($u);

        return $u;
    }
}
