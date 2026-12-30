<?php

namespace App\Services;

use App\Models\AccessoAtti as Richiesta;
use App\Models\Allegato;
use App\Models\Incarico;
use App\Models\Protocollo\Attesa;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Richieste di accesso ai documenti: registrazione, storico, protocollo, avvisi e registro degli accessi. */
class AccessoAtti
{
    public function registra(array $dati, array $file, ?User $u): Richiesta
    {
        $r = DB::transaction(function () use ($dati, $u) {
            $anno = (int) substr($dati['arrivata_il'], 0, 4);
            $r = Richiesta::create($dati + ['anno' => $anno, 'numero' => app(Protocollo::class)->successivo('accesso_atti', $anno), 'autore_id' => $u?->id]);
            $this->annota($r, 'Richiesta registrata', 'Arrivata il '.$r->arrivata_il->format('d/m/Y'), $u);

            return $r;
        });
        $this->allega($r, $file);
        app(Protocollo::class)->evento('richiesta_accesso', $r);

        return $r;
    }

    /** I file restano cifrati, fuori dalla cartella pubblica. @param list<UploadedFile> $file */
    public function allega(Richiesta $r, array $file): void
    {
        foreach ($file as $f) {
            $r->allegati()->create([
                'nome' => mb_substr($f->getClientOriginalName(), 0, 200), 'percorso' => app(ArchivioRiservato::class)->salva($f),
                'mime' => $f->getMimeType(), 'dimensione' => $f->getSize(), 'cifrato' => true,
            ]);
        }
        $r->unsetRelation('allegati');
    }

    public function annota(Richiesta $r, string $cosa, ?string $nota = null, ?User $u = null): void
    {
        $u ??= auth()->user();
        $r->eventi()->create(['user_id' => $u?->id, 'operatore' => $u?->nominativo ?? 'Registro elettronico', 'cosa' => $cosa, 'nota' => $nota, 'creato_il' => now()]);
    }

    public function annulla(Richiesta $r, string $motivo, User $u): void
    {
        $r->update(['annullata_il' => today(), 'annullata_motivo' => $motivo]);
        $this->annota($r, 'Richiesta annullata', $motivo, $u);
        // Il protocollo già dato resta: il documento è arrivato. Quello ancora da dare non serve più.
        Attesa::where(['origine_type' => $r->getMorphClass(), 'origine_id' => $r->id])->aperte()->update(['stato' => 'annullata']);
    }

    /** Dati per il protocollo, nella forma usata da DocumentiProtocollo. L'oggetto non porta nomi. */
    public function protocollo(string $tipo, Richiesta $r): array
    {
        $r->loadMissing(['allegati', 'controinteressati', 'alunno', 'decisore', 'protocolli']);
        $esito = $tipo === 'esito_accesso';
        $oggetto = ($esito ? 'Provvedimento sulla richiesta di ' : 'Richiesta di ').mb_strtolower(Richiesta::TIPI_BREVI[$r->tipo] === 'Documentale' ? 'accesso documentale' : 'accesso '.Richiesta::TIPI_BREVI[$r->tipo])." n. {$r->codice}";
        $nome = $esito ? 'Provvedimento' : 'Richiesta di accesso';

        return [
            'oggetto' => $oggetto, 'riservata' => true, 'nome' => $nome,
            'versione' => $esito ? hash('sha256', json_encode([$r->esito, (string) $r->esito_il, $r->esito_motivazione, (string) $r->differita_al])) : 'arrivo',
            'documenti' => fn () => $esito
                ? [['nome' => "provvedimento-accesso-{$r->anno}-{$r->numero}.pdf", 'mime' => 'application/pdf', 'contenuto' => $this->provvedimento($r)]]
                : [['nome' => "richiesta-accesso-{$r->anno}-{$r->numero}.pdf", 'mime' => 'application/pdf', 'contenuto' => Pdf::loadView('accesso-atti.pdf.richiesta', ['r' => $r])->setPaper('a4')->output()], ...$r->allegati->map(fn (Allegato $a) => Protocollo::daAllegato($a))->all()],
            'corrispondenti' => [['ruolo' => $esito ? 'destinatario' : 'mittente', 'tipo' => 'persona', 'nome' => $r->richiedente]],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Accesso agli atti', anno_corrente(), 'I.4')],
            'risposta_a' => $esito ? $r->ultimoProtocollo('richiesta_accesso') : null,
        ];
    }

