<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\LogAttivita;
use App\Models\Sso\Applicazione;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Credenziali
{
    /** Password temporanea leggibile: niente caratteri ambigui, da cambiare al primo accesso. */
    public function temporanea(): string
    {
        $alfabeto = 'abcdefghjkmnpqrstuvwxyzACDEFGHJKLMNPQRTUVWXYZ2346789';
        do {
            $p = '';
            for ($i = 0; $i < 12; $i++) {
                $p .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
        } while (! preg_match('/[a-z]/', $p) || ! preg_match('/[A-Z]/', $p) || ! preg_match('/\d/', $p));

        return $p;
    }

    /** Account Google in cui si entra con la password del registro, o null se il collegamento non è attivo o non riguarda questa persona. */
    public static function accountGoogle(User $u): ?string
    {
        $google = once(fn () => Applicazione::firstWhere(['tipo' => 'google', 'attiva' => true]));

        return $google && ! $google->rifiuto($u) ? $u->account_scuola : null;
    }

    /** Avviso per chi crea una password nuova a una persona. */
    public static function avvisoGoogle(User $u): ?string
    {
        $account = self::accountGoogle($u);

        return $account ? "La password nuova vale anche per l'account Google $account." : null;
    }

    /** Domanda da confermare prima di sostituire la password di una persona. */
    public static function conferma(User $u): string
    {
        return trim('Generare una nuova password? Quella di adesso smette di funzionare. '.self::avvisoGoogle($u));
    }

    /**
     * Cifratura per le password provvisorie: sono casuali e lunghe, quindi basta un costo più basso,
     * e centinaia di lettere non bloccano il server. Quella scelta dalla persona usa il costo pieno.
     */
    public function cifra(string $password): string
    {
        return Hash::make($password, ['rounds' => min(8, (int) config('hashing.bcrypt.rounds', 12))]);
    }

    /** Assegna una password provvisoria già cifrata e chiude le sessioni aperte. */
    public function imposta(User $u, string $cifrata): void
    {
        $u->update(['password' => $cifrata, 'cambio_password' => true, 'remember_token' => Str::random(60)]);
        DB::table('sessions')->where('user_id', $u->id)->delete();
    }

    /** Sempre nome.cognome; dal secondo omonimo si aggiunge una cifra: mario.rossi, mario.rossi2, mario.rossi3. */
    public function username(string $cognome, string $nome): string
    {
        return $this->libero(self::base($cognome, $nome));
    }

    private function libero(string $base): string
    {
        $u = $base;
        for ($i = 2; User::where('username', $u)->exists(); $i++) {
            $u = $base.$i;
        }

        return $u;
    }

    /** Per i genitori: gen1 o gen2 e il nome del figlio, gen1.mario.rossi. Con più figli a scuola vale il maggiore. */
    private static function baseGenitore(Genitore $g): string
    {
        $figlio = $g->alunni->sortBy([['data_nascita', 'asc'], ['id', 'asc']])->first();
        if (! $figlio) {
            return self::base($g->cognome, $g->nome);
        }
        $posto = 1 + (int) $figlio->genitori->sortBy('id')->values()->search(fn ($x) => $x->id === $g->id);

        return "gen$posto.".self::base($figlio->cognome, $figlio->nome);
    }

    private static function base(string $cognome, string $nome): string
    {
        return Str::limit(Str::slug($nome, '').'.'.Str::slug($cognome, ''), 50, '');
    }

    /**
     * Rinomina le utenze che non hanno la forma nome.cognome (gen1.nome.cognome del figlio per i genitori).
     *
     * @param  list<Ruolo>  $ruoli
     * @return array<string, string> nome precedente => nuovo
     */
    public function uniforma(array $ruoli, bool $prova = false): array
    {
        $presi = User::pluck('username')->mapWithKeys(fn ($u) => [Str::lower($u) => true])->all();
        $cambi = [];
        DB::transaction(function () use ($ruoli, $prova, &$presi, &$cambi) {
            foreach (User::with('genitore.alunni.genitori')->whereIn('ruolo', $ruoli)->orderBy('id')->get() as $u) {
                $base = $u->ruolo === Ruolo::Genitore && $u->genitore ? self::baseGenitore($u->genitore) : self::base($u->cognome, $u->nome);
                if ($base === '.' || preg_match('/^'.preg_quote($base, '/').'\d*$/', $u->username)) {
                    continue;
                }
                $nuovo = $base;
                for ($i = 2; isset($presi[$nuovo]); $i++) {
                    $nuovo = $base.$i;
                }
                $presi[$nuovo] = true;
                $cambi[$u->username] = $nuovo;
                if (! $prova) {
                    $u->forceFill(['username' => $nuovo])->saveQuietly();
                }
            }
            if ($cambi && ! $prova) {
                LogAttivita::scrivi('nomi utente uniformati', null, ['utenze' => count($cambi)]);
            }
        });

        return $cambi;
    }

    /**
     * Crea l'utenza della persona, o ne rigenera la password se esiste già. Senza codice fiscale l'utenza non nasce,
     * tranne quando si importa un altro registro che non lo aveva: lì si completa dopo.
     *
     * @return array{0:User,1:string}
     */
    public function genera(Alunno|Docente|Genitore $persona, bool $senzaCodice = false): array
    {
        $password = $this->temporanea();
        if ($persona->user) {
            $this->imposta($persona->user, $this->cifra($password));

            return [$persona->user, $password];
        }
        if (! $persona->codice_fiscale && ! $senzaCodice) {
            throw ValidationException::withMessages(['codice_fiscale' => "Manca il codice fiscale di {$persona->nominativo}: scrivilo nell'anagrafica, poi crea l'utenza."]);
        }
        $user = User::create([
            'username' => $persona instanceof Genitore ? $this->libero(self::baseGenitore($persona->load('alunni.genitori'))) : $this->username($persona->cognome, $persona->nome),
            'cognome' => $persona->cognome,
            'nome' => $persona->nome,
            'codice_fiscale' => $persona->codice_fiscale,
            'email' => $persona->email,
            'ruolo' => match (true) {
                $persona instanceof Alunno => Ruolo::Studente,
                $persona instanceof Docente => Ruolo::Docente,
                default => Ruolo::Genitore,
            },
            'password' => $this->cifra($password),
        ]);
        $persona->user()->associate($user)->save();

        return [$user, $password];
    }
}
