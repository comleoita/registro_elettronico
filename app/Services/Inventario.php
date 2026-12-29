<?php

namespace App\Services;

use App\Models\Incarico;
use App\Models\Inventario\Discarico;
use App\Models\Inventario\Registro;
use App\Models\Inventario\Ricognizione;
use App\Models\Inventario\Rilievo;
use App\Models\Inventario\Variazione;
use App\Models\Magazzino\Bene;
use App\Models\Magazzino\BeneAffidato;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regole degli inventari (D.I. 129/2018, artt. 29-35). È l'unico punto che assegna i numeri e cambia i valori:
 * ogni variazione nasce insieme alla scrittura che la spiega, in ordine di data.
 */
class Inventario
{
    /** Provenienza => [nome, come si determina il valore] (art. 32). */
    public const PROVENIENZE = [
        'acquisto' => ['Acquisto', 'Prezzo di fattura'], 'riscatto' => ['Riscatto da leasing o noleggio', 'Prezzo di fattura'],
        'prodotto' => ['Prodotto dalla scuola', 'Prezzo di costo'], 'dono' => ['Dono', 'Prezzo di stima'], 'concessione' => ['Concesso da un altro ente', 'Valore indicato dall\'ente'],
    ];

    /** Cause che chiudono da sole l'affidamento: il bene non può essere riconsegnato. */
    private const SPARITI = ['furto', 'forza_maggiore'];

    private function rifiuta(string $campo, string $messaggio): never
    {
        throw ValidationException::withMessages([$campo => $messaggio]);
    }

    private bool $dentro = false;

    /** Una scrittura per volta in tutti gli inventari: numeri e date restano in ordine. Più operazioni nello stesso blocco riescono o falliscono insieme. */
    public function scrive(callable $fai): mixed
    {
        if ($this->dentro) {
            return $fai();
        }
        $this->dentro = true;
        try {
            return $this->conBlocco($fai);
        } finally {
            $this->dentro = false;
        }
    }

    private function conBlocco(callable $fai): mixed
    {
        return Cache::lock('inventario', 60)->block(15, fn () => DB::transaction(fn () => Bene::sbloccati($fai)));
    }

    /** Nome del DSGA in carica, per verbali e registri. */
    public static function dsga(): ?string
    {
        return Incarico::attivi()->where('tipo', 'dsga')->with('user')->first()?->user?->nominativo ?? (impostazione('istituto_dsga') ?: null);
    }

    // --- Registri e scritture

    /** @param array{concedente?: ?string, titolo_concessione?: ?string, disposizioni?: ?string} $dati */
    public function registro(string $categoria, array $dati = [], ?string $dal = null): Registro
    {
        $concedente = trim((string) ($dati['concedente'] ?? '')) ?: null;
        if ($concedente && ! trim((string) ($dati['titolo_concessione'] ?? ''))) {
            $trovato = Registro::aperti()->where('categoria', $categoria)->where('concedente', $concedente)->first();

            return $trovato ?? $this->rifiuta('titolo_concessione', 'Indica con quale atto l\'ente ha concesso i beni.');
        }

        return Cache::lock('inventario-registri', 20)->block(10, fn () => Registro::aperti()->where('categoria', $categoria)->where('concedente', $concedente)->first()
            ?? Registro::create(['categoria' => $categoria, 'concedente' => $concedente, 'titolo_concessione' => $dati['titolo_concessione'] ?? null, 'disposizioni' => $dati['disposizioni'] ?? null, 'aperto_il' => $dal ?? today()->format('Y-m-d')]));
    }

