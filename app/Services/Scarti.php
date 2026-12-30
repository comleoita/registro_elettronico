<?php

namespace App\Services;

use App\Models\LogAttivita;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\RigaScarto;
use App\Models\Protocollo\Scarto;
use App\Models\User;
use App\Support\PdfRegistro;
use Barryvdh\DomPDF\Facade\Pdf;
use FirmaTessera\Modelli\Documento as DocumentoFirma;
use FirmaTessera\Modelli\Firma;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Scarto dei documenti che hanno finito il tempo di conservazione (artt. 21 e 41, D.Lgs. 42/2004): elenco, autorizzazione, eliminazione, verbale.
 * Si eliminano i file; numero, oggetto e impronte restano nel registro di protocollo, che si conserva sempre.
 */
class Scarti
{
    public function __construct(private ArchivioProtocollo $archivio, private Protocollo $protocollo) {}

    /**
     * Protocolli scaduti: gli anni contano da quello dopo la registrazione, o dopo la chiusura del fascicolo che li contiene.
     *
     * @return Collection<int, int> id delle registrazioni
     */
    public function scaduti(int $finoA, ?Scarto $tranne = null): Collection
    {
        $anno = (int) now()->year;
        $occupati = RigaScarto::whereHas('scarto', fn ($q) => $q->aperti()->when($tranne, fn ($w) => $w->whereKeyNot($tranne->id)))->pluck('registrazione_id')->flip();
        $pubblicati = Pubblicazione::whereNull('annullata_il')->where('al', '>=', today()->format('Y-m-d'))->pluck('registrazione_id')->flip();

        return Registrazione::with(['fascicoli', 'busta'])->has('documenti')->whereNull('scartata_il')->whereBetween('conservazione', [1, 9998])->where('anno', '<=', $finoA)->orderBy('id')->lazy(300)
            ->filter(function (Registrazione $r) use ($anno, $occupati, $pubblicati) {
                if (isset($occupati[$r->id]) || isset($pubblicati[$r->id]) || $r->sigillata() || $r->fascicoli->contains(fn ($f) => ! $f->chiuso_il)) {
                    return false;
                }

                return max($r->anno, (int) $r->fascicoli->max(fn ($f) => $f->chiuso_il->year)) + $r->conservazione < $anno;
            })->pluck('id')->collect()->values();
    }

    public function proponi(int $finoA, User $u): Scarto
    {
        $id = $this->scaduti($finoA);
        if ($id->isEmpty()) {
            throw new RuntimeException('Fino a quell\'anno non ci sono documenti da scartare. Contano solo quelli con un tempo di conservazione scaduto e, se sono in un fascicolo, con il fascicolo chiuso.');
        }

        return DB::transaction(function () use ($id, $finoA, $u) {
            $s = Scarto::create(['fino_a' => $finoA, 'autore_id' => $u->id]);
            foreach ($id->chunk(500) as $gruppo) {
                RigaScarto::insert($gruppo->map(fn ($r) => ['scarto_id' => $s->id, 'registrazione_id' => $r])->all());
            }

            return $s;
        });
    }

    /** Elenco da mandare alla Soprintendenza archivistica: l'oggetto delle riservate resta coperto. */
    public function elenco(Scarto $s): string
    {
        $righe = (function () use ($s) {
            foreach ($s->righe()->incluse()->with(['registrazione.voce', 'registrazione.documenti'])->orderBy('registrazione_id')->lazy(300) as $x) {
                $r = $x->registrazione;
                yield [$r->numero_completo, $r->voce?->etichetta ?? 'Non classificato', $r->tipo_documento ?? $r->origine_nome ?? 'Documento', $r->riservata ? 'Riservato' : $r->oggetto, $r->conservazione.($r->conservazione === 1 ? ' anno' : ' anni'), $r->documenti->count(), number_format($r->documenti->sum('dimensione') / 1048576, 2, ',', '')];
            }
        })();

        return PdfRegistro::crea('Elenco dei documenti da scartare', nome_scuola().'. Proposta n. '.$s->id.' del '.$s->created_at->format('d/m/Y').', documenti fino al '.$s->fino_a,
            ['Protocollo' => 26, 'Titolario' => 62, 'Tipo' => 40, 'Oggetto' => 90, 'Conservazione' => 21, 'File' => 12, 'MB' => 18], $righe,
            ['Documenti: '.$s->righe()->incluse()->count().'. I tempi di conservazione sono quelli del massimario adottato dalla scuola.', 'Il dirigente scolastico ________________________________']);
    }

