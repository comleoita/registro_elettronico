<?php

namespace App\Http\Controllers;

use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Services\Cloudflare;
use App\Services\Dominio;
use App\Services\Minisiti;
use App\Services\Sito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Dominio della scuola: riconosce chi gestisce il DNS e, se è Cloudflare, crea i record dopo una conferma. Solo il dirigente. */
class DominioController extends Controller
{
    /** Il token resta cifrato nella sessione per questi minuti, poi si butta: non si salva mai nel database delle impostazioni. */
    private const MINUTI = 10;

    public function __construct(private Dominio $dominio, private Cloudflare $cloudflare) {}

    public function index()
    {
        $zona = impostazione('dominio_scuola');

        return view('impostazioni.dominio', [
            'zona' => $zona, 'proposto' => $this->dominio->proposto(), 'dns' => $zona ? $this->dominio->gestione($zona) : null, 'record' => $this->record(),
            'nuovo' => Dominio::principale(), 'altri' => Dominio::altri(), 'sitoAttivo' => app(Sito::class)->attivo(),
            'locale' => ! Dominio::valido(Minisiti::hostPrincipale()), 'principale' => Minisiti::hostPrincipale(), 'noti' => (bool) config('sito.host'),
        ]);
    }

    public function cerca(Request $request)
    {
        $nome = trim((string) preg_replace('#^https?://|[/:?].*$#', '', strtolower(trim($request->string('dominio')))), '.');
        if (! Dominio::valido($nome)) {
            throw ValidationException::withMessages(['dominio' => 'Scrivi solo il dominio, per esempio scuola.edu.it.']);
        }
        $dns = $this->dominio->gestione($nome, true);
        if (! $dns['zona']) {
            throw ValidationException::withMessages(['dominio' => "Il DNS non conosce $nome: controlla come è scritto."]);
        }
        $zona = $dns['zona'];
        if ($zona !== impostazione('dominio_scuola')) {
            $sito = app(Sito::class)->attivo();
            $this->scrivi(['dominio_scuola' => $zona, 'dominio_sito' => $sito ? '1' : '0', 'dominio_registro' => $this->dominio->registro($zona, $sito), 'dominio_ip' => $this->dominio->indirizzoServer(), 'dominio_minisiti' => '1', 'dominio_cns' => '0', 'dominio_pronto' => '0']);
        }
        $this->dimenticaToken($request);

        return $this->fatto($dns['cloudflare'] ? "$zona è su Cloudflare: qui sotto trovi la configurazione consigliata." : "$zona non è su Cloudflare: qui sotto trovi i record da creare a mano.", 'impostazioni.dominio');
    }

    public function salva(Request $request)
    {
        $zona = $this->zona();
        $request->merge(['registro' => strtolower(trim($request->string('registro')))]);
        $d = $request->validate([
            'registro' => ['required', 'string', fn ($a, $v, $no) => Dominio::valido($v) && ($v === $zona || str_ends_with($v, ".$zona")) ? null : $no("L'indirizzo deve finire con $zona.")],
            'ip' => ['required', 'string', fn ($a, $v, $no) => Dominio::pubblico($v) ? null : $no('Serve l\'indirizzo IPv4 pubblico del server, per esempio 203.0.114.10.')],
        ], attributes: ['registro' => 'indirizzo del registro', 'ip' => 'indirizzo IP']);
        $prima = $this->record();
        $this->scrivi(['dominio_registro' => $d['registro'], 'dominio_ip' => $d['ip'], 'dominio_sito' => $request->boolean('sito') ? '1' : '0', 'dominio_minisiti' => $request->boolean('minisiti') ? '1' : '0', 'dominio_cns' => $request->boolean('cns') ? '1' : '0']);
        if ($prima !== $this->record()) {
            Impostazione::scrivi('dominio_pronto', '0');
        }

        return $this->fatto('Record aggiornati.', 'impostazioni.dominio');
    }

    /** Controlla il token e lo tiene da parte per la conferma. */
    public function collega(Request $request)
    {
        $token = trim((string) $request->input('token'));
        if (! preg_match(Cloudflare::TOKEN, $token)) {
            throw ValidationException::withMessages(['token' => 'Il token non è completo: copialo di nuovo dalla pagina di Cloudflare.']);
        }
        if (! $this->record() || ! $this->dominio->gestione($this->zona())['cloudflare']) {
            throw ValidationException::withMessages(['token' => 'Prima controlla il dominio e salva i record qui sopra.']);
        }
        try {
            $id = $this->cloudflare->zona($token, $this->zona());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['token' => $e->getMessage()]);
        }
        $request->session()->put('dominio.cloudflare', ['token' => Crypt::encryptString($token), 'id' => $id, 'zona' => $this->zona(), 'fino' => now()->addMinutes(self::MINUTI)->getTimestamp()]);

