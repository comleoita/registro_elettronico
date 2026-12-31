<?php

namespace Tests\Feature;

use App\Services\Installazione;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Installatore;
use PDO;
use Tests\TestCase;

class InstallazioneTest extends TestCase
{
    private string $radice;

    private Installatore $i;

    private string|false $chiave;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chiave = getenv('APP_KEY');
        putenv('APP_KEY'); // Il server da installare non ha ancora una chiave.
        if (! is_file($file = public_path('install/Installatore.php'))) {
            $this->markTestSkipped('La procedura guidata è già stata cancellata.');
        }
        require_once $file;
        $this->radice = storage_path('framework/testing/installa-'.uniqid());
        foreach (['storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'database', 'vendor', 'public/install'] as $c) {
            File::makeDirectory("{$this->radice}/$c", 0755, true);
        }
        File::put("{$this->radice}/vendor/autoload.php", '<?php');
        File::put("{$this->radice}/.env.example", "APP_ENV=local\nAPP_KEY=\nAPP_DEBUG=true\nAPP_URL=http://localhost\nDB_CONNECTION=sqlite\n# DB_HOST=127.0.0.1\n# DB_PASSWORD=\n");
        // Gli stessi file della cartella vera: la cancellazione deve toglierli tutti.
        foreach (File::files(public_path('install')) as $f) {
            File::put("{$this->radice}/public/install/{$f->getFilename()}", '');
        }
        $this->i = new Installatore($this->radice, "{$this->radice}/public/install");
    }

    protected function tearDown(): void
    {
        isset($this->radice) && File::deleteDirectory($this->radice);
        $this->chiave !== false && putenv("APP_KEY={$this->chiave}");
        parent::tearDown();
    }

    public function test_codice_configurazione_e_cancellazione(): void
    {
        $this->assertFalse($this->i->finita());
        $this->assertFalse($this->i->codiceGiusto(''));
        $this->assertTrue($this->i->preparaCodice());
        $codice = trim(File::get("{$this->radice}/storage/app/codice-installazione.txt"));
        $this->assertFalse($this->i->codiceGiusto(substr($codice, 1)));
        $this->assertTrue($this->i->codiceGiusto(strtolower(" $codice ")));
        $this->assertTrue($this->i->pronto(), json_encode($this->i->requisiti()));

        $db = ['tipo' => 'mysql', 'host' => 'db', 'porta' => '3306', 'nome' => 'registro', 'utente' => 'u', 'password' => 'a"b$c\\d #${APP_ENV}'];
        $this->i->scriviConfigurazione($db, 'https://registro.example.it/');
        $env = Dotenv::parse(File::get("{$this->radice}/.env"));
        $this->assertSame($db['password'], $env['DB_PASSWORD']);
        $this->assertSame(['production', 'false', 'https://registro.example.it', 'true', 'db'], [$env['APP_ENV'], $env['APP_DEBUG'], $env['APP_URL'], $env['SESSION_SECURE_COOKIE'], $env['DB_HOST']]);
        $this->assertSame(32, strlen(base64_decode(substr($env['APP_KEY'], 7))));
        // Finché il codice c'è si può riprendere, e la chiave resta la stessa.
        $this->assertFalse($this->i->finita());
        $this->i->scriviConfigurazione(['tipo' => 'sqlite'] + $db, 'http://localhost');
        $this->assertSame($env['APP_KEY'], Dotenv::parse(File::get("{$this->radice}/.env"))['APP_KEY']);

        $this->assertTrue($this->i->cancella());
        $this->assertDirectoryDoesNotExist("{$this->radice}/public/install");
        $this->assertTrue($this->i->finita());
    }

    public function test_non_tocca_un_registro_gia_installato_o_un_altro_database(): void
    {
        File::put("{$this->radice}/.env", 'APP_KEY=base64:abc');
        $this->assertTrue($this->i->finita());
        File::delete("{$this->radice}/.env");
        $this->assertNull($this->i->provaDatabase(['tipo' => 'sqlite']));
        $pdo = new PDO("sqlite:{$this->radice}/database/database.sqlite");
        $pdo->exec('create table altro (id int)');
        $this->assertStringContainsString('altro programma', $this->i->provaDatabase(['tipo' => 'sqlite']));
        $pdo->exec("create table migrations (id int); create table users (ruolo text); insert into users values ('dirigente')");
        $this->assertStringContainsString('già un registro', $this->i->provaDatabase(['tipo' => 'sqlite']));
        $this->assertNotNull($this->i->provaDatabase(['tipo' => 'mysql', 'host' => 'a;b', 'porta' => 1, 'nome' => 'x', 'utente' => '', 'password' => '']));
        $pdo = null;
        // I dati dimostrativi hanno già un dirigente.
        $this->expectExceptionMessage('già installato');
        app(Installazione::class)->esegui('Scuola', 'Rossi', 'Ada', 'RSSDAA80A41H501Y', false);
    }
}