    public function provvedimento(Richiesta $r): string
    {
        $r->loadMissing(['controinteressati', 'alunno', 'decisore']);

        return Pdf::loadView('accesso-atti.pdf.provvedimento', ['r' => $r])->setPaper('a4')->output();
    }

    /** Dirigenza, segreteria, DSGA e chi ha il permesso Protocollo. @return Collection<int, User> */
    public function incaricati(): Collection
    {
        $con = Incarico::attivi()->where('tipo', 'protocollo')->pluck('user_id');

        return User::where('attivo', true)->whereIn('ruolo', ['dirigente', 'vicedirigente', 'segreteria', 'dsga'])->get()
            ->concat(User::where('attivo', true)->whereIn('id', $con)->get()->filter->personale())->unique('id')->values();
    }

    /** Avvisa quando una scadenza si avvicina e quando è passata: una volta sola per ciascuna. */
    public function avvisa(): int
    {
        $mandati = 0;
        $chi = null;
        foreach (Richiesta::aperte()->with('controinteressati')->get() as $r) {
            $quando = $r->allarme();
            $segno = $quando ? $quando.':'.$r->prossimaScadenza()->format('Y-m-d') : null;
            if (! $segno || $r->avvisata === $segno) {
                continue;
            }
            $chi ??= $this->incaricati();
            $data = $r->prossimaScadenza()->format('d/m/Y');
            app(Notifiche::class)->invia($chi, 'altro', $quando === 'vicina' ? 'Richiesta di accesso in scadenza' : 'Richiesta di accesso oltre il termine',
                "Richiesta di accesso n. {$r->codice}: ".($quando === 'vicina' ? "il termine scade il $data." : "il termine è scaduto il $data."), route('accesso-atti.show', $r));
            Richiesta::whereKey($r->id)->update(['avvisata' => $segno]);
            $mandati++;
        }

        return $mandati;
    }

    /** Il registro degli accessi senza alcun dato personale: entrano solo le righe con un oggetto scritto per il pubblico. */
    public function registroPubblico(bool $conDocumentale): Collection
    {
        return Richiesta::with('controinteressati')->whereNull('annullata_il')->whereNotNull('oggetto_pubblico')
            ->when(! $conDocumentale, fn ($q) => $q->where('tipo', '!=', 'documentale'))
            ->orderByDesc('arrivata_il')->orderByDesc('numero')->get()
            ->map(fn (Richiesta $r) => [
                $r->codice, $r->arrivata_il->format('d/m/Y'), Richiesta::TIPI_BREVI[$r->tipo], $r->oggetto_pubblico, $r->controinteressati->isEmpty() ? 'No' : 'Sì',
                $r->esito_il?->format('d/m/Y') ?? '', $r->esito ? Richiesta::ESITI[$r->esito] : (in_array($r->stato(), ['silenzio', 'scaduta'], true) ? 'Senza risposta nel termine' : 'In corso'),
                $r->riesame_il ? ($r->riesame_esito ? Richiesta::RIESAME_ESITI[$r->riesame_esito] : 'In corso') : '',
            ]);
    }

    /** Il testo pubblico non deve contenere nomi, indirizzi email o codici fiscali: restituisce che cosa è stato trovato. */
    public function datoPersonale(Richiesta $r, string $testo): ?string
    {
        if (preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $testo)) {
            return 'un indirizzo email';
        }
        if (preg_match('/\b[A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]\b/i', $testo)) {
            return 'un codice fiscale';
        }
        $nomi = [$r->richiedente, ...$r->controinteressati->pluck('nome'), $r->alunno?->nominativo];
        foreach (array_filter($nomi) as $nome) {
            foreach (preg_split('/[\s,.]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY) as $parola) {
                if (mb_strlen($parola) > 2 && preg_match('/(?<![\pL])'.preg_quote($parola, '/').'(?![\pL])/iu', $testo)) {
                    return "il nome \"$parola\"";
                }
            }
        }

        return null;
    }
}