    private function controllaData(Registro $r, string $data): void
    {
        $ultima = Variazione::where('registro_id', $r->id)->max('data');
        if ($data > today()->format('Y-m-d')) {
            $this->rifiuta('data', 'La data non può essere futura.');
        }
        if ($ultima && $data < substr((string) $ultima, 0, 10)) {
            $this->rifiuta('data', "{$r->nome}: l'ultima scrittura è del ".Carbon::parse($ultima)->format('d/m/Y').'. Le scritture vanno in ordine di data: usa questa data o una successiva.');
        }
        if ($r->chiuso_il) {
            $this->rifiuta('data', "{$r->nome}: questo inventario è chiuso dal rinnovo.");
        }
    }

    private function annota(Bene $b, Registro $r, string $tipo, string $data, float $variazione, float $valore, string $causale, array $altro = []): Variazione
    {
        $u = auth()->user();

        return Variazione::create($altro + ['registro_id' => $r->id, 'bene_id' => $b->id, 'numero' => $b->numero_inventario, 'data' => $data, 'tipo' => $tipo, 'descrizione' => mb_substr($b->nome.($b->quantita > 1 ? " (n. {$b->quantita})" : '').($b->seriale ? ", matricola {$b->seriale}" : ''), 0, 300),
            'causale' => mb_substr($causale, 0, 300), 'variazione' => round($variazione, 2), 'valore' => round($valore, 2), 'autore_id' => $u?->id, 'operatore' => $u?->nominativo ?? 'Registro elettronico']);
    }

    /** Valore dei titoli: il prezzo di borsa se è più basso del nominale, altrimenti il nominale (art. 32, c. 2). */
    public static function valoreTitolo(array $dettagli): float
    {
        $nominale = (float) ($dettagli['nominale'] ?? 0);
        $borsa = $dettagli['borsa'] ?? null;

        return $borsa !== null && $borsa !== '' ? min($nominale, (float) $borsa) : $nominale;
    }

    private function controllaBene(Registro $r, array $d, bool $soglia = true): void
    {
        foreach (Registro::DETTAGLI[$r->categoria] as $k => [$etichetta, , $serve]) {
            if ($serve && trim((string) ($d['dettagli'][$k] ?? '')) === '') {
                $this->rifiuta("dettagli.$k", "$etichetta: è obbligatorio per questo inventario.");
            }
        }
        if ($r->concedente xor $d['provenienza'] === 'concessione') {
            $this->rifiuta('provenienza', $r->concedente ? 'I beni di un altro ente hanno provenienza "Concesso da un altro ente".' : 'I beni concessi da un altro ente vanno nel suo inventario separato.');
        }
        // La soglia riguarda i beni mobili della scuola; un insieme di pezzi vale per il suo totale.
        // Vale quando si iscrive o si cambia il valore: un bene già iscritto può scendere sotto la soglia (riporto, rinnovo).
        if ($soglia && $r->categoria === 'mobili' && ! $r->concedente && (float) $d['valore'] <= Bene::SOGLIA && ! trim((string) ($d['universalita'] ?? ''))) {
            $this->rifiuta('valore', 'Fino a 200 euro, IVA compresa, il bene non va inventariato, a meno che faccia parte di un insieme che vale di più: in quel caso indica quale.');
        }
    }

    /**
     * Iscrive dei beni, nuovi o già registrati nel magazzino.
     *
     * @param  array  $d  campi del bene: nome, valore, provenienza, titolo_provenienza, dettagli...
     * @return Collection<int, Bene>
     */
    public function iscrivi(Registro $r, array $d, string $data, int $quanti = 1, ?Bene $gia = null): Collection
    {
        if ($r->categoria === 'valori') {
            $d['valore'] = self::valoreTitolo($d['dettagli'] ?? []);
        }
        $this->controllaBene($r, $d);
        if ($gia && ($gia->registro_id || $gia->dismesso_il)) {
            $this->rifiuta('bene', $gia->registro_id ? 'Il bene è già iscritto in un inventario.' : 'Il bene non è più in uso.');
        }

        return $this->scrive(function () use ($r, $d, $data, $quanti, $gia) {
            $r->refresh();
            $this->controllaData($r, $data);
            $numero = (int) Bene::max('numero');

            return collect(range(1, $gia ? 1 : $quanti))->map(function ($i) use ($r, $d, $data, $gia, $numero) {
                $r->increment('ultimo_numero');
                $campi = $d + ['stato' => 'buono'];
                $campi = ['registro_id' => $r->id, 'numero_inventario' => $r->ultimo_numero, 'inventariato_il' => $data, 'valore_iniziale' => $d['valore']] + $campi;
                $b = $gia ? tap($gia)->update($campi) : Bene::create($campi + ['numero' => $numero + $i]);
                $this->annota($b, $r, 'carico', $data, (float) $d['valore'], (float) $d['valore'], self::PROVENIENZE[$d['provenienza']][0].(($d['titolo_provenienza'] ?? null) ? ": {$d['titolo_provenienza']}" : ''));

                return $b;
            });
        });
    }

