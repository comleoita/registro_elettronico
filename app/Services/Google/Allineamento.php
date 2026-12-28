<?php

namespace App\Services\Google;

use App\Enums\Ruolo;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Google\Azione;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\Credenziali;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Porta in Google Workspace classi, docenti e ATA del registro: unità organizzative e gruppi. Mai i genitori.
 *
 * Non elimina né sospende account, non tocca gli amministratori e cambia solo i gruppi creati da qui.
 * Dai gruppi toglie solo persone che sono nel registro: chi è stato aggiunto a mano resta.
 */
class Allineamento
{
    public const FIRMA = 'Gestito dal registro elettronico.';

    public function __construct(private Directory $google, private Credenziali $credenziali) {}

    private static function indirizzo(string $nome): string
    {
        return $nome.'@'.impostazione('sso_dominio');
    }

    /**
     * Situazione voluta: chi c'è, in quale unità e in quali gruppi.
     *
     * @return array{persone: Collection, unita: Collection, gruppi: array<string, array{nome: string, membri: list<string>}>, senza: Collection}
     */
    public function voluto(): array
    {
        $radice = rtrim('/'.trim((string) impostazione('google_unita', ''), '/'), '/');
        $utenti = User::with(['docente.contratti', 'alunno.iscrizioneCorrente.classe'])->where('attivo', true)->whereIn('ruolo', [Ruolo::Studente, Ruolo::Docente, Ruolo::Vicedirigente, Ruolo::Segreteria, Ruolo::Ata])->get()
            ->filter(fn ($u) => match ($u->ruolo) {
                Ruolo::Studente => (bool) $u->alunno?->classe, Ruolo::Segreteria, Ruolo::Ata => true, default => $u->docente && $u->docente->inServizio()
            });
        [$con, $senza] = $utenti->partition(fn ($u) => filled($u->account_scuola));
        $classi = Classe::correnti()->get();
        $doppie = $classi->countBy(fn ($c) => $c->anno.$c->sezione);
        $sigla = $classi->mapWithKeys(fn ($c) => [$c->id => $c->anno.$c->sezione.($doppie[$c->anno.$c->sezione] > 1 ? '-'.$c->id : '')]);
        $persone = $con->mapWithKeys(fn ($u) => [Str::lower($u->account_scuola) => ['nome' => $u->nome, 'cognome' => $u->cognome, 'unita' => $radice.match ($u->ruolo) {
            Ruolo::Studente => '/Studenti/'.$sigla[$u->alunno->classe->id], Ruolo::Segreteria, Ruolo::Ata => '/ATA', default => '/Docenti'
        }, 'ruolo' => $u->ruolo, 'classe' => $u->alunno?->classe?->id, 'docente' => $u->docente?->id]]);

        $gruppi = [];
        $gruppo = function (string $nome, string $titolo, Collection $membri) use (&$gruppi) {
            $gruppi[self::indirizzo($nome)] = ['nome' => $titolo, 'membri' => $membri->keys()->sort()->values()->all()];
        };
        $gruppo('studenti', 'Studenti', $persone->where('ruolo', Ruolo::Studente));
        $gruppo('docenti', 'Docenti', $persone->whereNotNull('docente'));
        $gruppo('ata', 'Personale ATA', $persone->whereIn('ruolo', [Ruolo::Segreteria, Ruolo::Ata]));
        $consigli = Cattedra::valideIl()->with(['sostituzioni' => fn ($q) => $q->valideIl()])->whereIn('classe_id', $classi->pluck('id'))->get()->groupBy('classe_id')
            ->map(fn ($g) => $g->flatMap(fn ($c) => [$c->docente_id, ...$c->sostituzioni->pluck('supplente_id')])->filter()->unique());
        foreach ($classi as $c) {
            $s = Str::slug($sigla[$c->id]);
            $gruppo("studenti.$s", "Studenti {$c->nome}", $persone->where('classe', $c->id));
            $gruppo("docenti.$s", "Docenti {$c->nome}", $persone->whereNotNull('docente')->whereIn('docente', $consigli[$c->id] ?? []));
        }
        // Ogni unità dopo quella che la contiene.
        $unita = $persone->pluck('unita')->unique()->flatMap(function ($u) {
            $parti = explode('/', trim($u, '/'));

            return array_map(fn ($n) => '/'.implode('/', array_slice($parti, 0, $n)), range(1, count($parti)));
        })->unique()->sortBy(fn ($u) => substr_count($u, '/').$u)->values();

        return ['persone' => $persone, 'unita' => $unita, 'gruppi' => $gruppi, 'senza' => $senza];
    }

