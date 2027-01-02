<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Più operatori insieme, ciascuno in un processo vero, sullo stesso database. */
class ProtocolloConcorrenzaTest extends TestCase
{
    public function test_nessun_doppione_e_nessun_buco_con_richieste_contemporanee(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Questa prova usa una copia del file SQLite.');
        }
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'prot-'.Str::random(8);
        mkdir($dir);
        $db = "$dir/prova.sqlite";
        $gia = (int) DB::table('protocollo_registrazioni')->max('numero');
        // Copia del database già pronto di questo processo.
        DB::commit();
        DB::statement('VACUUM INTO ?', [$db]);
        DB::beginTransaction();
        file_put_contents("$dir/operatore.php", <<<'PHP'
            <?php
            [, $radice, $chi, $quante, $giorno] = $argv;
            require "$radice/vendor/autoload.php";
            $app = require "$radice/bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            config(['filesystems.disks.local.root' => __DIR__.'/file']);
            // Stesso giorno del test, con l'ora che scorre: i numeri ripartono da 1 a ogni anno.
            Illuminate\Support\Carbon::setTestNow(fn ($ora) => $ora->setDateFrom($giorno));
            Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout = 20000');
            for ($i = 0; $i < $quante; $i++) {
                $chiave = $i === 0 ? ['chiave' => 'stesso-documento'] : [];
                $r = app(App\Services\Protocollo::class)->registra('interno', "Documento $chi-$i", [['nome' => 'a.txt', 'contenuto' => "$chi-$i"]], $chiave);
                echo $r->numero, "\n";
            }
            PHP);
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $db, 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'sync', 'TEST_TOKEN' => false];
        $processi = array_map(function ($n) use ($dir, $env) {
            $p = new Process([PHP_BINARY, "$dir/operatore.php", base_path(), (string) $n, '8', today()->format('Y-m-d')], base_path(), $env, null, 90);
            $p->start();

            return $p;
        }, range(1, 5));
        $numeri = [];
        foreach ($processi as $p) {
            $p->wait();
            // Con il gestore degli errori di Laravel il codice di uscita resta 0: conta anche il testo.
            $this->assertSame([0, ''], [$p->getExitCode(), $p->getErrorOutput()], $p->getOutput());
            preg_match_all('/^\d+$/m', $p->getOutput(), $m);
            $numeri[] = array_map('intval', $m[0]);
        }
        // Il primo documento è lo stesso per tutti: un solo numero, gli altri tutti diversi.
        $this->assertCount(1, array_unique(array_column($numeri, 0)));
        $unici = array_unique(array_merge(...$numeri));
        sort($unici);
        $this->assertSame(range($gia + 1, $gia + 5 * 7 + 1), $unici);
        config(['database.connections.copia' => ['driver' => 'sqlite', 'database' => $db]]);
        $this->assertSame([$gia + 36, $gia + 36], [DB::connection('copia')->table('protocollo_registrazioni')->count(), (int) DB::connection('copia')->table('protocollo_contatori')->where('registro', 'protocollo')->value('ultimo')]);
        DB::purge('copia');
        (new Filesystem)->deleteDirectory($dir);
    }
}