    /**
     * Riporta un inventario che la scuola teneva altrove, con i suoi numeri. Solo in un registro ancora vuoto.
     *
     * @param  list<array>  $righe  ognuna con 'numero_inventario'
     */
    public function riporta(Registro $r, array $righe, string $data): int
    {
        $numeri = array_map('intval', array_column($righe, 'numero_inventario'));
        if (count($numeri) !== count($righe) || in_array(0, $numeri, true) || count(array_unique($numeri)) !== count($numeri)) {
            $this->rifiuta('file', 'Ogni riga deve avere il suo numero d\'inventario, senza ripetizioni.');
        }

        return $this->scrive(function () use ($r, $righe, $data) {
            $r->refresh();
            if ($r->ultimo_numero || $r->variazioni()->exists()) {
                $this->rifiuta('file', 'Questo inventario contiene già dei beni: si può riportare quello vecchio solo in uno vuoto.');
            }
            $this->controllaData($r, $data);
            $numero = (int) Bene::max('numero');
            foreach (collect($righe)->sortBy(fn ($x) => (int) $x['numero_inventario'])->values() as $i => $d) {
                $b = Bene::create($d + ['numero' => $numero + $i + 1, 'registro_id' => $r->id, 'inventariato_il' => $data, 'valore_iniziale' => $d['valore'], 'stato' => 'buono', 'provenienza' => $r->concedente ? 'concessione' : 'acquisto']);
                $this->annota($b, $r, 'carico', $data, (float) $d['valore'], (float) $d['valore'], 'Riporto dall\'inventario precedente'.(($d['titolo_provenienza'] ?? null) ? ": {$d['titolo_provenienza']}" : ''));
            }
            $r->update(['ultimo_numero' => max(array_map('intval', array_column($righe, 'numero_inventario')))]);

            return count($righe);
        });
    }

    /** Corregge un dato scritto male, valore compreso. La scrittura sbagliata resta e questa la spiega. */
    public function correggi(Bene $b, array $campi, string $motivo, string $data): void
    {
        $r = $this->iscritto($b);
        $campi = array_intersect_key($campi, array_flip(Bene::BLOCCATI)) + ['dettagli' => $b->dettagli];
        unset($campi['registro_id'], $campi['numero_inventario'], $campi['inventariato_il'], $campi['valore_iniziale'], $campi['dismesso_il']);
        if ($r->categoria === 'valori') {
            $campi['valore'] = self::valoreTitolo($campi['dettagli'] ?? []);
        }
        $tutti = $campi + $b->only(['valore', 'provenienza', 'universalita', 'dettagli']);
        $this->controllaBene($r, $tutti, (float) $tutti['valore'] !== (float) $b->valore);
        $this->scrive(function () use ($b, $r, $campi, $motivo, $data) {
            $this->controllaData($r, $data);
            $prima = (float) $b->valore;
            $b->fill($campi);
            if (! $b->isDirty()) {
                $this->rifiuta('motivo', 'Non hai cambiato nulla.');
            }
            if ($b->isDirty('valore')) {
                $b->valore_iniziale = $b->valore;
            }
            $b->save();
            $this->annota($b, $r, 'rettifica', $data, (float) $b->valore - $prima, (float) $b->valore, "Correzione: $motivo");
        });
    }