    /** Confronta registro e Google e prepara le modifiche, senza farne nessuna. @return array{azioni: int, avvisi: list<string>} */
    public function calcola(): array
    {
        if (! $this->google->configurata()) {
            throw new RuntimeException('Completa prima il collegamento con Google.');
        }
        set_time_limit(300);
        $v = $this->voluto();
        $account = collect($this->google->elenco('users', 'users', ['customer' => 'my_customer', 'maxResults' => 500, 'projection' => 'basic']))->keyBy(fn ($x) => Str::lower($x['primaryEmail']));
        $unita = collect($this->google->elenco('customer/my_customer/orgunits', 'organizationUnits', ['type' => 'all']))->pluck('orgUnitPath')->map(fn ($x) => Str::lower($x))->flip();
        $gruppi = collect($this->google->elenco('groups', 'groups', ['customer' => 'my_customer', 'maxResults' => 200]))->keyBy(fn ($x) => Str::lower($x['email']));
        $azioni = $avvisi = [];
        $aggiungi = function (string $tipo, string $testo, array $dati) use (&$azioni) {
            $azioni[] = ['tipo' => $tipo, 'testo' => Str::limit($testo, 290), 'dati' => json_encode($dati), 'stato' => 'da_fare', 'created_at' => now(), 'updated_at' => now()];
        };
        foreach ($v['unita'] as $u) {
            $unita->has(Str::lower($u)) || $aggiungi('unita', $u, ['nome' => basename($u), 'in' => dirname($u) === '\\' ? '/' : dirname($u)]);
        }
        $crea = impostazione('google_crea') === '1';
        $mancanti = $sospesi = [];
        foreach ($v['persone'] as $email => $p) {
            $g = $account[$email] ?? null;
            if (! $g) {
                $crea ? $aggiungi('account', "{$p['cognome']} {$p['nome']}: $email in {$p['unita']}", ['email' => $email, 'nome' => $p['nome'], 'cognome' => $p['cognome'], 'unita' => $p['unita']]) : $mancanti[$email] = true;

                continue;
            }
            if (! empty($g['suspended'])) {
                $sospesi[] = $email;
            }
            if (impostazione('google_sposta', '1') === '1' && empty($g['isAdmin']) && empty($g['isDelegatedAdmin']) && Str::lower($g['orgUnitPath'] ?? '/') !== Str::lower($p['unita'])) {
                $aggiungi('sposta', "$email: da ".($g['orgUnitPath'] ?? '/')." a {$p['unita']}", ['email' => $email, 'unita' => $p['unita']]);
            }
        }
        $registro = User::whereNotNull('account_scuola')->pluck('account_scuola')->map(fn ($x) => Str::lower($x))->flip();
        foreach ($v['gruppi'] as $email => $g) {
            $esiste = $gruppi[$email] ?? null;
            if ($esiste && ! str_contains((string) ($esiste['description'] ?? ''), self::FIRMA)) {
                $avvisi[] = "Il gruppo $email esiste già e non è stato creato da qui: non viene toccato.";

                continue;
            }
            $esiste || $aggiungi('gruppo', "{$g['nome']}: $email", ['email' => $email, 'nome' => $g['nome']]);
            $this->membri($email, array_values(array_filter($g['membri'], fn ($m) => ! isset($mancanti[$m]))), (bool) $esiste, $registro, $aggiungi);
        }
        // Gruppi di classi che non ci sono più: si svuotano, senza eliminarli.
        foreach ($gruppi->filter(fn ($g, $email) => ! isset($v['gruppi'][$email]) && str_contains((string) ($g['description'] ?? ''), self::FIRMA)) as $email => $g) {
            $this->membri($email, [], true, $registro, $aggiungi);
        }
        if ($v['senza']->isNotEmpty()) {
            $avvisi[] = "{$v['senza']->count()} persone non hanno un account associato: completali in Servizi collegati.";
        }
        if ($mancanti) {
            $avvisi[] = count($mancanti).' account associati non esistono in Google, per esempio '.implode(', ', array_slice(array_keys($mancanti), 0, 3)).'. Creali in Google oppure attiva "Crea gli account che mancano".';
        }
        if ($sospesi) {
            $avvisi[] = count($sospesi).' account sono sospesi in Google, per esempio '.implode(', ', array_slice($sospesi, 0, 3)).'.';
        }
        DB::transaction(function () use ($azioni) {
            // Le password non ancora scaricate non si perdono.
            Azione::whereNull('password')->delete();
            foreach (array_chunk($azioni, 300) as $x) {
                Azione::insert($x);
            }
        });

        return ['azioni' => count($azioni), 'avvisi' => $avvisi];
    }

