<?php

namespace App\Services;

use App\Http\Controllers\CompetenzeController;
use App\Http\Controllers\RiunioneController;
use App\Http\Controllers\ScrutinioController;
use App\Models\AccessoAtti;
use App\Models\Alunno;
use App\Models\Assemblea;
use App\Models\Attestato;
use App\Models\Autorizzazione;
use App\Models\Certificato;
use App\Models\CertificazioneCompetenze;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Delibera;
use App\Models\DocumentoAlunno;
use App\Models\DocumentoDidattico;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Nomina;
use App\Models\Erasmus\Atto;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Documento as DocumentoErasmus;
use App\Models\Erasmus\Partecipante as PartecipanteErasmus;
use App\Models\Erasmus\Progetto as ProgettoErasmus;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Documento;
use App\Models\Fsl\Percorso;
use App\Models\Incarico;
use App\Models\Inventario\Discarico;
use App\Models\Inventario\Ricognizione;
use App\Models\Magazzino\Affidamento;
use App\Models\Modulo;
use App\Models\Nota;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Regola;
use App\Models\Richiesta;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Services\Erasmus\Archivio as ArchivioErasmus;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Come ogni documento del registro diventa un protocollo: oggetto, versione, file, corrispondenti e fascicoli.
 * I tipi stanno in config/protocollo.php; qui c'è un metodo per ogni modello.
 */
class DocumentiProtocollo
{
    /** Tipo di protocollo di una richiesta online, alla presentazione o alla risposta. */
    public static function tipoRichiesta(Richiesta $r, bool $esito = false): string
    {
        return $r->codice === Modulo::EVACUAZIONE ? 'evacuazione' : ($esito ? 'esito_' : 'richiesta_').match (true) {
            $r->codice === 'gita' => 'gita', $r->personale() => 'docente', default => $r->alunno_id ? 'famiglia' : 'docente'
        };
    }

    public static function tipoDidattico(DocumentoDidattico $d): string
    {
        return $d->tipo === 'documento_maggio' ? 'documento_maggio' : 'documento_didattico';
    }

    public static function tipoAlunno(DocumentoAlunno $d): string
    {
        return $d->riservato || in_array($d->tipo, DocumentoAlunno::SEMPRE_RISERVATI, true) ? 'documento_riservato' : 'documento_studente';
    }

    /** Dati per l'elenco "da protocollare": senza creare il file. @return array{verso: string, oggetto: string, versione: string, riservata: bool} */
    public function descrivi(string $tipo, Model $m, string $fase = ''): array
    {
        $d = $this->dati($tipo, $m, $fase);

        return ['verso' => config("protocollo.tipi.$tipo.verso"), 'oggetto' => $d['oggetto'], 'versione' => $d['versione'], 'riservata' => $this->riservata($tipo, $d)];
    }

    /** @return array{verso: string, oggetto: string, versione: string, documenti: list<array>, opzioni: array} */
    public function prepara(string $tipo, Model $m, string $fase = ''): array
    {
        $d = $this->dati($tipo, $m, $fase);
        $regola = Regola::per($tipo);

        return [
            'verso' => config("protocollo.tipi.$tipo.verso"), 'oggetto' => $d['oggetto'], 'versione' => $d['versione'], 'documenti' => $d['documenti'](),
            'opzioni' => [
                'tipo_documento' => $d['nome'] ?? null, 'corrispondenti' => $d['corrispondenti'] ?? [], 'voce' => $regola->voce ?? $d['voce'] ?? null, 'riservata' => $this->riservata($tipo, $d),
                'conservazione' => config("protocollo.tipi.$tipo.conservazione"), 'fascicoli' => $regola->fascicola ? ($d['fascicoli'] ?? fn () => [])() : [],
            ] + array_filter(['risposta_a' => $d['risposta_a'] ?? null]),
        ];
    }

    private function riservata(string $tipo, array $d): bool
    {
        return config("protocollo.tipi.$tipo.sempre_riservata", false) || Regola::per($tipo)->riservata || ($d['riservata'] ?? false);
    }

    private function dati(string $tipo, Model $m, string $fase): array
    {
        return match (true) {
            $m instanceof Circolare => $this->circolare($m),
            $m instanceof AccessoAtti => app(\App\Services\AccessoAtti::class)->protocollo($tipo, $m),
            $m instanceof Richiesta => $this->richiesta($tipo, $m, $fase),
            $m instanceof Assemblea => $this->assemblea($tipo, $m),
            $m instanceof Autorizzazione => $tipo === 'autorizzazione' ? $this->autorizzazione($m) : $this->gita($tipo, $m),
            $m instanceof DocumentoDidattico => $this->didattico($m),
            $m instanceof Scrutinio => $tipo === 'pagella' ? $this->pagella($m, $fase) : $this->scrutinio($tipo, $m),
            $m instanceof CertificazioneCompetenze => $this->competenze($m),
            $m instanceof Nota => $this->nota($tipo, $m),
            $m instanceof Riunione => $this->riunione($tipo, $m),
            $m instanceof Delibera => $this->delibera($m),
            $m instanceof Attestato => $this->attestato($m),
            $m instanceof Certificato => $this->certificato($m),
            $m instanceof DocumentoAlunno => $this->alunno($m),
            $m instanceof Elezione => $this->elezione($tipo, $m),
            $m instanceof Nomina => $this->nomina($m),
            $m instanceof Incarico => $this->incarico($m),
            $m instanceof Affidamento => $tipo === 'verbale_riconsegna' ? $this->riconsegna($m, $fase) : $this->affidamento($m),
            $m instanceof Discarico => $this->discarico($m),
            $m instanceof Ricognizione => $this->ricognizione($m),
            $m instanceof Convenzione => $this->convenzione($m),
            $m instanceof Percorso => $this->patto($m),
            $m instanceof Avviso => $this->avvisoErasmus($tipo, $m),
            $m instanceof Candidatura => $this->candidaturaErasmus($m),
            $m instanceof Atto => $this->attoErasmus($m),
            $m instanceof DocumentoErasmus => $this->documentoErasmus($m),
            default => throw new InvalidArgumentException('Documento non previsto dal protocollo.'),
        };
    }