    /** Iscrizione fatta per errore: il numero resta occupato, il bene torna nel magazzino e si può iscrivere di nuovo. */
    public function annullaIscrizione(Bene $b, string $motivo, string $data): void
    {
        $r = $this->iscritto($b);
        if (BeneAffidato::where('aperto_id', $b->id)->exists()) {
            $this->rifiuta('motivo', 'Il bene è affidato: prima registra la riconsegna.');
        }
        if (DB::table('inventario_discarichi_beni as x')->join('inventario_discarichi as d', 'd.id', '=', 'x.discarico_id')->where('d.stato', 'bozza')->where('x.bene_id', $b->id)->exists()) {
            $this->rifiuta('motivo', 'Il bene è in un provvedimento di discarico in preparazione: prima elimina la bozza.');
        }
        if (Rilievo::where('bene_id', $b->id)->whereHas('ricognizione', fn ($q) => $q->whereNull('chiusa_il'))->exists()) {
            $this->rifiuta('motivo', 'C\'è una ricognizione in corso che comprende il bene: annulla l\'iscrizione dopo averla chiusa.');
        }
        $sue = Variazione::where('registro_id', $r->id)->where('numero', $b->numero_inventario);
        if ((clone $sue)->count() !== 1 || (clone $sue)->where('tipo', 'carico')->doesntExist()) {
            $this->rifiuta('motivo', 'Il bene ha già altre scritture: per toglierlo serve il provvedimento del dirigente.');
        }
        $this->scrive(function () use ($b, $r, $motivo, $data) {
            $this->controllaData($r, $data);
            $this->annota($b, $r, 'scarico', $data, -(float) $b->valore, 0, "Iscrizione per errore: $motivo");
            $b->update(['registro_id' => null, 'numero_inventario' => null, 'inventariato_il' => null, 'valore_iniziale' => null]);
        });
    }

    private function iscritto(Bene $b): Registro
    {
        if (! $b->registro_id || $b->dismesso_il) {
            $this->rifiuta('bene', "{$b->nome}: non è iscritto in un inventario.");
        }

        return $b->registro;
    }

    // --- Discarico (artt. 33 e 34)

    /** @param Collection<int, Bene> $beni */
    public function preparaDiscarico(Collection $beni, string $causa, array $dati = []): Discarico
    {
        if ($beni->isEmpty()) {
            $this->rifiuta('beni', 'Scegli almeno un bene.');
        }
        $beni = Bene::with('registro')->whereIn('id', $beni->pluck('id'))->get();
        foreach ($beni as $b) {
            $r = $this->iscritto($b);
            if ($r->concedente ? ! in_array($causa, ['furto', 'forza_maggiore', 'inservibile', 'restituzione'], true) : $causa === 'restituzione') {
                $this->rifiuta('causa', $r->concedente ? "{$b->nome} è di {$r->concedente}: la scuola non può venderlo o cederlo." : "{$b->nome} è della scuola: non c'è un proprietario a cui restituirlo.");
            }
        }

        return $this->scrive(function () use ($beni, $causa, $dati) {
            $altrove = DB::table('inventario_discarichi_beni as x')->join('inventario_discarichi as d', 'd.id', '=', 'x.discarico_id')->where('d.stato', 'bozza')->whereIn('x.bene_id', $beni->pluck('id'))->value('d.id');
            if ($altrove) {
                $this->rifiuta('beni', "Uno di questi beni è già nel provvedimento di discarico in preparazione n. $altrove.");
            }
            $d = Discarico::create($dati + ['causa' => $causa, 'autore_id' => auth()->id()]);
            $d->righe()->createMany($beni->map(fn ($b) => ['bene_id' => $b->id])->all());

            return $d;
        });
    }