        return redirect()->route('impostazioni.dominio.conferma');
    }

    public function conferma(Request $request)
    {
        if (! $c = $this->collegamento($request)) {
            return $this->scaduto();
        }
        try {
            $piano = $this->cloudflare->confronta($c['token'], $c['id'], $this->record());
        } catch (RuntimeException $e) {
            $this->dimenticaToken($request);

            return redirect()->route('impostazioni.dominio')->withErrors(['token' => $e->getMessage()]);
        }

        return view('impostazioni.dominio-conferma', $piano + ['zona' => $c['zona']]);
    }

    public function applica(Request $request)
    {
        if (! $c = $this->collegamento($request)) {
            return $this->scaduto();
        }
        $scelti = array_filter((array) $request->input('sostituisci', []), 'is_string');
        $visti = array_filter((array) $request->input('crea', []), 'is_string');
        $fatti = $saltati = [];
        $errore = null;
        try {
            // Si rilegge tutto: fra l'anteprima e la conferma qualcuno può aver cambiato i record.
            foreach ($this->cloudflare->confronta($c['token'], $c['id'], $this->record())['record'] as $r) {
                if ($r['stato'] === 'presente') {
                    continue;
                }
                if (($r['stato'] === 'crea' && in_array($r['nome'], $visti, true)) || ($r['stato'] === 'cambia' && in_array($r['chiave'], $scelti, true))) {
                    $this->cloudflare->scrivi($c['token'], $c['id'], $r);
                    $fatti[] = $r['nome'];
                } else {
                    $saltati[] = $r['nome'];
                }
            }
        } catch (RuntimeException $e) {
            $errore = $e->getMessage();
        }
        $this->dimenticaToken($request);
        if ($fatti) {
            LogAttivita::scrivi('sicurezza', null, ['evento' => 'record DNS su Cloudflare', 'dominio' => $c['zona'], 'record' => $fatti]);
        }
        $r = redirect()->route('impostazioni.dominio');
        $testo = $fatti ? 'Creati o aggiornati su Cloudflare: '.implode(', ', $fatti).'.' : ($saltati || $errore ? null : 'Su Cloudflare era già tutto a posto.');
        if (! $errore && ! $saltati) {
            $this->pronto();
        }
        $r = $testo ? $r->with('ok', $testo.' Ora puoi eliminare il token su Cloudflare: il registro non lo ha conservato.') : $r;

        return $errore || $saltati ? $r->withErrors(array_filter(['cloudflare' => $errore, 'saltati' => $saltati ? 'Non modificati: '.implode(', ', $saltati).'.' : null])) : $r;
    }

    /** Chiede al DNS se i record rispondono: vale anche per chi li ha creati a mano. */
    public function verifica()
    {
        $esiti = $this->dominio->pronti($this->record());
        $mancano = array_keys(array_filter($esiti, fn ($x) => ! $x));
        if (! $esiti || $mancano) {
            return back()->withErrors(['dns' => $esiti ? 'Non portano ancora al server: '.implode(', ', $mancano).'. Un record appena creato può richiedere qualche minuto, a volte qualche ora.' : 'Prima salva i record.']);
        }
        $this->pronto();

        return $this->fatto('Il DNS è a posto: tutti i nomi portano al server.');
    }

    /** Da qui ogni minisito ha già il suo indirizzo, senza altri record. */
    private function pronto(): void
    {
        if (impostazione('dominio_pronto') !== '1') {
            Impostazione::scrivi('dominio_pronto', '1');
            app(Minisiti::class)->assegnaIndirizzi();
        }
    }

    private function record(): array
    {
        $ip = impostazione('dominio_ip');

        return $ip && impostazione('dominio_scuola') ? $this->dominio->record($this->zona(), impostazione('dominio_registro'), $ip, impostazione('dominio_minisiti') === '1', impostazione('dominio_cns') === '1', impostazione('dominio_sito') === '1') : [];
    }

    private function zona(): string
    {
        return impostazione('dominio_scuola') ?? throw ValidationException::withMessages(['dominio' => 'Prima controlla il dominio.']);
    }

    /** @return array{token: string, id: string, zona: string}|null */
    private function collegamento(Request $request): ?array
    {
        $c = $request->session()->get('dominio.cloudflare');
        if (! $c || $c['fino'] < now()->getTimestamp() || $c['zona'] !== impostazione('dominio_scuola')) {
            $this->dimenticaToken($request);

            return null;
        }

        return ['token' => Crypt::decryptString($c['token'])] + $c;
    }

    private function dimenticaToken(Request $request): void
    {
        $request->session()->forget('dominio.cloudflare');
    }

    private function scaduto()
    {
        return redirect()->route('impostazioni.dominio')->withErrors(['token' => 'Il collegamento con Cloudflare è scaduto: incolla di nuovo il token.']);
    }

    private function scrivi(array $x): void
    {
        foreach ($x as $k => $v) {
            Impostazione::scrivi($k, $v);
        }
    }
}