    private function membri(string $gruppo, array $voluti, bool $esiste, Collection $registro, callable $aggiungi): void
    {
        $ora = $esiste ? collect($this->google->elenco('groups/'.rawurlencode($gruppo).'/members', 'members', ['maxResults' => 200]))->filter(fn ($m) => isset($m['email']))->keyBy(fn ($m) => Str::lower($m['email'])) : collect();
        foreach ($voluti as $m) {
            $ora->has($m) || $aggiungi('aggiungi', "$m in $gruppo", ['gruppo' => $gruppo, 'email' => $m]);
        }
        foreach ($ora as $m => $dati) {
            if (! in_array($m, $voluti, true) && ($dati['role'] ?? 'MEMBER') === 'MEMBER' && $registro->has($m)) {
                $aggiungi('togli', "$m da $gruppo", ['gruppo' => $gruppo, 'email' => $m]);
            }
        }
    }

    /** Esegue le modifiche preparate per un numero di secondi; restituisce quante ne restano. */
    public function applica(int $secondi = 20): int
    {
        set_time_limit($secondi + 60);
        $fine = microtime(true) + $secondi;
        $fatte = 0;
        $ordine = 'case tipo '.collect(array_keys(Azione::TIPI))->map(fn ($t, $i) => "when '$t' then $i")->join(' ').' end';
        while (microtime(true) < $fine && $a = Azione::where('stato', 'da_fare')->orderByRaw($ordine)->orderBy('id')->first()) {
            try {
                $this->esegui($a);
                $a->update(['stato' => 'fatta']);
                $fatte++;
            } catch (ErroreGoogle $e) {
                if ($e->getCode() === 401) {
                    throw $e;
                }
                $a->update(['stato' => 'errore', 'errore' => $e->getMessage()]);
            }
        }
        $fatte && LogAttivita::scrivi('sicurezza', null, ['evento' => 'Google Workspace aggiornato', 'modifiche' => $fatte]);

        return Azione::where('stato', 'da_fare')->count();
    }

    private function esegui(Azione $a): void
    {
        $d = $a->dati;
        $gruppo = isset($d['gruppo']) ? 'groups/'.rawurlencode($d['gruppo']).'/members' : null;
        try {
            match ($a->tipo) {
                'unita' => $this->google->chiama('POST', 'customer/my_customer/orgunits', ['name' => $d['nome'], 'parentOrgUnitPath' => $d['in']]),
                'account' => $this->creaAccount($a),
                'sposta' => $this->google->chiama('PUT', 'users/'.rawurlencode($d['email']), ['orgUnitPath' => $d['unita']]),
                'gruppo' => $this->google->chiama('POST', 'groups', ['email' => $d['email'], 'name' => $d['nome'], 'description' => self::FIRMA]),
                'aggiungi' => $this->google->chiama('POST', $gruppo, ['email' => $d['email'], 'role' => 'MEMBER']),
                'togli' => $this->google->chiama('DELETE', $gruppo.'/'.rawurlencode($d['email'])),
            };
        } catch (ErroreGoogle $e) {
            // Già fatto da qualcun altro nel frattempo.
            if (! (($e->getCode() === 409 && in_array($a->tipo, ['unita', 'aggiungi'], true)) || ($e->getCode() === 404 && $a->tipo === 'togli'))) {
                throw $e;
            }
        }
    }

    private function creaAccount(Azione $a): void
    {
        $d = $a->dati;
        $password = $this->credenziali->temporanea();
        $this->google->chiama('POST', 'users', ['primaryEmail' => $d['email'], 'name' => ['givenName' => mb_substr($d['nome'], 0, 60), 'familyName' => mb_substr($d['cognome'], 0, 60)], 'password' => $password, 'changePasswordAtNextLogin' => true, 'orgUnitPath' => $d['unita']]);
        $a->password = $password;
        $a->save();
    }

    /** Aggiornamento notturno. Se le uscite dai gruppi sono troppe si ferma: potrebbe essere un errore nel registro. */
    public function daSolo(): ?string
    {
        $r = $this->calcola();
        $togli = Azione::where(['tipo' => 'togli', 'stato' => 'da_fare'])->count();
        $spostati = Azione::where(['tipo' => 'sposta', 'stato' => 'da_fare'])->count();
        if ($togli > 100 || $spostati > 100) {
            return "Aggiornamento di Google in attesa: ci sono molte modifiche ($togli uscite dai gruppi, $spostati spostamenti). Controllale e applicale a mano.";
        }
        $limite = Carbon::now()->addMinutes(20);
        while ($r['azioni'] && $this->applica(50) && now()->lt($limite));
        $errori = Azione::where('stato', 'errore')->count();

        return $errori ? "Aggiornamento di Google: $errori modifiche non riuscite." : null;
    }
}