    /** Documenti dell'anno in corso già pronti, con o senza numero: servono solo a chi vuole recuperarli. */
    public function esistenti(string $tipo): Builder
    {
        $anno = anno_corrente()?->id;
        $richieste = fn (array $si, bool $esito) => Richiesta::where('anno_scolastico_id', $anno)->where(fn ($q) => $q->whereNull('regole')->orWhere('regole->protocolla', true))->where('stato', '!=', 'annullata')->when($esito, fn ($q) => $q->whereHas('passaggi', fn ($p) => $p->whereIn('stato', ['accolta', 'respinta'])))->where($si[0]);
        $gita = [fn ($q) => $q->where('codice', 'gita')];
        $docente = [fn ($q) => $q->where(fn ($w) => $w->whereNull('codice')->orWhereNotIn('codice', ['gita', Modulo::EVACUAZIONE]))->whereNull('alunno_id')];
        $famiglia = [fn ($q) => $q->whereNotNull('alunno_id')->where(fn ($w) => $w->whereNull('codice')->orWhereNotIn('codice', ['gita', Modulo::EVACUAZIONE]))];
        $scrutini = Scrutinio::where('stato', 'chiuso')->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $anno));

        $firmati = fn ($q) => $q->where('tipo', 'firmato')->whereNull('sostituito_il');

        $inizio = fn () => anno_corrente()?->inizio->format('Y-m-d') ?? today()->format('Y-m-d');

        return match ($tipo) {
            'richiesta_accesso' => AccessoAtti::whereNull('annullata_il')->whereYear('arrivata_il', now()->year),
            'esito_accesso' => AccessoAtti::whereNull('annullata_il')->whereNotNull('esito')->whereYear('arrivata_il', now()->year),
            'circolare', 'comunicazione' => Circolare::where('anno_scolastico_id', $anno)->whereNotNull('pubblicata_il')->where('tipo', $tipo === 'circolare' ? '=' : '!=', 'circolare'),
            'richiesta_docente', 'esito_docente' => $richieste($docente, $tipo === 'esito_docente'),
            'richiesta_gita', 'esito_gita' => $richieste($gita, $tipo === 'esito_gita'),
            'richiesta_famiglia', 'esito_famiglia' => $richieste($famiglia, $tipo === 'esito_famiglia'),
            'richiesta_assemblea' => Assemblea::where('anno_scolastico_id', $anno)->where('stato', '!=', 'annullata'),
            'esito_assemblea' => Assemblea::where('anno_scolastico_id', $anno)->where('stato', '!=', 'annullata')->whereNotNull('decisa_il'),
            'evacuazione' => Richiesta::where('anno_scolastico_id', $anno)->where('codice', Modulo::EVACUAZIONE)->where('stato', '!=', 'annullata'),
            'autorizzazione' => Autorizzazione::where('anno_scolastico_id', $anno)->whereNotNull('pubblicata_il')->whereNull('annullata_il'),
            'documento_maggio' => DocumentoDidattico::where('anno_scolastico_id', $anno)->where('stato', 'approvato')->where('tipo', 'documento_maggio'),
            'documento_didattico' => DocumentoDidattico::where('anno_scolastico_id', $anno)->where('stato', 'approvato')->where('tipo', '!=', 'documento_maggio'),
            'pagella' => $scrutini->whereNotNull('pubblicato_il'),
            'tabellone' => $scrutini,
            // Con una riunione collegata il verbale è quello della riunione.
            'verbale_scrutinio' => $scrutini->whereNotExists(fn ($q) => $q->from('riunioni')->whereColumn('riunioni.classe_id', 'scrutini.classe_id')->whereColumn('riunioni.periodo_id', 'scrutini.periodo_id')->where('riunioni.stato', '!=', 'annullata')),
            'competenze' => CertificazioneCompetenze::where('da_rilasciare', true)->whereIn('scrutinio_id', $scrutini->select('id')),
            'nota', 'provvedimento' => Nota::whereNull('annullata_il')->whereNotNull('alunno_id')->where('tipo', 'disciplinare')->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $anno))->where(fn ($q) => $tipo === 'provvedimento' ? $q->where('provvedimento', '!=', '') : $q->whereNull('provvedimento')->orWhere('provvedimento', '')),
            'convocazione' => Riunione::where('anno_scolastico_id', $anno)->whereNotNull('convocata_il')->whereNotNull('convocazione')->where('stato', '!=', 'annullata'),
            'verbale' => Riunione::where('anno_scolastico_id', $anno)->where('stato', 'terminata')->whereNotNull('verbale'),
            'delibera' => Delibera::whereHas('riunione', fn ($q) => $q->where('anno_scolastico_id', $anno)->where('stato', 'terminata')),
            'attestato' => Attestato::where('anno_scolastico_id', $anno)->whereNull('annullato_il'),
            'certificato' => Certificato::where('anno', now()->year)->whereNull('annullato_il'),
            'manifesto_elezione' => Elezione::where('anno_scolastico_id', $anno)->whereNotNull('manifesto_il')->where('stato', '!=', 'annullata'),
            'verbale_elezione', 'eletti_elezione' => Elezione::where('anno_scolastico_id', $anno)->where('stato', 'proclamata'),
            'nomina_elezione' => Nomina::whereHas('collegio.elezione', fn ($q) => $q->where('anno_scolastico_id', $anno)),
            'nomina_incarico' => Incarico::where('anno_scolastico_id', $anno)->whereNotNull('decreto'),
            'verbale_affidamento' => Affidamento::where('dal', '>=', anno_corrente()?->inizio->format('Y-m-d') ?? today()->format('Y-m-d')),
            'verbale_riconsegna' => Affidamento::whereHas('righe', fn ($q) => $q->whereNotNull('riconsegna')->where('restituito_il', '>=', anno_corrente()?->inizio->format('Y-m-d') ?? today()->format('Y-m-d'))),
            'discarico_inventario' => Discarico::where('stato', 'emesso'),
            'verbale_ricognizione' => Ricognizione::whereNotNull('chiusa_il'),
            'convenzione_fsl' => Convenzione::whereHas('documenti', $firmati),
            'patto_fsl' => Percorso::whereHas('documenti', $firmati)->where('dal', '>=', anno_corrente()?->inizio->format('Y-m-d') ?? today()->format('Y-m-d')),
            'avviso_erasmus' => Avviso::pubblicati()->whereDate('pubblicato_il', '>=', $inizio()),
            'graduatoria_erasmus' => Avviso::whereDate('definitiva_il', '>=', $inizio()),
            'candidatura_erasmus' => Candidatura::whereDate('confermata_il', '>=', $inizio())->whereNull('ritirata_il'),
            'atto_erasmus' => Atto::whereDate('emesso_il', '>=', $inizio()),
            'documento_erasmus' => DocumentoErasmus::whereIn('tipo', DocumentoErasmus::DA_PROTOCOLLARE)->whereDate('created_at', '>=', $inizio()),
            'documento_riservato' => DocumentoAlunno::where(fn ($q) => $q->where('riservato', true)->orWhereIn('tipo', DocumentoAlunno::SEMPRE_RISERVATI)),
            'documento_studente' => DocumentoAlunno::where('riservato', false)->whereNotIn('tipo', DocumentoAlunno::SEMPRE_RISERVATI),
        };
    }

    /** Fasi di un documento: una sola, tranne le pagelle, che sono una per studente. @return list<string> */
    public function fasi(string $tipo, Model $m): array
    {
        // Un verbale per ogni riconsegna dello stesso affidamento.
        if ($tipo === 'verbale_riconsegna') {
            return $m->righe()->whereNotNull('riconsegna')->distinct()->orderBy('riconsegna')->pluck('riconsegna')->map(fn ($n) => "riconsegna:$n")->all();
        }

        return $tipo === 'pagella' ? app(GestoreScrutinio::class)->alunni($m->loadMissing(['classe', 'periodo']))->map(fn ($a) => "alunno:{$a->id}")->values()->all() : [''];
    }

    private static function pdf(string $nome, string $vista, array $dati, string $verso = 'portrait'): array
    {
        return ['nome' => Str::slug($nome).'.pdf', 'mime' => 'application/pdf', 'contenuto' => Pdf::loadView($vista, $dati)->setPaper('a4', $verso)->output()];
    }

    private static function allegati(iterable $allegati): array
    {
        return collect($allegati)->map(fn ($a) => Protocollo::daAllegato($a))->values()->all();
    }

    private static function impronta(mixed ...$valori): string
    {
        return hash('sha256', json_encode($valori));
    }

    private function avvisoErasmus(string $tipo, Avviso $a): array
    {
        $a->loadMissing('progetto');
        $graduatoria = $tipo === 'graduatoria_erasmus';
        $nome = $graduatoria ? 'Graduatoria' : 'Avviso di selezione';

        return [
            'oggetto' => "$nome: {$a->titolo} ({$a->progetto->nome})", 'versione' => $graduatoria ? self::impronta((string) $a->definitiva_il, '') : self::impronta($a->titolo, $a->testo), 'nome' => $nome,
            'documenti' => fn () => [$graduatoria ? self::pdf("graduatoria-{$a->id}", 'pdf.erasmus.graduatoria', ['a' => $a, 'elenco' => $a->candidature()->valide()->orderByRaw('posizione is null')->orderBy('posizione')->get()]) : self::pdf("avviso-{$a->id}", 'pdf.erasmus.avviso', ['a' => $a])],
            'corrispondenti' => [['ruolo' => 'destinatario', 'nome' => $a::DESTINATARI[$a->destinatari]]],
            'fascicoli' => fn () => [$this->fascicoloErasmus($a->progetto)],
        ];
    }

    private function candidaturaErasmus(Candidatura $c): array
    {
        $c->loadMissing(['avviso.progetto', 'alunno', 'user']);

        return [
            'oggetto' => "Candidatura di {$c->nominativo}: {$c->avviso->titolo}", 'versione' => self::impronta($c->motivazione, (string) $c->titoli.$c->lingue), 'nome' => 'Candidatura',
            'documenti' => fn () => [self::pdf("candidatura-{$c->codice}", 'pdf.erasmus.candidatura', ['c' => $c])],
            'corrispondenti' => [Protocollo::persona($c->alunno ?? $c->user)],
            'fascicoli' => fn () => [$this->fascicoloErasmus($c->avviso->progetto)],
        ];
    }

    private function attoErasmus(Atto $a): array
    {
        $s = $a->soggetto;
        $p = $a->mobilitaDi()->progetto;
        $chi = $s instanceof PartecipanteErasmus ? $s : null;

        return [
            'oggetto' => "{$a->nome} {$a->codice}: ".($chi ? $chi->nominativo : $s->titolo)." ({$p->nome})", 'versione' => self::impronta($a->codice, $a->testo), 'nome' => $a->nome,
            'documenti' => fn () => [self::pdf($a->codice, 'pdf.erasmus.atto', ['a' => $a])],
            'corrispondenti' => $chi && ! $chi->esterno() ? [Protocollo::persona($chi->alunno ?? $chi->user, 'destinatario')] : [['ruolo' => 'destinatario', 'nome' => $chi?->nominativo ?? $s->partner?->nome ?? $s->titolo]],
            'fascicoli' => fn () => array_values(array_filter([$this->fascicoloErasmus($p), $chi?->alunno ? app(Fascicoli::class)->studente($chi->alunno) : ($chi?->user ? app(Fascicoli::class)->personale($chi->user) : null)])),
        ];
    }

    private function documentoErasmus(DocumentoErasmus $d): array
    {
        $s = $d->soggetto;
        $p = $d->progettoDi();
        $chi = $s instanceof PartecipanteErasmus && ! $s->esterno() ? ($s->alunno ?? $s->user) : null;

        return [
            'oggetto' => "{$d->descrizione}: ".($s instanceof PartecipanteErasmus ? "{$s->nominativo}, " : '').$p->nome, 'versione' => $d->sha256, 'nome' => $d->descrizione,
            'documenti' => fn () => [['nome' => $d->nome, 'mime' => $d->mime, 'contenuto' => app(ArchivioErasmus::class)->leggi($d)]],
            'corrispondenti' => [$chi ? Protocollo::persona($chi) : ['ruolo' => 'mittente', 'tipo' => 'ente', 'nome' => 'Progetto '.$p->titolo]],
            'fascicoli' => fn () => array_values(array_filter([$this->fascicoloErasmus($p), $chi instanceof Alunno ? app(Fascicoli::class)->studente($chi) : null])),
        ];
    }

    private function fascicoloErasmus(ProgettoErasmus $p): Fascicolo
    {
        return app(Fascicoli::class)->affare($p, "Erasmus ed eTwinning: {$p->nome}", 'IV.6');
    }

    /** La copia firmata così com'è arrivata, scansione o file firmato digitalmente. */
    private static function firmato(Documento $d): array
    {
        return ['nome' => $d->nome, 'mime' => $d->mime, 'contenuto' => app(ConvenzioniFsl::class)->leggi($d)];
    }

    private function convenzione(Convenzione $c): array
    {
        $c->loadMissing(['struttura', 'documenti']);
        $d = $c->firmata ?? throw new RuntimeException('La convenzione non ha ancora una copia firmata.');

        return [
            'oggetto' => "Convenzione {$c->codice} per la formazione scuola-lavoro: {$c->struttura->nome}, dal {$c->dal->format('d/m/Y')} al {$c->al->format('d/m/Y')}", 'versione' => $d->sha256, 'nome' => 'Convenzione',
            'documenti' => fn () => [self::firmato($d)],
            'corrispondenti' => [['ruolo' => 'mittente', 'tipo' => $c->struttura->tipo === 'pa' ? 'pa' : 'ente', 'nome' => $c->struttura->nome]],
            'fascicoli' => fn () => [app(Fascicoli::class)->affare($c->struttura, "Formazione scuola-lavoro: {$c->struttura->nome}", 'IV.6')],
        ];
    }

    private function patto(Percorso $p): array
    {
        $p->loadMissing(['alunno', 'convenzione.struttura', 'documenti']);
        $d = $p->firmata ?? throw new RuntimeException('Il patto formativo non ha ancora una copia firmata.');

        return [
            'oggetto' => "Patto formativo {$p->codice}: {$p->alunno->nominativo}, {$p->convenzione->struttura->nome}", 'versione' => $d->sha256, 'nome' => 'Patto formativo',
            'documenti' => fn () => [self::firmato($d)],
            'corrispondenti' => [Protocollo::persona($p->alunno)],
            'fascicoli' => fn () => [app(Fascicoli::class)->studente($p->alunno)],
        ];
    }

    private function circolare(Circolare $c): array
    {
        $c->loadMissing(['regole', 'autore', 'annoScolastico', 'allegati']);

        return [
            'oggetto' => "{$c->protocollo}: {$c->titolo}", 'versione' => self::impronta($c->titolo, $c->testo), 'nome' => $c->tipo === 'circolare' ? 'Circolare' : 'Comunicazione',
            'documenti' => fn () => [self::pdf($c->protocollo, 'pdf.circolare', ['circolare' => $c]), ...self::allegati($c->allegati)],
            'corrispondenti' => $c->regole->map(fn ($r) => ['ruolo' => 'destinatario', 'nome' => $r->etichetta])->unique('nome')->values()->all(),
            'fascicoli' => fn () => [app(Fascicoli::class)->serie($c->tipo === 'circolare' ? 'Circolari' : 'Comunicazioni', $c->annoScolastico, 'I.1')],
        ];
    }

    private function richiesta(string $tipo, Richiesta $r, string $fase): array
    {
        $r->loadMissing(['alunno', 'classe', 'autore', 'allegati', 'annoScolastico', 'passaggi.user', 'protocolli']);
        $esito = str_starts_with($tipo, 'esito_');
        $decisione = $esito ? $r->passaggi->whereIn('stato', ['accolta', 'respinta'])->last() : null;
        if ($esito && ! $decisione) {
            throw new RuntimeException('La richiesta non ha ancora una risposta.');
        }
        // Le richieste possono contenere motivi personali: l'oggetto dice solo di che cosa si tratta.
        $chi = $r->alunno?->nominativo ?? $r->autore->nominativo;
        $oggetto = ($esito ? 'Risposta: ' : '').$r->titolo.' - '.$chi.($r->dal ? ', '.$r->periodo : '').($esito ? ' ('.mb_strtolower(Richiesta::STATI[$decisione->stato]).')' : '');
        $fascicoli = app(Fascicoli::class);

        return [
            'oggetto' => $oggetto, 'versione' => $esito ? "passaggio:{$decisione->id}" : 'presentazione', 'nome' => $esito ? 'Risposta' : 'Richiesta',
            'documenti' => fn () => [self::pdf(($esito ? 'risposta-' : 'richiesta-').$r->id, 'pdf.richiesta', ['r' => $r]), ...($esito ? [] : self::allegati($r->allegati))],
            'corrispondenti' => [Protocollo::persona($r->autore, $esito ? 'destinatario' : 'mittente', $r->alunno)],
            'fascicoli' => fn () => match (true) {
                $r->alunno !== null => [$fascicoli->studente($r->alunno)],
                $r->codice === Modulo::EVACUAZIONE => [$fascicoli->serie('Prove di evacuazione', $r->annoScolastico, 'VI.9')],
                default => [$fascicoli->personale($r->autore)],
            },
            'risposta_a' => $esito ? $r->ultimoProtocollo(self::tipoRichiesta($r)) : null,
        ];
    }

    private function assemblea(string $tipo, Assemblea $a): array
    {
        $a->loadMissing(['classe', 'autore', 'annoScolastico', 'decisore', 'protocolli']);
        $esito = $tipo === 'esito_assemblea';
        if ($esito && ! $a->decisa_il) {
            throw new RuntimeException('La richiesta non ha ancora una risposta.');
        }

        return [
            'oggetto' => ($esito ? 'Risposta: ' : '').'Richiesta di '.mb_strtolower($a->titolo).($a->classe ? " {$a->classe->nome}" : '').', '.$a->data->format('d/m/Y').($esito ? ($a->stato === 'respinta' ? ' (non approvata)' : ' (approvata)') : ''),
            'versione' => $esito ? 'risposta' : 'presentazione', 'nome' => $esito ? 'Risposta' : 'Richiesta',
            'documenti' => fn () => [self::pdf(($esito ? 'risposta-' : 'richiesta-').'assemblea-'.$a->id, 'pdf.assemblea', ['a' => $a, 'esito' => $esito])],
            'corrispondenti' => [Protocollo::persona($a->autore, $esito ? 'destinatario' : 'mittente')],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Assemblee degli studenti', $a->annoScolastico, 'II.8')],
            'risposta_a' => $esito ? $a->ultimoProtocollo('richiesta_assemblea') : null,
        ];
    }

    /** Richiesta del docente per un'uscita e relativa risposta. */
    private function gita(string $tipo, Autorizzazione $a): array
    {
        $a->loadMissing(['accompagnatori', 'allegati', 'autore', 'approvatore']);
        $esito = $tipo === 'esito_gita';
        $classi = Classe::whereIn('id', $a->alunni()->pluck('autorizzazione_alunno.classe_id')->unique())->get();

        return [
            'oggetto' => ($esito ? 'Risposta: ' : '').'Richiesta di '.mb_strtolower(Autorizzazione::TIPI[$a->tipo]).": {$a->titolo}, {$a->periodo} - {$a->autore->nominativo}".($esito ? ($a->approvata_il ? ' (approvata)' : ' (non approvata)') : ''),
            'versione' => ($esito ? ($a->approvata_il ? 'si' : 'no') : 'invio').':'.self::impronta($a->titolo, $a->testo, $a->dal, $a->al, $a->classi, $a->accompagnatori->pluck('id')->all(), $a->motivo_rifiuto), 'nome' => $esito ? 'Risposta' : 'Richiesta',
            'documenti' => fn () => [self::pdf(($esito ? 'risposta-' : 'richiesta-').'gita-'.$a->id, 'pdf.protocollo.gita', ['a' => $a, 'classi' => $classi, 'esito' => $esito]), ...($esito ? [] : self::allegati($a->allegati))],
            'corrispondenti' => [Protocollo::persona($a->autore, $esito ? 'destinatario' : 'mittente')],
            'fascicoli' => fn () => [app(Fascicoli::class)->affare($a, Autorizzazione::TIPI[$a->tipo].": {$a->titolo}", 'IV.6')],
            'risposta_a' => $esito ? $a->ultimoProtocollo('richiesta_gita') : null,
        ];
    }

    private function autorizzazione(Autorizzazione $a): array
    {
        $a->loadMissing(['accompagnatori', 'allegati', 'autore']);
        $classi = Classe::whereIn('id', $a->alunni()->pluck('autorizzazione_alunno.classe_id')->unique())->with('annoScolastico')->get();

        return [
            'oggetto' => Autorizzazione::TIPI[$a->tipo].": {$a->titolo}, {$a->periodo}".($classi->isNotEmpty() ? ' - '.($classi->count() === 1 ? 'classe ' : 'classi ').$classi->map->nome->join(', ') : ''),
            'versione' => self::impronta($a->titolo, $a->testo, $a->dal, $a->al), 'nome' => 'Autorizzazione',
            'documenti' => fn () => [self::pdf('autorizzazione-'.$a->titolo, 'pdf.protocollo.autorizzazione', ['a' => $a, 'classi' => $classi]), ...self::allegati($a->allegati)],
            'corrispondenti' => $classi->map(fn ($c) => ['ruolo' => 'destinatario', 'nome' => "Famiglie della classe {$c->nome}"])->values()->all() ?: [['ruolo' => 'destinatario', 'nome' => 'Famiglie degli studenti coinvolti']],
            'fascicoli' => fn () => [app(Fascicoli::class)->affare($a, Autorizzazione::TIPI[$a->tipo].": {$a->titolo}", 'IV.6')],
        ];
    }

    private function didattico(DocumentoDidattico $d): array
    {
        $d->loadMissing(['classe.coordinatore', 'classe.annoScolastico', 'materia', 'cattedra.docente', 'autore', 'allegati']);

        return [
            'oggetto' => $d->titolo.($d->classe ? ", a.s. {$d->classe->annoScolastico->nome}" : ''), 'versione' => self::impronta($d->testo, $d->allegati->pluck('id')->all()), 'nome' => DocumentoDidattico::TIPI[$d->tipo],
            'documenti' => fn () => [...($d->testo ? [self::pdf($d->titolo, 'pdf.documento', ['d' => $d])] : []), ...self::allegati($d->allegati)],
            'corrispondenti' => array_filter([$d->autore ? Protocollo::persona($d->autore) : null]),
            'fascicoli' => fn () => $d->classe ? [app(Fascicoli::class)->classe($d->classe)] : [],
        ];
    }

    private function pagella(Scrutinio $s, string $fase): array
    {
        $s->loadMissing(['classe.annoScolastico', 'periodo', 'voti', 'esiti']);
        $id = (int) Str::after($fase, 'alunno:');
        $a = Alunno::findOrFail($id);
        $riga = fn ($x) => collect($x->getAttributes())->except(['created_at', 'updated_at', 'id', 'autore_id'])->all();
        $voti = $s->voti->where('alunno_id', $id)->sortBy('materia_id')->map($riga)->values()->all();
        $esito = $s->esiti->firstWhere('alunno_id', $id);

        return [
            'oggetto' => ($s->classe->ordine === 'secondo_grado' ? 'Pagella' : 'Documento di valutazione').", {$s->periodo->nome} - {$a->nominativo}, classe {$s->classe->nome}, a.s. {$s->classe->annoScolastico->nome}",
            'versione' => self::impronta($voti, $esito ? $riga($esito) : null), 'nome' => 'Pagella',
            'documenti' => fn () => [self::pdf('pagella-'.$a->nominativo, 'pdf.pagella', app(Pagella::class)->dati($s, app(GestoreScrutinio::class)->alunni($s)->where('id', $id)->values()))],
            'corrispondenti' => [Protocollo::persona($a, 'destinatario')],
            'fascicoli' => fn () => [app(Fascicoli::class)->studente($a)],
        ];
    }

    private function scrutinio(string $tipo, Scrutinio $s): array
    {
        $s->loadMissing(['classe.annoScolastico', 'periodo', 'voti', 'esiti']);
        $righe = fn ($x) => $x->sortBy('id')->map(fn ($r) => collect($r->getAttributes())->except(['created_at', 'updated_at'])->all())->values()->all();
        $dove = "classe {$s->classe->nome}, {$s->periodo->nome}, a.s. {$s->classe->annoScolastico->nome}";
        $tabellone = $tipo === 'tabellone';

        return [
            'oggetto' => ($tabellone ? 'Tabellone dello scrutinio' : 'Verbale di scrutinio'.($s->numero_verbale ? " n. {$s->numero_verbale}" : '')).", $dove",
            'versione' => self::impronta($righe($s->voti), $righe($s->esiti), $tabellone ? null : [$s->verbale, $s->numero_verbale, $s->data, $s->ora_inizio, $s->ora_fine, $s->luogo, $s->presidente, $s->segretario_id]), 'nome' => $tabellone ? 'Tabellone' : 'Verbale',
            'documenti' => fn () => [['nome' => Str::slug(($tabellone ? 'tabellone ' : 'verbale scrutinio ').$s->classe->nome.' '.$s->periodo->nome).'.pdf', 'mime' => 'application/pdf', 'contenuto' => $tabellone ? app(ScrutinioController::class)->tabellone($s) : app(ScrutinioController::class)->verbale($s)]],
            'fascicoli' => fn () => [app(Fascicoli::class)->classe($s->classe)],
        ];
    }

    private function competenze(CertificazioneCompetenze $c): array
    {
        $c->loadMissing(['scrutinio.classe.annoScolastico', 'scrutinio.periodo', 'alunno']);
        $s = $c->scrutinio;

        return [
            'oggetto' => "Certificazione delle competenze - {$c->alunno->nominativo}, classe {$s->classe->nome}, a.s. {$s->classe->annoScolastico->nome}", 'versione' => self::impronta($c->livelli, $c->lingue, $c->nota), 'nome' => 'Certificazione delle competenze',
            'documenti' => fn () => [['nome' => 'competenze-'.Str::slug($c->alunno->nominativo).'.pdf', 'mime' => 'application/pdf', 'contenuto' => app(CompetenzeController::class)->documento($s, collect([$c->alunno]))->output()]],
            'corrispondenti' => [Protocollo::persona($c->alunno, 'destinatario')],
            'fascicoli' => fn () => [app(Fascicoli::class)->studente($c->alunno)],
        ];
    }

    private function nota(string $tipo, Nota $n): array
    {
        $n->loadMissing(['alunno', 'classe.annoScolastico', 'autore']);
        if (! $n->alunno) {
            throw new RuntimeException('Le note a tutta la classe restano nel registro di classe.');
        }

        return [
            'oggetto' => ($tipo === 'provvedimento' ? 'Provvedimento disciplinare' : 'Nota disciplinare')." del {$n->data->format('d/m/Y')} - {$n->alunno->nominativo}, classe {$n->classe->nome}", 'versione' => self::impronta($n->testo, $n->provvedimento), 'nome' => $tipo === 'provvedimento' ? 'Provvedimento disciplinare' : 'Nota disciplinare',
            'documenti' => fn () => [self::pdf("nota-disciplinare-{$n->id}", 'pdf.protocollo.nota', ['n' => $n])],
            'corrispondenti' => [Protocollo::persona($n->alunno, 'destinatario')],
            'fascicoli' => fn () => [app(Fascicoli::class)->studente($n->alunno)],
        ];
    }

    /** Voce del titolario dell'organo che si riunisce, dal nome del tipo di riunione. */
    private static function organo(Riunione $r): string
    {
        $nome = mb_strtolower($r->tipo?->nome.' '.$r->titolo);

        return collect(config('protocollo.organi'))->first(fn ($v, $k) => str_contains($nome, $k)) ?? ($r->classe_id ? 'II.2' : 'II.11');
    }

    private static function fascicoloRiunione(Riunione $r): array
    {
        return [$r->classe ? app(Fascicoli::class)->classe($r->classe->loadMissing('annoScolastico')) : app(Fascicoli::class)->serie($r->tipo?->nome ?? 'Riunioni', $r->annoScolastico, self::organo($r))];
    }

    private function riunione(string $tipo, Riunione $r): array
    {
        $r->loadMissing(['tipo', 'classe', 'annoScolastico']);
        $verbale = $tipo === 'verbale';

        return [
            'oggetto' => ($verbale ? 'Verbale' : 'Convocazione').": {$r->titolo}".($r->classe && ! str_contains($r->titolo, $r->classe->nome) ? ", classe {$r->classe->nome}" : '')." del {$r->data->format('d/m/Y')}", 'versione' => $verbale ? (string) $r->impronta : self::impronta($r->convocazione, $r->data, $r->inizio, $r->luogo, $r->aula_id), 'nome' => $verbale ? 'Verbale' : 'Convocazione',
            'documenti' => fn () => [['nome' => Str::slug(($verbale ? 'verbale ' : 'convocazione ').$r->titolo.' '.$r->data->format('Y-m-d')).'.pdf', 'mime' => 'application/pdf', 'contenuto' => app(RiunioneController::class)->componiPdf($r, $tipo)->output()], ...($verbale ? self::allegati($r->allegati) : [])],
            'corrispondenti' => $verbale ? [] : [['ruolo' => 'destinatario', 'nome' => "Componenti: {$r->titolo}"]],
            'voce' => self::organo($r), 'fascicoli' => fn () => self::fascicoloRiunione($r),
        ];
    }

    private function delibera(Delibera $d): array
    {
        $d->loadMissing(['riunione.partecipanti', 'riunione.classe', 'riunione.tipo', 'riunione.annoScolastico']);
        $r = $d->riunione;

        return [
            'oggetto' => "Delibera n. {$d->numero} del {$r->data->format('d/m/Y')} - {$r->titolo}: {$d->oggetto}", 'versione' => self::impronta($d->numero, $d->oggetto, $d->testo, $d->favorevoli, $d->contrari, $d->astenuti, $d->approvata), 'nome' => 'Delibera',
            'documenti' => fn () => [self::pdf("delibera-{$d->numero}", 'pdf.delibera', ['d' => $d, 'r' => $r, 'testo' => app(Riunioni::class)->delibera($d)])],
            'voce' => self::organo($r), 'fascicoli' => fn () => self::fascicoloRiunione($r),
        ];
    }

    private function attestato(Attestato $a): array
    {
        $a->loadMissing(['attivita.referente', 'alunno', 'annoScolastico']);

        return [
            'oggetto' => "Attestato n. {$a->numero} - {$a->attivita->titolo}: {$a->alunno->nominativo}", 'versione' => self::impronta($a->testo), 'nome' => 'Attestato',
            'documenti' => fn () => [self::pdf('attestato-'.$a->alunno->nominativo, 'pdf.attestato', ['attestato' => $a], 'landscape')],
            'corrispondenti' => [Protocollo::persona($a->alunno, 'destinatario')],
            'fascicoli' => fn () => [app(Fascicoli::class)->studente($a->alunno)],
        ];
    }

    private function certificato(Certificato $c): array
    {
        $c->loadMissing(['alunno', 'user']);
        $di = $c->alunno ?? $c->user;

        return [
            'oggetto' => "{$c->titolo} n. {$c->numero_completo} - {$c->intestatario}", 'versione' => self::impronta($c->id, $c->testo), 'nome' => 'Certificato', 'voce' => $c->registro === 'studio' ? 'V.4' : 'VII.2',
            'documenti' => fn () => [['nome' => $c->nome_file, 'mime' => 'application/pdf', 'contenuto' => app(Certificati::class)->pdf($c)]],
            'corrispondenti' => [$di ? Protocollo::persona($di, 'destinatario') : ['ruolo' => 'destinatario', 'tipo' => 'persona', 'nome' => $c->intestatario]],
            'fascicoli' => fn () => array_filter([$c->alunno ? app(Fascicoli::class)->studente($c->alunno) : ($c->user ? app(Fascicoli::class)->personale($c->user) : null)]),
        ];
    }

    private function elezione(string $tipo, Elezione $e): array
    {
        $stampe = app(StampeElezioni::class);
        [$nome, $oggetto, $versione] = match ($tipo) {
            'manifesto_elezione' => ['Manifesto', "Manifesto: {$e->titolo}", (string) $e->manifesto_il?->timestamp],
            'verbale_elezione' => ['Verbale', "Verbale delle votazioni e dello scrutinio: {$e->titolo}", self::impronta($e->verbale)],
            'eletti_elezione' => ['Manifesto degli eletti', "Eletti: {$e->titolo}", (string) $e->proclamata_il?->timestamp],
        };

        return [
            'oggetto' => "$oggetto, a.s. {$e->annoScolastico->nome}", 'versione' => $versione, 'nome' => $nome,
            'documenti' => fn () => [['nome' => Str::slug("$nome {$e->titolo}").'.pdf', 'mime' => 'application/pdf', 'contenuto' => $stampe->pdf(Str::before($tipo, '_elezione'), $e)->output()]],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Elezioni degli organi collegiali', $e->annoScolastico, 'I.7')],
        ];
    }

    private function nomina(Nomina $n): array
    {
        $n->loadMissing(['collegio.elezione.annoScolastico', 'collegio.classe', 'user.alunno', 'user.genitore.alunni', 'user.genitore.alunni.iscrizioneCorrente']);
        $c = $n->collegio;
        // Il decreto di un genitore va nel fascicolo del figlio, della classe rappresentata se ne ha più di uno.
        $figli = $n->user?->genitore?->alunni;
        $studente = $n->user?->alunno ?? $figli?->first(fn ($a) => $a->iscrizioneCorrente?->classe_id === $c->classe_id) ?? $figli?->first();
        $fascicoli = app(Fascicoli::class);

        return [
            'oggetto' => "Decreto di nomina - {$n->nome}: {$n->carica}, a.s. {$c->elezione->annoScolastico->nome}", 'versione' => self::impronta($n->decreto), 'nome' => 'Decreto di nomina',
            'documenti' => fn () => [['nome' => Str::slug("nomina {$n->nome}").'.pdf', 'mime' => 'application/pdf', 'contenuto' => app(StampeElezioni::class)->pdf('decreto', $n)->output()]],
            'corrispondenti' => [$n->user ? Protocollo::persona($n->user, 'destinatario', $studente) : ['ruolo' => 'destinatario', 'tipo' => 'persona', 'nome' => $n->nome]],
            'fascicoli' => fn () => array_filter([$studente ? $fascicoli->studente($studente) : ($n->user ? $fascicoli->personale($n->user) : null), $fascicoli->serie('Elezioni degli organi collegiali', $c->elezione->annoScolastico, 'I.7')]),
        ];
    }

    private function incarico(Incarico $i): array
    {
        $i->loadMissing(['user.alunno', 'user.genitore.alunni.iscrizioneCorrente', 'classe', 'annoScolastico']);
        $figli = $i->user->genitore?->alunni;
        $studente = $i->user->alunno ?? $figli?->first(fn ($a) => $a->iscrizioneCorrente?->classe_id === $i->classe_id) ?? $figli?->first();
        $fascicoli = app(Fascicoli::class);

        return [
            'oggetto' => "Decreto di nomina - {$i->user->nominativo}: {$i->nome}".($i->classe ? ", classe {$i->classe->nome}" : '').", a.s. {$i->annoScolastico->nome}", 'versione' => self::impronta($i->decreto), 'nome' => 'Decreto di nomina', 'voce' => $i->user->personale() ? 'VII.6' : 'I.7',
            'documenti' => fn () => [self::pdf('nomina-'.$i->user->nominativo, 'pdf.incarico', ['i' => $i])],
            'corrispondenti' => [Protocollo::persona($i->user, 'destinatario', $studente)],
            'fascicoli' => fn () => array_filter([$studente ? $fascicoli->studente($studente) : $fascicoli->personale($i->user)]),
        ];
    }

    private function affidamento(Affidamento $a): array
    {
        $a->loadMissing(['user', 'righe']);
        $righe = $a->righe->sortBy('id')->map(fn ($r) => [$r->descrizione, $r->stato_consegna])->values();

        // Le restituzioni non cambiano il verbale: resta quello della consegna.
        return [
            'oggetto' => "Verbale di consegna n. {$a->id} del {$a->dal->format('d/m/Y')}: ".($righe->count() === 1 ? 'un bene affidato' : "{$righe->count()} beni affidati")." a {$a->persona}".($a->luogo ? ", {$a->luogo}" : ''),
            'versione' => self::impronta($a->persona, $a->luogo, $a->dal->format('Y-m-d'), $a->note, $righe->all()), 'nome' => 'Verbale di consegna',
            'documenti' => fn () => [self::pdf("verbale-consegna-{$a->id}", 'pdf.magazzino.verbale', ['a' => $a])],
            'corrispondenti' => [$a->user ? Protocollo::persona($a->user, 'destinatario') : ['ruolo' => 'destinatario', 'tipo' => 'persona', 'nome' => $a->persona]],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Consegne di beni della scuola', anno_corrente(), 'VI.10')],
        ];
    }

    private function riconsegna(Affidamento $a, string $fase): array
    {
        $a->loadMissing(['user', 'righe']);
        $n = (int) Str::after($fase, ':');
        $righe = $a->righe->where('riconsegna', $n)->sortBy('id')->values();
        if ($righe->isEmpty()) {
            throw new RuntimeException('Questa riconsegna non esiste.');
        }
        $del = $righe[0]->restituito_il;

        return [
            'oggetto' => "Verbale di riconsegna n. {$a->id}/{$n} del {$del->format('d/m/Y')}: ".($righe->count() === 1 ? 'un bene' : "{$righe->count()} beni")." da {$a->persona}",
            'versione' => self::impronta($n, $righe->map(fn ($r) => [$r->descrizione, $r->stato_restituzione, $r->note_restituzione, $r->restituito_il?->format('Y-m-d')])->all()), 'nome' => 'Verbale di riconsegna',
            'documenti' => fn () => [self::pdf("verbale-riconsegna-{$a->id}-{$n}", 'pdf.magazzino.riconsegna', ['a' => $a, 'numero' => $n, 'righe' => $righe])],
            'corrispondenti' => [$a->user ? Protocollo::persona($a->user, 'mittente') : ['ruolo' => 'mittente', 'tipo' => 'persona', 'nome' => $a->persona]],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Consegne di beni della scuola', anno_corrente(), 'VI.10')],
        ];
    }

    private function discarico(Discarico $d): array
    {
        if (! $d->emesso()) {
            throw new RuntimeException('Il provvedimento non è ancora stato emesso.');
        }

        return [
            'oggetto' => "Provvedimento di discarico n. {$d->numero} del {$d->data->format('d/m/Y')}: ".mb_strtolower(Discarico::CAUSE[$d->causa]),
            'versione' => self::impronta($d->numero, $d->data->format('Y-m-d'), $d->causa), 'nome' => 'Provvedimento di discarico',
            'documenti' => fn () => [self::pdf("discarico-{$d->id}", 'pdf.inventario.provvedimento', DocumentiInventario::discarico($d))],
            'corrispondenti' => [],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Inventario dei beni della scuola', anno_corrente(), 'VI.7')],
        ];
    }

    private function ricognizione(Ricognizione $x): array
    {
        if (! $x->chiusa_il) {
            throw new RuntimeException('La ricognizione non è ancora chiusa.');
        }

        return [
            'oggetto' => 'Verbale: '.mb_strtolower(Ricognizione::TIPI[$x->tipo])." del {$x->chiusa_il->format('d/m/Y')}",
            'versione' => self::impronta($x->id, $x->chiusa_il->format('Y-m-d')), 'nome' => 'Verbale di ricognizione',
            'documenti' => fn () => [['nome' => "verbale-ricognizione-{$x->id}.pdf", 'mime' => 'application/pdf', 'contenuto' => DocumentiInventario::verbaleRicognizione($x)]],
            'corrispondenti' => [],
            'fascicoli' => fn () => [app(Fascicoli::class)->serie('Inventario dei beni della scuola', anno_corrente(), 'VI.7')],
        ];
    }

    private function alunno(DocumentoAlunno $d): array
    {
        $d->loadMissing(['alunno', 'allegati']);
        $riservato = self::tipoAlunno($d) === 'documento_riservato';

        return [
            'oggetto' => ($riservato ? ($d->tipo === 'altro' ? 'Documento riservato' : $d->tipo) : $d->titolo)." - {$d->alunno->nominativo}", 'versione' => self::impronta($d->allegati->pluck('id')->all()), 'nome' => config("registro.tipi_documento.{$d->tipo}"), 'riservata' => $riservato,
            'voce' => $d->tipo === 'PEI' ? 'IV.5' : 'V.10',
            'documenti' => fn () => self::allegati($d->allegati), 'corrispondenti' => [Protocollo::persona($d->alunno, 'mittente')],
            'fascicoli' => fn () => [app(Fascicoli::class)->studente($d->alunno)],
        ];
    }
}