    /** Che cosa manca, secondo la norma, perché il dirigente possa firmare. @return list<string> */
    public function mancaAlDiscarico(Discarico $d): array
    {
        $d->loadMissing(['righe.bene', 'allegati']);
        $c = $d->causa;
        $vuoto = fn (string $k) => trim((string) $d->$k) === '';
        $commissione = count(array_filter($d->commissione ?? [])) < 3;
        $vendita = in_array($c, ['vendita', 'gratuita', 'trattativa'], true);
        $manca = [
            'La motivazione' => $vuoto('motivazione'),
            'L\'esito sulle responsabilità: obbligo di reintegro oppure nessuna responsabilità, con il perché' => $c !== 'restituzione' && ($vuoto('responsabilita') || $vuoto('responsabilita_testo')),
            'Gli estremi della denuncia' => $c === 'furto' && $vuoto('denuncia'),
            'La copia della denuncia fra gli allegati' => $c === 'furto' && $d->allegati->isEmpty(),
            'La relazione del DSGA sulle circostanze' => in_array($c, self::SPARITI, true) && $vuoto('relazione_dsga'),
            'La commissione interna, con almeno tre persone' => ($vendita || $c === 'inservibile' || $c === 'ente') && $commissione,
            'Il verbale della commissione, con la data' => $c === 'inservibile' && ($vuoto('verbale_commissione') || ! $d->verbale_il),
            'Il valore stimato dalla commissione per ogni bene' => ($vendita || $c === 'ente') && $d->righe->contains(fn ($r) => $r->valore_stimato === null),
            'La data dell\'avviso sul sito e agli studenti e il termine per le offerte' => $vendita && (! $d->avviso_il || ! $d->offerte_entro),
            'La fine del termine per le offerte' => $vendita && $d->offerte_entro && $d->offerte_entro->gte(today()),
            'Almeno un\'offerta' => $c === 'vendita' && ! $d->offerte,
            'La conferma che la gara è andata deserta' => in_array($c, ['gratuita', 'trattativa'], true) && ! $d->gara_deserta,
            'A chi va il bene' => ($vendita || in_array($c, ['ente', 'restituzione'], true)) && $vuoto('destinatario'),
            'Il prezzo e gli estremi del versamento' => in_array($c, ['vendita', 'trattativa'], true) && ((float) $d->corrispettivo <= 0 || $vuoto('versamento')),
        ];
        if ($c === 'vendita' && $d->offerte && (float) $d->corrispettivo > 0 && (float) $d->corrispettivo < max(array_map(fn ($o) => (float) ($o['importo'] ?? 0), $d->offerte))) {
            $manca['L\'aggiudicazione alla migliore offerta: il prezzo indicato è più basso'] = true;
        }
        $affidati = BeneAffidato::whereIn('aperto_id', $d->righe->pluck('bene_id'))->pluck('aperto_id')->flip();
        foreach ($d->righe as $r) {
            if ($r->bene->dismesso_il) {
                $manca["{$r->bene->nome}: è già fuori dall'inventario"] = true;
            } elseif (! in_array($c, self::SPARITI, true) && $affidati->has($r->bene_id)) {
                $manca["{$r->bene->nome}: è affidato, prima registra la riconsegna"] = true;
            }
        }

        return array_keys(array_filter($manca));
    }

