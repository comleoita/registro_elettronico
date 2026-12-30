<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\LogAttivita;
use App\Models\User;
use App\Support\CodiceFiscale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Scheda anagrafica unica per studenti, docenti, genitori e personale. La usa chi gestisce la scuola. */
class SchedePersone
{
    /** Codice nell'indirizzo => [modello, nome]. */
    public const TIPI = ['studente' => [Alunno::class, 'Studenti'], 'docente' => [Docente::class, 'Docenti'], 'personale' => [User::class, 'Personale'], 'genitore' => [Genitore::class, 'Genitori']];

    public function __construct(private FotoPersone $foto, private Notifiche $notifiche) {}

    /** Chi è docente ha una scheda sola, quella da docente. */
    public function trova(string $tipo, int $id): Model
    {
        $p = (self::TIPI[$tipo][0])::findOrFail($id);
        if ($p instanceof User) {
            $p = $p->docente ?? $p;
            abort_unless($p instanceof Docente || self::personale(User::query())->whereKey($p->id)->exists(), 404);
        }

        return $p;
    }

    public static function tipo(Model $p): string
    {
        return (string) array_search($p::class, array_map(fn ($t) => $t[0], self::TIPI), true);
    }

    /** Indirizzo della scheda di un'utenza qualunque. */
    public static function indirizzo(Model $p): string
    {
        $p = $p instanceof User ? ($p->docente ?? match ($p->ruolo) {
            Ruolo::Studente => $p->alunno, Ruolo::Genitore => $p->genitore, default => null
        } ?? $p) : $p;

        return route('anagrafica.show', [self::tipo($p), $p->id]);
    }

