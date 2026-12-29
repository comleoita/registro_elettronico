<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Elezioni\Candidato;
use App\Models\Elezioni\Elezione;
use App\Models\User;
use App\Services\Elezioni;
use Carbon\Carbon;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Lo stesso elettore vota da più finestre nello stesso momento, ciascuna in un processo vero. */
class ElezioniConcorrenzaTest extends TestCase
{
    public function test_un_voto_solo_anche_con_richieste_contemporanee(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Questa prova usa una copia del file SQLite.');
        }
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'voto-'.Str::random(8);
        mkdir($dir);
        // L'elezione nasce nella copia: nel database comune resterebbe aperta e disturberebbe gli altri test.
        DB::commit();
        DB::statement('VACUUM INTO ?', ["$dir/prova.sqlite"]);
        DB::beginTransaction();
        $comune = DB::getDefaultConnection();
        config(['database.connections.copia' => ['database' => "$dir/prova.sqlite"] + config('database.connections.sqlite')]);
        DB::setDefaultConnection('copia');
        $servizio = app(Elezioni::class);
        $e = $servizio->crea(['tipo' => 'classe', 'titolo' => 'Gara', 'apre' => now()->addMinute(), 'chiude' => now()->addDay()], ['studenti' => 1], [Classe::first()->id], null);
        $servizio->indici($e, User::firstWhere('username', 'dirigente'));
        // I processi usano l'ora vera: il voto è aperto da ieri a domani.
        $e->update(['apre' => Carbon::createFromTimestamp(time())->subDay(), 'chiude' => Carbon::createFromTimestamp(time())->addDay()]);
        $c = $e->collegi()->first();
        DB::table('elezioni')->where('id', $e->id)->update(['aperta_il' => now()]);
        foreach ($c->elettori()->pluck('id') as $id) {
            Candidato::create(['collegio_id' => $c->id, 'elettore_id' => $id, 'stato' => 'ammessa']);
        }
        $elettori = $c->elettori()->limit(6)->pluck('id')->join(',');
        $candidato = (string) $c->candidati()->value('id');
        DB::setDefaultConnection($comune);
        DB::purge('copia');
        file_put_contents("$dir/elettore.php", <<<'PHP'
            <?php
            [, $radice, $ids, $candidato] = $argv;
            require "$radice/vendor/autoload.php";
            $app = require "$radice/bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout = 20000');
            foreach (explode(',', $ids) as $id) {
                $x = App\Models\Elezioni\Elettore::with('collegio')->find($id)->forceFill(['ha_votato' => false]);
                echo app(App\Services\Elezioni::class)->vota($x, ['preferenze' => [$candidato]]) ? "si\n" : "no\n";
            }
            PHP);
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => "$dir/prova.sqlite", 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'TEST_TOKEN' => false];
        $processi = array_map(function () use ($dir, $env, $elettori, $candidato) {
            $p = new Process([PHP_BINARY, "$dir/elettore.php", base_path(), $elettori, $candidato], base_path(), $env, null, 90);
            $p->start();

            return $p;
        }, range(1, 5));
        $si = $no = 0;
        foreach ($processi as $p) {
            $p->wait();
            $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
            $si += substr_count($p->getOutput(), 'si');
            $no += substr_count($p->getOutput(), 'no');
        }
        $this->assertSame([6, 24], [$si, $no]);
        $this->assertSame(6, DB::connection('copia')->table('elezioni_schede')->where('collegio_id', $c->id)->count());
        $this->assertSame(6, DB::connection('copia')->table('elezioni_elettori')->where('collegio_id', $c->id)->where('ha_votato', true)->count());
        DB::purge('copia');
        $this->assertFalse(Elezione::where('titolo', 'Gara')->exists());
        (new Filesystem)->deleteDirectory($dir);
    }
}