    /** Il dirigente emette il provvedimento e i beni escono dall'inventario. */
    public function emettiDiscarico(Discarico $d, string $numero, string $data, User $dirigente): void
    {
        abort_unless($dirigente->dirigente(), 403);
        $this->scrive(function () use ($d, $numero, $data, $dirigente) {
            $d->refresh();
            if ($d->emesso()) {
                $this->rifiuta('numero', 'Il provvedimento è già stato emesso.');
            }
            if ($manca = $this->mancaAlDiscarico($d)) {
                $this->rifiuta('numero', 'Prima di emettere manca: '.mb_strtolower(implode('; ', $manca)).'.');
            }
            $d->righe->load('bene.registro');
            $d->righe->pluck('bene.registro')->unique('id')->each(fn ($r) => $this->controllaData($r, $data));
            $d->update(['stato' => 'emesso', 'numero' => $numero, 'data' => $data, 'emesso_da_id' => $dirigente->id, 'dirigente' => $dirigente->nominativo, 'dsga' => self::dsga()]);
            foreach ($d->righe->sortBy('bene.numero_inventario') as $x) {
                $b = $x->bene;
                $this->annota($b, $b->registro, 'scarico', $data, -(float) $b->valore, 0, Discarico::CAUSE[$d->causa].': provvedimento n. '.$numero.' del '.Carbon::parse($data)->format('d/m/Y'), ['discarico_id' => $d->id]);
                if (in_array($d->causa, self::SPARITI, true)) {
                    BeneAffidato::where('aperto_id', $b->id)->get()->each->update(['aperto_id' => null, 'restituito_il' => $data, 'stato_restituzione' => 'mancante', 'note_restituzione' => Discarico::CAUSE[$d->causa], 'ripreso_da' => $dirigente->nominativo]);
                }
                $b->update(['dismesso_il' => $data, 'dismesso_motivo' => Discarico::CAUSE[$d->causa]]);
            }
        });
    }

    // --- Ricognizione, rinnovo e passaggio di consegne

    public function apriRicognizione(string $tipo, array $dati): Ricognizione
    {
        return $this->scrive(function () use ($tipo, $dati) {
            if (Ricognizione::whereNull('chiusa_il')->exists()) {
                $this->rifiuta('tipo', 'C\'è già una ricognizione in corso: prima chiudila.');
            }
            $x = Ricognizione::create($dati + ['tipo' => $tipo, 'autore_id' => auth()->id()]);
            Bene::whereHas('registro', fn ($q) => $q->aperti())->whereNull('dismesso_il')->orderBy('id')->chunk(500, fn ($beni) => DB::table('inventario_rilievi')->insert(
                $beni->map(fn ($b) => ['ricognizione_id' => $x->id, 'bene_id' => $b->id, 'descrizione' => $b->nome, 'stato' => $b->stato, 'aula_id' => $b->aula_id, 'valore_prima' => $b->valore])->all()));

            return $x;
        });
    }

    /** Valore dopo l'ammortamento a quote costanti, con le percentuali decise dalla scuola. Vuoto se non si può calcolare. */
    public static function valoreAmmortizzato(Bene $b, ?Carbon $al = null): ?float
    {
        $quota = json_decode((string) impostazione('inventario_ammortamenti', '{}'), true)[$b->categoria ?? ''] ?? null;
        $dal = $b->acquistato_il ?? $b->inventariato_il;
        if ($b->registro?->concedente || in_array($b->registro?->categoria, Registro::SENZA_AMMORTAMENTO, true)) {
            return (float) $b->valore;
        }
        if ($quota === null || ! $dal || $b->valore_iniziale === null) {
            return null;
        }

        return max(0, round((float) $b->valore_iniziale * (1 - (float) $quota / 100 * (int) $dal->diffInYears($al ?? today())), 2));
    }

