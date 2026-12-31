<?php

use App\Services\Installazione;
use App\Support\ModuliRegistro;
use App\Support\TipoScuola;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/Installatore.php';

$radice = dirname(__DIR__, 2);
require_once $radice.'/app/Support/ModuliRegistro.php'; // Solo per gli elenchi: Laravel qui non è ancora avviato.
require_once $radice.'/app/Support/TipoScuola.php';
$i = new Installatore($radice, __DIR__);
$e = fn ($t) => htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$post = fn (string $k, string $se = '') => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : $se;
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'");
set_time_limit(0);

$https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' && ($_SERVER['HTTPS'] ?? '') !== '';
$base = rtrim(dirname($_SERVER['SCRIPT_NAME'], 2), '/\\');
$errore = null;
$passo = 'finita';
$esito = null;
$cancellata = true;
$chiesti = is_array($_POST['moduli'] ?? null) ? array_filter($_POST['moduli'], 'is_string') : [];
$tipi = TipoScuola::TUTTI;
$tipoScuola = isset($tipi[$post('tipo_scuola')]) ? $post('tipo_scuola') : null;
$superflui = $tipoScuola ? ModuliRegistro::superflui($tipi[$tipoScuola][1]) : [];
$moduli = ModuliRegistro::completa(array_diff($chiesti, $superflui));

