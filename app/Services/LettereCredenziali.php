<?php

namespace App\Services;

use App\Jobs\InviaCredenziali;
use App\Mail\Messaggio;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\ConsegnaCredenziali;
use App\Models\Genitore;
use App\Models\LogAttivita;
use App\Models\Modello;
use App\Models\User;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Lettere con nome utente e password provvisoria, per molte persone insieme: da stampare o da spedire per email.
 * Le password si conservano solo cifrate e non si possono rileggere, quindi ogni lettera ne crea una nuova.
 */
class LettereCredenziali
{
    public const CHI = ['genitori' => 'Genitori', 'studenti' => 'Studenti'];

    public const QUALI = [
        'mancanti' => 'Solo chi non le ha ancora ricevute',
        'mai_entrati' => 'Chi non è mai entrato, anche se le ha già ricevute',
        'tutti' => 'Tutti, anche chi usa già il registro',
    ];

    /** Email al minuto: oltre, molti gestori di posta bloccano la casella. */
    private const AL_MINUTO = 30;

    public function __construct(private Credenziali $credenziali, private Posta $posta) {}

    /**
     * Una riga per persona, in ordine di classe; un genitore con più figli compare una volta sola.
     *
     * @param  list<int>  $classi  vuoto: tutte le classi dell'anno
     * @return Collection<int, object{persona: Alunno|Genitore, classe: string, figli: Collection, indirizzi: list<string>, consegna: ?ConsegnaCredenziali}>
     */
    public function destinatari(string $chi, array $classi = [], string $quali = 'mancanti'): Collection
    {
        $righe = [];
        $elenco = Classe::correnti()->when($classi, fn ($q) => $q->whereIn('id', $classi))->get()->sortBy([['anno', 'asc'], ['sezione', 'asc'], ['id', 'asc']]);
        foreach ($elenco as $classe) {
            foreach ($classe->alunniIl()->load(['user', 'genitori.user']) as $a) {
                foreach ($chi === 'studenti' ? [$a] : $a->genitori as $p) {
                    $righe[$p->id] ??= (object) ['persona' => $p, 'classe' => $classe->nome, 'figli' => collect(), 'indirizzi' => self::indirizzi($p)];
                    $righe[$p->id]->figli->push($a->nominativo.', classe '.$classe->nome);
                }
            }
        }
        $consegne = ConsegnaCredenziali::where('stato', '!=', 'annullata')->orderBy('id')->get()->keyBy('user_id');

        return collect($righe)->each(fn ($r) => $r->consegna = $consegne->get($r->persona->user_id))->filter(function ($r) use ($quali) {
            $u = $r->persona->user;

            return match (true) {
                // Senza codice fiscale l'utenza non si può creare: la persona è nell'elenco dei codici mancanti.
                ! $u => (bool) $r->persona->codice_fiscale,
                // Chi ha anche un ruolo nella scuola riceve le credenziali dalla pagina delle utenze.
                ! $u->attivo || $u->personale() || $r->consegna?->stato === 'in_coda' => false,
                $quali === 'tutti' => true,
                $u->ultimo_accesso !== null => false,
                default => $quali === 'mai_entrati' || ! $r->consegna || $r->consegna->stato === 'errore',
            };
        })->values();
    }