    /** Che cosa manca per chiudere. @return list<string> */
    public function mancaAllaRicognizione(Ricognizione $x): array
    {
        $manca = [];
        if ($n = $x->rilievi()->whereNull('esito')->count()) {
            $manca[] = $n === 1 ? 'Un bene da controllare' : "$n beni da controllare";
        }
        if ($x->tipo === 'consegne') {
            foreach (Ricognizione::INTERVENUTI as $k => $nome) {
                if (! trim((string) ($x->intervenuti[$k] ?? ''))) {
                    $manca[] = "Il nome di: $nome";
                }
            }
            if (! $x->cessazione_il) {
                $manca[] = 'La data in cui il DSGA lascia l\'ufficio';
            }
        } elseif (count(array_filter($x->commissione ?? [])) < 3) {
            $manca[] = 'La commissione, con almeno tre persone';
        }
        if ($x->tipo === 'rinnovo') {
            $propri = fn ($q) => $q->whereNull('dismesso_il')->whereHas('registro', fn ($r) => $r->whereNull('concedente'));
            if ($n = $x->rilievi()->whereIn('esito', ['mancante', 'inservibile'])->whereHas('bene', $propri)->count()) {
                $manca[] = ($n === 1 ? 'Il discarico di un bene mancante' : "Il discarico di $n beni mancanti").' o non più utilizzabili';
            }
            if ($n = $x->rilievi()->where('esito', 'non_iscritto')->whereNull('bene_id')->count()) {
                $manca[] = ($n === 1 ? 'L\'iscrizione di un bene trovato' : "L'iscrizione di $n beni trovati").' e non iscritti';
            }
            if ($n = $x->rilievi()->whereIn('esito', ['trovato', 'non_iscritto'])->whereNull('valore_nuovo')->whereHas('bene', $propri)->count()) {
                $manca[] = $n === 1 ? 'Il valore aggiornato di un bene' : "Il valore aggiornato di $n beni";
            }
            $fuori = Bene::whereNull('dismesso_il')->whereHas('registro', fn ($q) => $q->aperti()->whereNull('concedente'))->whereNotIn('id', $x->rilievi()->whereNotNull('bene_id')->select('bene_id'))->count();
            if ($fuori) {
                $manca[] = $fuori === 1 ? 'Un bene iscritto dopo l\'inizio: aggiungilo al controllo' : "$fuori beni iscritti dopo l'inizio: aggiungili al controllo";
            }
        }

        return $manca;
    }

    /** Aggiunge al controllo i beni iscritti dopo l'inizio. */
    public function aggiungiNuovi(Ricognizione $x): int
    {
        $nuovi = Bene::whereNull('dismesso_il')->whereHas('registro', fn ($q) => $q->aperti())->whereNotIn('id', $x->rilievi()->whereNotNull('bene_id')->select('bene_id'))->get();
        $x->rilievi()->createMany($nuovi->map(fn ($b) => ['bene_id' => $b->id, 'descrizione' => $b->nome, 'stato' => $b->stato, 'aula_id' => $b->aula_id, 'valore_prima' => $b->valore])->all());

        return $nuovi->count();
    }

    public function chiudiRicognizione(Ricognizione $x, string $data): void
    {
        $this->scrive(function () use ($x, $data) {
            $x->refresh();
            if ($x->chiusa_il) {
                $this->rifiuta('data', 'La ricognizione è già chiusa.');
            }
            if ($data < $x->dal->format('Y-m-d') || $data > today()->format('Y-m-d')) {
                $this->rifiuta('data', 'La data va dall\'inizio della ricognizione a oggi.');
            }
            if ($manca = $this->mancaAllaRicognizione($x)) {
                $this->rifiuta('data', 'Prima di chiudere manca: '.implode('; ', $manca).'.');
            }
            // Aula e stato si aggiornano già durante il controllo: qui restano solo i beni non trovati.
            Bene::whereNull('dismesso_il')->whereIn('id', $x->rilievi()->where('esito', 'mancante')->select('bene_id'))->get()->each->update(['stato' => 'mancante']);
            if ($x->tipo === 'rinnovo') {
                foreach (Registro::aperti()->whereNull('concedente')->orderBy('id')->get() as $r) {
                    $this->rinnova($r, $x, $data);
                }
            }
            $x->update(['chiusa_il' => $data]);
        });
    }