if (! $i->finita()) {
    $codice = $i->preparaCodice();
    $passo = hash_equals($i->lasciapassare(), (string) ($_COOKIE['installazione'] ?? '')) && $codice ? 'requisiti' : 'codice';
    $invia = $_SERVER['REQUEST_METHOD'] === 'POST' ? $post('passo') : '';
    if ($invia === 'codice') {
        if ($i->codiceGiusto($post('codice'))) {
            setcookie('installazione', $i->lasciapassare(), ['path' => $base.'/install/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
            header('Location: ./', true, 303);
            exit;
        }
        sleep(1);
        $errore = 'Il codice non è quello scritto nel file.';
    } elseif ($passo !== 'codice' && $invia !== '') {
        if (! $i->pronto()) {
            $errore = 'Prima vanno sistemati i punti segnati in rosso.';
        } elseif ($invia === 'requisiti') {
            $passo = 'scuola';
        } elseif (! $tipoScuola) {
            $passo = 'scuola';
            $errore = 'Scegli il tipo di scuola.';
        } elseif ($invia === 'scuola') {
            $passo = 'moduli';
        } elseif ($invia === 'moduli') {
            $passo = 'dati';
        } elseif ($invia === 'dati') {
            $passo = 'dati';
            $db = ['tipo' => in_array($post('tipo'), ['sqlite', 'mysql', 'mariadb'], true) ? $post('tipo') : 'sqlite', 'host' => $post('host'), 'porta' => $post('porta', '3306'), 'nome' => $post('nome_db'), 'utente' => $post('utente'), 'password' => is_string($_POST['password'] ?? null) ? $_POST['password'] : ''];
            $indirizzo = $post('indirizzo');
            if (! filter_var($indirizzo, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $indirizzo)) {
                $errore = 'Scrivi l\'indirizzo completo del registro, per esempio https://registro.scuola.edu.it';
            } elseif ($post('scuola') === '' || $post('cognome') === '' || $post('nome') === '' || max(strlen($post('scuola')), strlen($post('cognome')), strlen($post('nome'))) > 200) {
                $errore = 'Scrivi il nome della scuola, il cognome e il nome del dirigente.';
            } elseif (! preg_match('/^([A-Z0-9]{16}|\d{11})$/i', str_replace(' ', '', $post('codice_fiscale')))) {
                $errore = 'Scrivi il codice fiscale del dirigente: 16 caratteri.';
            } elseif (! $errore = $i->provaDatabase($db)) {
                try {
                    $i->scriviConfigurazione($db, $indirizzo);
                    require $radice.'/vendor/autoload.php';
                    $app = require $radice.'/bootstrap/app.php';
                    $app->make(Kernel::class)->bootstrap();
                    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                        throw new RuntimeException(trim(Artisan::output()));
                    }
                    Artisan::call('cache:clear');
                    $esito = $app->make(Installazione::class)->esegui($post('scuola'), $post('cognome'), $post('nome'), $post('codice_fiscale'), isset($_POST['sito']), $moduli, $tipoScuola);
                    $passo = 'fatto';
                    $cancellata = $i->cancella();
                    setcookie('installazione', '', ['expires' => 1, 'path' => $base.'/install/']);
                } catch (Throwable $x) {
                    error_log('Installazione del registro: '.$x);
                    $errore = 'Installazione interrotta: '.$x->getMessage().' Correggi e riprova: si riprende da dove era arrivata.';
                }
            }
        }
    }
}
$requisiti = $passo === 'requisiti' ? $i->requisiti() : [];
$passi = ['codice' => 'Codice', 'requisiti' => 'Controlli', 'scuola' => 'Scuola', 'moduli' => 'Moduli', 'dati' => 'Dati', 'fatto' => 'Fine'];
$campo = function (string $nome, string $etichetta, string $valore = '', string $altro = '', string $aiuto = '') use ($e) {
    echo '<div class="mb-3"><label class="d-block fw-semibold mb-1" for="'.$nome.'">'.$e($etichetta).'</label><input class="form-control border" id="'.$nome.'" name="'.$nome.'" value="'.$e($valore).'" '.$altro.'>'.($aiuto ? '<small class="text-secondary">'.$e($aiuto).'</small>' : '').'</div>';
};
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Installazione del registro elettronico</title>
    <link rel="stylesheet" href="../themes/bootstrap-italia/css/bootstrap-italia.min.css">
    <style>body{background:#f3f6fa}main{max-width:44rem;margin:0 auto;padding:1rem}.testa{background:#06c;color:#fff;padding:1.25rem 1rem;text-align:center}.testa h1{font-size:1.5rem;margin:0;color:#fff}.riquadro{background:#fff;border:1px solid #d9dadb;border-radius:.5rem;padding:1.5rem;margin-top:1rem}.passi{display:flex;gap:.5rem;list-style:none;padding:0;margin:1rem 0 0}.passi li{flex:1;border-top:4px solid #c5c7c9;padding-top:.35rem;font-size:.9rem;color:#455b71}.passi li[aria-current]{border-color:#06c;color:#06c;font-weight:600}.esiti{list-style:none;padding:0}.esiti li{padding:.6rem 0;border-bottom:1px solid #e6e9f2}.si,.no,.forse{display:inline-block;min-width:4.5rem;font-weight:600}.si{color:#00663a}.no{color:#b3203c}.forse{color:#7a4a00}code{word-break:break-all}label.casella{display:flex;gap:.6rem;align-items:flex-start}label.casella input{margin-top:.35rem}dialog{max-width:34rem;border:0;border-radius:.5rem;padding:1.5rem}dialog::backdrop{background:rgba(0,0,0,.5)}.mysql{display:none}form:has(#tipo option:not([value=sqlite]):checked) .mysql{display:block}</style>
</head>
<body>
<header class="testa"><h1>Installazione del registro elettronico</h1></header>
<main>
<?php if ($passo !== 'finita') { ?><ol class="passi"><?php foreach ($passi as $k => $n) { ?><li<?= $k === $passo ? ' aria-current="step"' : '' ?>><?= $e($n) ?></li><?php } ?></ol><?php } ?>
<div class="riquadro">
<?php if ($errore) { ?><div class="alert alert-danger" role="alert"><?= $e($errore) ?></div><?php } ?>
<?php if ($passo === 'finita') { ?>
    <h2 class="h4">Il registro è già configurato</h2>
    <p>Da qui non si può più modificare nulla. La cartella <code>public/install</code> si può cancellare.</p>
    <a class="btn btn-primary" href="../">Vai al registro</a>
<?php } elseif ($passo === 'codice') { ?>
    <h2 class="h4">Conferma di avere accesso al server</h2>
    <?php if (! $codice) { ?><div class="alert alert-danger">Il server web non riesce a scrivere nella cartella <code>storage/app</code>. Dagli il permesso di scrittura e ricarica la pagina.</div>
    <?php } else { ?><p>Apri sul server il file <code>storage/app/codice-installazione.txt</code> e copia qui il codice. Così nessun altro può installare il registro al posto tuo.</p>
    <form method="post"><input type="hidden" name="passo" value="codice"><?php $campo('codice', 'Codice', '', 'required autofocus autocomplete="off" spellcheck="false"'); ?><button class="btn btn-primary">Avanti</button></form><?php } ?>
<?php } elseif ($passo === 'requisiti') { ?>
    <h2 class="h4">Controlli del server</h2>
    <ul class="esiti"><?php foreach ($requisiti as $r) { ?><li><span class="<?= $r['ok'] ? 'si' : ($r['obbligatorio'] ? 'no' : 'forse') ?>"><?= $r['ok'] ? 'A posto' : ($r['obbligatorio'] ? 'Manca' : 'Avviso') ?></span> <?= $e($r['nome']) ?><?php if (! $r['ok']) { ?><br><small><?= $e($r['aiuto']) ?></small><?php } ?></li><?php } ?></ul>
    <?php if ($i->pronto()) { ?><form method="post"><input type="hidden" name="passo" value="requisiti"><button class="btn btn-primary">Avanti</button></form><?php } else { ?><a class="btn btn-primary" href="./">Ricontrolla</a><?php } ?>
<?php } elseif ($passo === 'scuola') { ?>
    <h2 class="h4">Che tipo di scuola è?</h2>
    <p>Da qui dipendono materie, indirizzi, voti o giudizi e modelli di pagella. Si può cambiare anche dopo.</p>
    <form method="post"><input type="hidden" name="passo" value="scuola">
    <?php foreach ($tipi as $k => [$nome]) { ?><label class="casella mb-3"><input type="radio" name="tipo_scuola" value="<?= $e($k) ?>" required><span><?= $e($nome) ?></span></label><?php } ?>
    <button class="btn btn-primary">Avanti</button></form>
<?php } elseif ($passo === 'moduli') { ?>
    <h2 class="h4">Che cosa vuoi usare?</h2>
    <p>Scegli che cosa usare: le spunte già messe sono quelle consigliate. Anagrafiche, circolari, riunioni, moduli per le famiglie e certificati ci sono sempre. La dirigenza può cambiare la scelta in qualsiasi momento.</p>
    <form method="post" id="scelta-moduli"><input type="hidden" name="passo" value="moduli"><input type="hidden" name="tipo_scuola" value="<?= $e($tipoScuola) ?>">
    <?php foreach (array_diff_key(ModuliRegistro::TUTTI, array_flip($superflui)) as $k => [$nome, , $testo]) {
        $altro = ModuliRegistro::RICHIEDE[$k] ?? null; ?><label class="casella mb-3"><input type="checkbox" name="moduli[]" value="<?= $e($k) ?>"<?= in_array($k, ModuliRegistro::predefiniti($tipi[$tipoScuola][1]), true) ? ' checked' : '' ?>><span><?= $e($nome) ?><?= $sviluppo = in_array($k, ModuliRegistro::IN_SVILUPPO, true) ? ' (in sviluppo)' : '' ?><br><small class="text-secondary"><?= $e($testo) ?><?= $sviluppo ? ' <strong>'.$e(ModuliRegistro::AVVISO).'</strong>' : '' ?><?= $altro ? ' '.$e('Attiva anche "'.ModuliRegistro::TUTTI[$altro][0].'", che gli serve.') : '' ?></small></span></label>
    <?php } ?>
    <button class="btn btn-primary">Avanti</button></form>
    <dialog id="avviso-protocollo" aria-labelledby="avviso-titolo"><h2 class="h5" id="avviso-titolo">Attivare <?= $e(ModuliRegistro::TUTTI['protocollo'][0]) ?>?</h2>
        <div class="alert alert-warning"><strong><?= $e(ModuliRegistro::AVVISO_PROTOCOLLO[0]) ?></strong></div><p><?= $e(ModuliRegistro::AVVISO_PROTOCOLLO[1]) ?></p>
        <button type="button" class="btn btn-outline-primary btn-sm" value="no">Lascia disattivo</button> <button type="button" class="btn btn-primary btn-sm" value="si">Attiva comunque</button></dialog>
    <script src="installa.js"></script>
<?php } elseif ($passo === 'dati') { ?>
    <form method="post"><input type="hidden" name="passo" value="dati"><input type="hidden" name="tipo_scuola" value="<?= $e($tipoScuola) ?>">
    <?php foreach ($moduli as $m) { ?><input type="hidden" name="moduli[]" value="<?= $e($m) ?>"><?php } ?>
    <h2 class="h4">Moduli</h2>
    <p><?= $moduli ? $e(implode(', ', array_map(fn ($m) => ModuliRegistro::TUTTI[$m][0], $moduli)).'.') : 'Nessuno: restano le funzioni di base.' ?><?php if ($aggiunti = array_diff($moduli, $chiesti)) { ?><br><small class="text-secondary"><?= $e('Aggiunto perché serve agli altri: '.implode(', ', array_map(fn ($m) => ModuliRegistro::TUTTI[$m][0], $aggiunti)).'.') ?></small><?php } ?></p>
    <?php if (in_array('protocollo', $moduli, true)) { ?><div class="alert alert-warning"><?= $e(ModuliRegistro::TUTTI['protocollo'][0]) ?>. <strong><?= $e(ModuliRegistro::AVVISO_PROTOCOLLO[0]) ?></strong> <?= $e(ModuliRegistro::AVVISO_PROTOCOLLO[1]) ?></div><?php } ?>
    <h2 class="h4">Scuola e dirigente</h2>
    <?php $campo('scuola', 'Nome della scuola', $post('scuola'), 'required maxlength="200"');
    $campo('cognome', 'Cognome del dirigente scolastico', $post('cognome'), 'required maxlength="100"');
    $campo('nome', 'Nome del dirigente scolastico', $post('nome'), 'required maxlength="100"', 'Il nome utente sarà nome.cognome.');
    $campo('codice_fiscale', 'Codice fiscale del dirigente scolastico', $post('codice_fiscale'), 'required maxlength="16" autocomplete="off"', 'Serve per entrare con SPID, CIE o CNS.'); ?>
    <?php if (in_array('sito', $moduli, true)) { ?><label class="casella mb-4"><input type="checkbox" name="sito" value="1"<?= isset($_POST['sito']) ? ' checked' : '' ?>><span>Metti subito in linea il sito della scuola<br><small class="text-secondary">Si può fare anche dopo.</small></span></label><?php } ?>
    <h2 class="h4">Dati di un altro registro</h2>
    <label class="casella mb-4"><input type="checkbox" name="lampschool" value="1"<?= isset($_POST['lampschool']) ? ' checked' : '' ?>><span>La scuola usava LAMPSchool e vuole portare qui i suoi dati<br><small class="text-secondary">Si fa dopo il primo accesso, dal file SQL o dal database. Si può decidere anche più avanti.</small></span></label>
    <h2 class="h4">Indirizzo e database</h2>
    <?php $campo('indirizzo', 'Indirizzo del registro', $post('indirizzo') ?: ($https ? 'https://' : 'http://').preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost').$base, 'type="url" required', 'Per l\'uso vero serve https.'); ?>
    <div class="mb-3"><label class="d-block fw-semibold mb-1" for="tipo">Database</label><select class="form-control border" id="tipo" name="tipo"><?php foreach (['sqlite' => 'SQLite: un file, senza altro da configurare', 'mysql' => 'MySQL', 'mariadb' => 'MariaDB'] as $k => $n) { ?><option value="<?= $k ?>"<?= $post('tipo') === $k ? ' selected' : '' ?>><?= $n ?></option><?php } ?></select><small class="text-secondary">SQLite va bene per prove e scuole piccole; per molte persone insieme meglio MySQL o MariaDB.</small></div>
    <div class="mysql"><?php $campo('host', 'Server del database', $post('host', '127.0.0.1'));
    $campo('porta', 'Porta', $post('porta', '3306'), 'type="number"');
    $campo('nome_db', 'Nome del database, già creato e vuoto', $post('nome_db'));
    $campo('utente', 'Utente', $post('utente'), 'autocomplete="off"');
    $campo('password', 'Password', '', 'type="password" autocomplete="new-password"'); ?></div>
    <button class="btn btn-primary">Installa</button><p class="small text-secondary mt-2 mb-0">Può servire un minuto: non chiudere la pagina.</p></form>
<?php } else { ?>
    <h2 class="h4">Il registro è pronto</h2>
    <p>Annota queste credenziali del dirigente: non saranno più mostrate. La password va cambiata al primo accesso.</p>
    <p class="fs-5">Nome utente: <strong><?= $e($esito['username']) ?></strong><br>Password temporanea: <strong><?= $e($esito['password']) ?></strong></p>
    <?php if ($cancellata) { ?><div class="alert alert-success">La procedura di installazione si è cancellata da sola.</div><?php } else { ?><div class="alert alert-warning">Cancella a mano la cartella <code>public/install</code>: il server web non ha il permesso di farlo. Intanto è comunque disattivata.</div><?php } ?>
    <p>Per avvisi, posta e operazioni automatiche, aggiungi questa riga alle operazioni pianificate del server (cron):</p>
    <p><code>* * * * * php <?= $e(realpath($radice)) ?>/artisan schedule:run</code></p>
    <?php if (isset($_POST['lampschool'])) { ?><p>Per portare i dati da LAMPSchool, dopo il primo accesso apri <strong>Impostazioni &gt; Importa da LAMPSchool</strong>.</p><?php } ?>
    <a class="btn btn-primary" href="../login">Accedi al registro</a>
<?php } ?>
</div>
</main>
</body>
</html>