    private static function personale(Builder $q): Builder
    {
        return $q->whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente, ...Ruolo::ATA])->whereDoesntHave('docente');
    }

    /** Persone senza un codice fiscale valido, per esempio importate da un altro registro. */
    public static function senzaCodice(string $tipo): Builder
    {
        $modello = self::TIPI[$tipo][0];
        $errati = $modello::whereNotNull('codice_fiscale')->toBase()->pluck('codice_fiscale', 'id')->reject(fn ($cf) => CodiceFiscale::valido($cf))->keys();
        $q = $modello::query()->where(fn ($w) => $w->whereNull('codice_fiscale')->orWhereIn('id', $errati));

        return $tipo === 'personale' ? self::personale($q) : $q;
    }

    /** Le utenze della dirigenza le modifica il dirigente, quelle della segreteria la dirigenza: come nella pagina delle utenze. */
    public function modifica(User $chi, Model $p): bool
    {
        return $chi->gestione() && (! $p instanceof User || match ($p->ruolo) {
            Ruolo::Dirigente, Ruolo::Vicedirigente => $chi->dirigente(),
            Ruolo::Dsga, Ruolo::Segreteria => $chi->dirigenza(),
            default => true,
        });
    }

    /** Con il codice fiscale si entra da SPID, CIE e CNS: cambiarlo vale quanto agire sull'utenza. */
    public function proteggi(User $chi, Model $p, ?string $nuovo): void
    {
        $u = $p instanceof User ? $p : $p->user;
        if ($u?->dirigenza() && $this->cambia($p, $nuovo) && ! $chi->dirigente()) {
            throw ValidationException::withMessages(['codice_fiscale' => 'Il codice fiscale di chi fa parte della dirigenza lo cambia solo il dirigente scolastico.']);
        }
    }

    private function cambia(Model $p, ?string $nuovo): bool
    {
        return $p->exists && CodiceFiscale::pulito($p->codice_fiscale) !== CodiceFiscale::pulito($nuovo);
    }

    /** Salva controllando il codice fiscale e avvisa l'interessato se è cambiato. */
    public function aggiorna(User $chi, Model $p, array $dati): void
    {
        $this->proteggi($chi, $p, $dati['codice_fiscale'] ?? null);
        $cambia = $this->cambia($p, $dati['codice_fiscale'] ?? null);
        $p->update($dati);
        $u = $p instanceof User ? $p : $p->user;
        if ($cambia && $u && ! $u->is($chi)) {
            $this->notifiche->invia([$u], 'accesso', 'Il tuo codice fiscale è stato modificato', 'Con il codice fiscale si entra da SPID, CIE e CNS. Se non è corretto, avvisa subito la segreteria.', route('profilo.show'));
        }
    }

    /**
     * L'interessato indica il proprio codice, che finora mancava o non era valido. Si accetta solo se torna con ciò che la scuola
     * sa già di lui; negli altri casi il messaggio è lo stesso, per non rivelare i dati di nessuno. Il dirigente non ha nessuno
     * a cui rivolgersi: per lui basta che sia valido.
     */
    public function indica(User $u, string $cf): void
    {
        $cf = CodiceFiscale::pulito($cf);
        if (! CodiceFiscale::valido($cf)) {
            throw ValidationException::withMessages(['codice_fiscale' => 'Il codice fiscale non è valido: controlla di averlo copiato bene.']);
        }
        $scheda = $u->docente ?? $u->alunno ?? $u->genitore;
        $nome = fn (Model $p) => Str::slug("{$p->cognome} {$p->nome}");
        $altri = collect(array_column(self::TIPI, 0))->flatMap(fn ($m) => $m::whereRaw('upper(codice_fiscale) = ?', [$cf])->get())->reject(fn ($p) => $p->is($u) || ($scheda && $p->is($scheda)));
        // La stessa persona può avere più utenze, per esempio docente e genitore, ma una sola scheda per tipo.
        $torna = ! $altri->contains(fn ($p) => $scheda && $p::class === $scheda::class);
        if (! $u->dirigente()) {
            $nato = $scheda?->data_nascita ?? $u->data_nascita;
            $dati = CodiceFiscale::dati($cf, ($scheda ?? $u)::etaMinima());
            $torna = $torna && $dati && CodiceFiscale::corrisponde($cf, $u->cognome, $u->nome)
                && (! $nato || $nato->format('Y-m-d') === $dati['data_nascita']) && ! $altri->contains(fn ($p) => $nome($p) !== $nome($u));
        }
        if (! $torna) {
            throw ValidationException::withMessages(['codice_fiscale' => 'Questo codice non corrisponde ai dati della scuola: rivolgiti alla segreteria, che lo controlla e lo inserisce.']);
        }
        DB::transaction(function () use ($u, $scheda, $cf) {
            $scheda?->update(['codice_fiscale' => $cf]);
            $u->refresh()->update(['codice_fiscale' => $cf]);
            LogAttivita::scrivi('codice fiscale indicato', $u);
        });
    }

    /** Regole comuni a tutte le schede. */
    public static function regole(Model $p): array
    {
        // Sesso e data devono essere quelli scritti nel codice; se mancano si ricavano al salvataggio.
        $torna = fn (string $campo) => function ($a, $v, $errore) use ($campo, $p) {
            $d = CodiceFiscale::dati(is_string($cf = request('codice_fiscale')) ? $cf : null, $p::etaMinima());
            if ($d && $d[$campo] !== ($campo === 'sesso' ? $v : rescue(fn () => Carbon::parse($v)->format('Y-m-d'), null, false))) {
                $errore($campo === 'sesso' ? 'Il sesso non corrisponde al codice fiscale.' : 'La data di nascita non corrisponde al codice fiscale.');
            }
        };

        return [
            'cognome' => 'required|string|max:80', 'nome' => 'required|string|max:80',
            // Una persona può avere più utenze, per esempio dirigente e genitore: nelle utenze il codice si può ripetere.
            'codice_fiscale' => CodiceFiscale::regole($p instanceof User ? null : $p->getTable(), $p),
            'sesso' => ['nullable', 'in:M,F', $torna('sesso')], 'data_nascita' => ['nullable', 'date', 'before:today', $torna('data_nascita')],
            'luogo_nascita' => 'nullable|string|max:80', 'provincia_nascita' => 'nullable|alpha|size:2',
            'indirizzo' => 'nullable|string|max:160', 'cap' => 'nullable|digits:5', 'comune' => 'nullable|string|max:80', 'provincia' => 'nullable|alpha|size:2',
            'telefono' => 'nullable|string|max:30', 'cellulare' => 'nullable|string|max:30',
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /** Dalla finestra: dati, foto e, per gli studenti, i contatti dei genitori. */
    public function salva(User $chi, Model $p, array $dati, ?UploadedFile $foto, bool $togli, array $genitori): void
    {
        DB::transaction(function () use ($chi, $p, $dati, $genitori) {
            $this->aggiorna($chi, $p, $dati);
            if ($p instanceof Alunno) {
                foreach ($p->genitori as $g) {
                    if (isset($genitori[$g->id])) {
                        $g->update(array_intersect_key($genitori[$g->id], ['telefono' => 1, 'cellulare' => 1, 'email' => 1]));
                    }
                }
            }
        });
        if ($foto) {
            $this->foto->salva($p, $foto);
        } elseif ($togli) {
            $this->foto->togli($p);
        }
    }
}