    /** Chiude l'inventario e ne apre uno nuovo, con numeri nuovi e valori aggiornati. */
    private function rinnova(Registro $vecchio, Ricognizione $x, string $data): void
    {
        $this->controllaData($vecchio, $data);
        $valori = $x->rilievi()->whereNotNull('bene_id')->pluck('valore_nuovo', 'bene_id');
        $nuovo = Registro::create(['categoria' => $vecchio->categoria, 'aperto_il' => $data, 'precedente_id' => $vecchio->id]);
        foreach (Bene::where('registro_id', $vecchio->id)->whereNull('dismesso_il')->orderBy('numero_inventario')->get() as $i => $b) {
            [$n, $prima, $dopo] = [$b->numero_inventario, (float) $b->valore, (float) $valori[$b->id]];
            $this->annota($b, $vecchio, 'rinnovo', $data, -$prima, 0, 'Passa al nuovo inventario con il numero '.($i + 1), ['ricognizione_id' => $x->id]);
            $b->update(['registro_id' => $nuovo->id, 'numero_inventario' => $i + 1, 'valore' => $dopo]);
            $this->annota($b, $nuovo, 'carico', $data, $dopo, $dopo, "Dall'inventario precedente, numero $n, valore ".Magazzino::euro($prima), ['ricognizione_id' => $x->id]);
        }
        $nuovo->update(['ultimo_numero' => Bene::where('registro_id', $nuovo->id)->count()]);
        $vecchio->update(['chiuso_il' => $data]);
    }

    // --- Situazione e scadenze

    /** Consistenza di ogni inventario in un anno, dalle scritture. @return Collection<int, array{registro: Registro, inizio: float, aumenti: float, diminuzioni: float, fine: float, beni: int}> */
    public function situazione(string $dal, string $al): Collection
    {
        $somme = Variazione::where('data', '<=', $al)->toBase()->selectRaw('registro_id, sum(case when data < ? then variazione else 0 end) as inizio, sum(case when data >= ? and variazione > 0 then variazione else 0 end) as aumenti, sum(case when data >= ? and variazione < 0 then variazione else 0 end) as diminuzioni', [$dal, $dal, $dal])->groupBy('registro_id')->get()->keyBy('registro_id');
        $entrati = Variazione::where('data', '<=', $al)->toBase()->selectRaw("registro_id, sum(case when tipo = 'carico' then 1 when tipo in ('scarico', 'rinnovo') then -1 else 0 end) as n")->groupBy('registro_id')->pluck('n', 'registro_id');

        return Registro::whereIn('id', $somme->keys())->orderBy('id')->get()->map(fn ($r) => ['registro' => $r, 'inizio' => round((float) $somme[$r->id]->inizio, 2), 'aumenti' => round((float) $somme[$r->id]->aumenti, 2), 'diminuzioni' => round(-(float) $somme[$r->id]->diminuzioni, 2),
            'fine' => round((float) $somme[$r->id]->inizio + (float) $somme[$r->id]->aumenti + (float) $somme[$r->id]->diminuzioni, 2), 'beni' => (int) ($entrati[$r->id] ?? 0)]);
    }

    /** Prossima ricognizione (5 anni) e prossimo rinnovo (10 anni). @return array<string, ?Carbon> */
    public function scadenze(): array
    {
        $primo = Registro::min('aperto_il');
        $ultima = function (array $tipi, string $chiave) use ($primo) {
            $date = array_filter([Ricognizione::whereIn('tipo', $tipi)->max('chiusa_il'), impostazione($chiave)]);

            return $date ? Carbon::parse(max(array_map(fn ($d) => substr((string) $d, 0, 10), $date))) : ($primo ? Carbon::parse($primo) : null);
        };

        return ['ricognizione' => $ultima(array_keys(Ricognizione::TIPI), 'inventario_ultima_ricognizione')?->addYears(5), 'rinnovo' => $ultima(['rinnovo'], 'inventario_ultimo_rinnovo')?->addYears(10)];
    }
}