    /** Le credenziali di un minorenne si spediscono ai genitori; un maggiorenne le riceve di persona. @return list<string> */
    private static function indirizzi(Alunno|Genitore $p): array
    {
        $email = $p instanceof Genitore || $p->maggiorenne() ? [$p->email] : $p->genitori->pluck('email')->all();

        return array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim((string) $e)), $email), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    /** PDF con una lettera per pagina. Le password cambiano solo quando il PDF è pronto. */
    public function stampa(Collection $righe, ?User $autore, ?int $modello = null): string
    {
        $this->utenze($righe);
        $lettere = $righe->map(fn ($r) => ['riga' => $r, 'password' => $this->credenziali->temporanea()]);
        $pdf = $this->pdf($lettere->map(fn ($l) => $this->testo($l['riga']->persona->user, $l['riga']->figli->all(), $l['password'], $modello)));
        $cifrate = $lettere->map(fn ($l) => $l + ['cifrata' => $this->credenziali->cifra($l['password'])]);
        DB::transaction(function () use ($cifrate, $autore) {
            foreach ($cifrate as $l) {
                $this->credenziali->imposta($l['riga']->persona->user, $l['cifrata']);
                ConsegnaCredenziali::create(['user_id' => $l['riga']->persona->user->id, 'autore_id' => $autore?->id, 'modo' => 'stampa', 'stato' => 'stampata', 'classe' => $l['riga']->classe]);
            }
            LogAttivita::scrivi('credenziali', null, ['lettere stampate' => $cifrate->count()]);
        });

        return $pdf;
    }

    /** Mette in partenza le email; la password nasce solo al momento dell'invio. @return int quante */
    public function spedisci(Collection $righe, bool $ancheEntrati, ?User $autore, ?int $modello = null): int
    {
        $righe = $righe->filter(fn ($r) => $r->indirizzi)->values();
        $this->utenze($righe);
        $consegne = DB::transaction(function () use ($righe, $ancheEntrati, $autore, $modello) {
            LogAttivita::scrivi('credenziali', null, ['lettere inviate per email' => $righe->count()]);

            return $righe->map(fn ($r) => ConsegnaCredenziali::create([
                'user_id' => $r->persona->user->id, 'autore_id' => $autore?->id, 'modo' => 'email', 'stato' => 'in_coda',
                'classe' => $r->classe, 'indirizzi' => $r->indirizzi, 'anche_entrati' => $ancheEntrati, 'modello_id' => $modello,
            ]));
        });
        $consegne->each(fn ($c, $i) => InviaCredenziali::dispatch($c->id)->delay(now()->addMinutes(intdiv($i, self::AL_MINUTO))));

        return $consegne->count();
    }

    /** Spedisce una lettera. La password vecchia resta valida finché almeno un'email non è partita. */
    public function consegna(ConsegnaCredenziali $c): void
    {
        $u = $c->user;
        if ($c->stato !== 'in_coda') {
            return;
        }
        if (! $u?->attivo || ($u->ultimo_accesso && ! $c->anche_entrati)) {
            $c->update(['stato' => 'annullata', 'errore' => $u?->attivo ? 'È entrato nel registro prima dell\'invio.' : 'Utenza disattivata.']);

            return;
        }
        $figli = ($u->alunno ? collect([$u->alunno]) : $u->genitore?->alunni ?? collect())->filter->classe->map(fn ($a) => $a->nominativo.', classe '.$a->classe->nome)->all();
        $password = $this->credenziali->temporanea();
        $pdf = $this->pdf(collect([$this->testo($u, $figli, $password, $c->modello_id)]));
        $falliti = [];
        foreach ($c->indirizzi as $email) {
            try {
                $this->posta->invia($email, (new Messaggio('Credenziali per il registro elettronico', [
                    'In allegato c\'è la lettera con il nome utente e la password provvisoria per entrare nel registro elettronico della scuola.',
                    'Al primo accesso ti sarà chiesto di scegliere una nuova password.',
                ], route('login'), motivo: 'Se questo messaggio non è per te, cancellalo senza aprire l\'allegato e avvisa la scuola.'))
                    ->attachData($pdf, 'credenziali-registro.pdf', ['mime' => 'application/pdf']));
            } catch (\Throwable $x) {
                $falliti[$email] = $x;

                continue;
            }
            if ($c->stato === 'in_coda') {
                DB::transaction(function () use ($c, $u, $password) {
                    $this->credenziali->imposta($u, $this->credenziali->cifra($password));
                    $c->update(['stato' => 'inviata', 'errore' => null]);
                });
            }
        }
        if ($c->stato === 'in_coda') {
            throw reset($falliti);
        }
        if ($falliti) {
            $c->update(['errore' => 'Non inviata a '.implode(', ', array_keys($falliti))]);
        }
    }

    /** Crea le utenze che mancano, con una password che nessuno conosce: quella vera arriva con la lettera. */
    private function utenze(Collection $righe): void
    {
        foreach ($righe->filter(fn ($r) => ! $r->persona->user) as $r) {
            DB::transaction(fn () => $this->credenziali->genera($r->persona));
        }
    }

    /** Riga con l'account Google, se ci si entra con la password del registro. */
    private static function google(User $u): string
    {
        $account = Credenziali::accountGoogle($u);

        return $account ? '<tr><th>Account Google</th><td><strong>'.e($account).'</strong><br>Si entra con il nome utente e la password del registro.</td></tr>' : '';
    }

    private function testo(User $u, array $figli, string $password, ?int $id = null): string
    {
        $tabella = new HtmlString('<table><tbody><tr><th>Indirizzo</th><td>'.e(route('login')).'</td></tr><tr><th>Nome utente</th><td><strong>'.e($u->username).'</strong></td></tr><tr><th>Password provvisoria</th><td><strong>'.e($password).'</strong></td></tr>'.self::google($u).'</tbody></table>');
        $modello = once(fn () => Modello::scelto('lettera_credenziali', $id)->testo);
        // Se la scuola toglie i segnaposto dal modello, la lettera non deve restare senza credenziali.
        if (! str_contains($modello, '[credenziali]') && ! (str_contains($modello, '[password]') && str_contains($modello, '[utente]'))) {
            $modello .= '<p>[credenziali]</p>';
        }

        return Segnaposto::applica($modello, [
            'nominativo' => $u->nominativo, 'ruolo' => mb_strtolower($u->ruolo->etichetta()), 'studenti' => implode('; ', $figli), 'indirizzo' => route('login'),
            'utente' => $u->username, 'password' => $password, 'google' => (string) Credenziali::accountGoogle($u), 'credenziali' => $tabella,
        ]);
    }

    /** @param Collection<int, string> $testi */
    private function pdf(Collection $testi): string
    {
        return Pdf::loadView('pdf.credenziali', ['testi' => $testi])->output();
    }
}