    /** Elimina i file autorizzati e protocolla il verbale. Non si torna indietro. */
    public function esegui(Scarto $s, string $modalita, User $u): Registrazione
    {
        return Cache::lock("scarto-{$s->id}", 600)->get(function () use ($s, $modalita, $u) {
            $s->refresh();
            if ($s->stato !== 'autorizzata') {
                throw new LogicException('Lo scarto si esegue solo dopo l\'autorizzazione.');
            }
            // Dopo la proposta qualcosa può essere cambiato: si elimina solo ciò che è ancora scaduto.
            $ancora = $this->scaduti($s->fino_a, $s)->flip();
            foreach ($s->righe()->incluse()->get() as $x) {
                if (! isset($ancora[$x->registrazione_id])) {
                    $x->update(['esclusa' => 'I dati sono cambiati dopo la proposta: il tempo di conservazione non è più scaduto.']);
                }
            }
            $id = $s->righe()->incluse()->pluck('registrazione_id');
            if ($id->isEmpty()) {
                throw new RuntimeException('Nella proposta non è rimasto nessun documento da scartare.');
            }
            $elenco = $this->elenco($s);
            $ora = now();
            $percorsi = $this->percorsi($id);
            $verbale = DB::transaction(function () use ($s, $id, $ora, $modalita, $u, $elenco) {
                foreach ($id->chunk(500) as $g) {
                    DB::table('protocollo_registrazioni')->whereIn('id', $g)->update(['scartata_il' => $ora, 'updated_at' => $ora]);
                    DB::table('protocollo_variazioni')->insert($g->map(fn ($r) => ['registrazione_id' => $r, 'user_id' => $u->id, 'operatore' => $u->nominativo, 'cosa' => 'scarto', 'dopo' => "File eliminati. Autorizzazione: {$s->autorizzazione}", 'creata_il' => $ora])->values()->all());
                }
                $s->fill(['stato' => 'eseguita', 'eseguito_il' => $ora, 'modalita' => $modalita]);
                $pdf = Pdf::loadView('pdf.protocollo.scarto', ['s' => $s, 'n' => $id->count(), 'chi' => $u])->output();
                $r = $this->protocollo->registra('interno', 'Verbale di scarto dei documenti fino al '.$s->fino_a, [['nome' => 'verbale-di-scarto.pdf', 'contenuto' => $pdf], ['nome' => 'elenco-scarto.pdf', 'contenuto' => $elenco]], ['tipo_documento' => 'Verbale di scarto', 'conservazione' => 9999, 'autore' => $u]);
                $s->verbale_id = $r->id;
                $s->save();

                return $r;
            });
            // I file si cancellano solo quando tutto il resto è scritto.
            $this->archivio->scarta($percorsi);
            LogAttivita::scrivi('scarto', $s, ['documenti' => $id->count()]);

            return $verbale;
        }) ?: throw new RuntimeException('Lo scarto è già in corso.');
    }

    /** File originali e copie firmate, senza quelli che servono anche ad altri protocolli. @return list<string> */
    private function percorsi(Collection $id): array
    {
        $tutti = collect();
        foreach ($id->chunk(500) as $g) {
            $doc = Documento::whereIn('registrazione_id', $g)->pluck('percorso', 'id');
            $copie = DocumentoFirma::where('modello_type', (new Documento)->getMorphClass())->whereIn('modello_id', $doc->keys())->pluck('percorso', 'id');
            $tutti = $tutti->concat($doc)->concat($copie)->concat(Firma::whereIn('documento_id', $copie->keys())->whereNotNull('percorso')->pluck('percorso'));
        }
        $scarti = $id->flip();
        $altrove = $tutti->unique()->chunk(500)->flatMap(fn ($g) => Documento::whereIn('percorso', $g)->get(['percorso', 'registrazione_id'])->reject(fn ($d) => isset($scarti[$d->registrazione_id]))->pluck('percorso'));

        return $tutti->unique()->diff($altrove)->values()->all();
    }
}
