<?php

namespace App\Services;

use App\Models\LogAttivita;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Giornaliero;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Versamento;
use App\Models\User;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Archivi ZIP: un fascicolo completo, oppure i documenti di un periodo da consegnare al conservatore. */
class PacchettiProtocollo
{
    /** ZIP con i file del fascicolo in ordine e un indice; i documenti che l'utente non può aprire restano fuori e l'indice lo dice. */
    public function fascicolo(Fascicolo $f, User $u): string
    {
        $file = tempnam(sys_get_temp_dir(), 'fas');
        $zip = $this->apri($file);
        $indice = [['Fascicolo', 'Protocollo', 'Data', 'Tipo', 'Oggetto', 'File', 'Impronta SHA-256']];
        foreach ([$f, ...$f->sottofascicoli->filter(fn ($s) => $s->vede($u))] as $x) {
            $dir = $x->is($f) ? '' : Str::slug($x->codice.' '.$x->oggetto).'/';
            foreach ($x->registrazioni()->with(['documenti', 'assegnazioni', 'soggetti', 'origine'])->get() as $r) {
                $apre = $r->apre($u);
                $riga = [$x->codice, $r->numero_completo, $r->registrata_il->format('d/m/Y'), config('protocollo.versi')[$r->verso], $r->vede($u) ? $r->oggetto.($r->annullata_il ? ' (ANNULLATO)' : '') : 'Riservato'];
                if (! $apre || $r->documenti->isEmpty()) {
                    $indice[] = [...$riga, $apre ? 'Nessun file' : 'Non incluso: riservato', ''];
                }
                foreach ($apre ? $r->documenti : [] as $n => $d) {
                    $nome = $dir.$r->progressivo.'-'.$r->anno.'/'.($n + 1).'-'.self::nome($d->nome);
                    try {
                        $zip->addFromString($nome, $d->contenuto());
                    } catch (RuntimeException $e) {
                        // Un file mancante o alterato non impedisce di avere gli altri, ma l'indice lo segnala.
                        report($e);
                        $nome = 'NON INCLUSO: '.$e->getMessage();
                    }
                    $indice[] = [...$riga, $nome, $d->sha256];
                }
            }
        }
        $zip->addFromString('indice.csv', self::csv($indice));
        $zip->addFromString('fascicolo.xml', $this->xmlFascicolo($f));
        $this->chiudi($zip);
        LogAttivita::scrivi('esportazione', $f, ['codice' => $f->codice]);

        return $file;
    }

    /**
     * Pacchetto di versamento: file originali, metadati di ogni documento con i campi dell'allegato 5 alle Linee guida AgID, registri giornalieri e indice con le impronte.
     * Il tracciato XML esatto lo stabilisce il conservatore: qui non si dichiara la conformità allo schema XSD.
     * Non è una conservazione: il pacchetto va consegnato a un conservatore qualificato, che lo prende in carico.
     *
     * @return array{0: string, 1: Versamento} file temporaneo e riga del registro dei pacchetti
     */
    public function versamento(Carbon $dal, Carbon $al, ?User $u): array
    {
        $file = tempnam(sys_get_temp_dir(), 'ver');
        $zip = $this->apri($file);
        $indice = [['Tipo', 'Identificativo', 'Data', 'File', 'Impronta SHA-256']];
        $n = $peso = 0;
        $tra = [$dal->copy()->startOfDay(), $al->copy()->endOfDay()];
        foreach (Registrazione::where(fn ($q) => $q->whereBetween('registrata_il', $tra)->orWhereHas('busta', fn ($b) => $b->whereBetween('aperta_il', $tra)))->with(['documenti', 'soggetti', 'voce', 'fascicoli', 'variazioni'])->orderBy('id')->lazy(100) as $r) {
            // Le offerte ancora in busta chiusa si versano dopo l'apertura: qui restano i soli dati della registrazione.
            foreach ($r->sigillata() || $r->scartata_il ? [] : $r->documenti as $i => $d) {
                $nome = "documenti/{$r->anno}/{$r->progressivo}/".($i + 1).'-'.self::nome($d->nome);
                $zip->addFromString($nome, $d->contenuto());
                $indice[] = [$d->principale ? 'Documento' : 'Allegato', $r->numero_completo, $r->registrata_il->format('Y-m-d'), $nome, $d->sha256];
                $n++;
                // I file aggiunti restano in memoria finché l'archivio non si chiude.
                if (($peso += $d->dimensione) > 40_000_000) {
                    $this->chiudi($zip);
                    $zip = $this->apri($file, false);
                    $peso = 0;
                }
            }
            $xml = $this->xmlRegistrazione($r);
            $zip->addFromString($nome = "documenti/{$r->anno}/{$r->progressivo}/metadati.xml", $xml);
            $indice[] = ['Metadati', $r->numero_completo, $r->registrata_il->format('Y-m-d'), $nome, hash('sha256', $xml)];
        }
        foreach (Giornaliero::whereBetween('giorno', [$dal->format('Y-m-d'), $al->format('Y-m-d')])->orderBy('giorno')->get() as $g) {
            $base = 'registri/'.$g->giorno->format('Y-m-d');
            $zip->addFromString("$base.pdf", $g->contenuto());
            $zip->addFromString("$base.xml", $xml = $this->xmlGiornaliero($g));
            $indice[] = ['Registro giornaliero', $g->giorno->format('Y-m-d'), $g->giorno->format('Y-m-d'), "$base.pdf", $g->sha256];
            $indice[] = ['Metadati', $g->giorno->format('Y-m-d'), $g->giorno->format('Y-m-d'), "$base.xml", hash('sha256', $xml)];
            $n++;
        }
        if (! $n) {
            $zip->close();
            @unlink($file);
            throw new RuntimeException('Nel periodo non ci sono documenti protocollati né registri giornalieri.');
        }
        $zip->addFromString('indice.csv', self::csv($indice));
        $this->chiudi($zip);

        return [$file, Versamento::create(['descrizione' => 'Protocollo dal '.$dal->format('d/m/Y').' al '.$al->format('d/m/Y'), 'dal' => $dal, 'al' => $al, 'documenti' => $n, 'sha256' => hash_file('sha256', $file), 'dimensione' => filesize($file), 'autore_id' => $u?->id])];
    }

    private function apri(string $file, bool $nuovo = true): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($file, $nuovo ? ZipArchive::CREATE | ZipArchive::OVERWRITE : 0) !== true) {
            throw new RuntimeException('L\'archivio ZIP non si può creare.');
        }

        return $zip;
    }

    private function chiudi(ZipArchive $zip): void
    {
        if (! $zip->close()) {
            throw new RuntimeException('L\'archivio ZIP non è stato completato.');
        }
    }

    private static function nome(string $nome): string
    {
        $est = pathinfo($nome, PATHINFO_EXTENSION);

        return (Str::limit(Str::slug(pathinfo($nome, PATHINFO_FILENAME)), 80, '') ?: 'documento').($est ? '.'.strtolower(preg_replace('/[^A-Za-z0-9]/', '', $est)) : '');
    }

    private static function csv(array $righe): string
    {
        $f = fopen('php://temp', 'w+');
        fwrite($f, "\xEF\xBB\xBF");
        foreach ($righe as $r) {
            // Un testo che inizia con questi segni verrebbe letto come formula dal foglio di calcolo.
            fputcsv($f, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'$v" : (string) $v, $r), ';', '"', '');
        }
        rewind($f);

        return stream_get_contents($f);
    }

    /** @param array<int|string, mixed> $dati elementi annidati; una lista ripete lo stesso elemento */
    private function xml(string $radice, array $dati): string
    {
        $x = new DOMDocument('1.0', 'UTF-8');
        $x->formatOutput = true;
        $scrivi = function (DOMElement $in, array $dati) use (&$scrivi, $x) {
            foreach ($dati as $k => $v) {
                foreach (is_array($v) && array_is_list($v) ? $v : [$v] as $uno) {
                    if ($uno === null) {
                        continue;
                    }
                    $e = $x->createElement($k);
                    $in->appendChild($e);
                    is_array($uno) ? $scrivi($e, $uno) : $e->appendChild($x->createTextNode(is_bool($uno) ? ($uno ? 'true' : 'false') : (string) $uno));
                }
            }
        };
        $r = $x->createElement($radice);
        $x->appendChild($r);
        $scrivi($r, $dati);

        return $x->saveXML();
    }

    private static function impronta(string $sha256): array
    {
        return ['Impronta' => base64_encode(hex2bin($sha256)), 'Algoritmo' => 'SHA-256'];
    }

    private function scuola(): array
    {
        return array_filter(['DenominazioneAmministrazione' => nome_scuola(), 'CodiceIPA' => impostazione('protocollo_ipa'), 'CodiceAOO' => impostazione('protocollo_aoo')]);
    }

    private function xmlRegistrazione(Registrazione $r): string
    {
        $id = fn ($d) => ['ImprontaCrittograficaDelDocumento' => self::impronta($d->sha256), 'Identificativo' => "{$r->numero_completo}/{$d->id}"];
        $p = $r->documenti->firstWhere('principale', true);
        $formati = $r->documenti->pluck('mime')->unique()->values()->all();

        return $this->xml('DocumentoAmministrativoInformatico', [
            'IdDoc' => ($p ? $id($p) : ['Identificativo' => $r->numero_completo]) + ['Segnatura' => app(Segnatura::class)->riga($r)],
            'ModalitaDiFormazione' => $r->origine_type ? 'generazione o raggruppamento anche in via automatica di un insieme di dati' : 'acquisizione di un documento informatico',
            'TipologiaDocumentale' => $r->tipo_documento ?? 'Documento',
            'DatiDiRegistrazione' => ['TipologiaDiFlusso' => ['entrata' => 'E', 'uscita' => 'U', 'interno' => 'I'][$r->verso], 'TipoRegistro' => 'ProtocolloOrdinario', 'DataProtocollazioneDocumento' => $r->registrata_il->format('Y-m-d'), 'OraProtocollazioneDocumento' => $r->registrata_il->format('H:i:s'), 'NumeroProtocolloDocumento' => $r->progressivo, 'CodiceRegistro' => 'PROTOCOLLO'],
            'Soggetti' => ['AmministrazioneCheEffettuaLaRegistrazione' => $this->scuola(), 'Mittente' => $r->soggetti->where('ruolo', 'mittente')->pluck('nome')->all(), 'Destinatario' => $r->soggetti->where('ruolo', '!=', 'mittente')->pluck('nome')->all(), 'Operatore' => $r->operatore],
            'ChiaveDescrittiva' => ['Oggetto' => $r->oggetto],
            'Allegati' => ['NumeroAllegati' => max(0, $r->documenti->count() - ($p ? 1 : 0)), 'IndiceAllegati' => $r->documenti->where('principale', false)->map(fn ($d) => $id($d) + ['Descrizione' => $d->nome])->values()->all()],
            'Classificazione' => $r->voce ? ['IndiceDiClassificazione' => $r->voce->codice, 'Descrizione' => $r->voce->nome] : null,
            'Riservato' => $r->eRiservata(),
            'IdentificativoDelFormato' => array_map(fn ($m) => ['Formato' => $m], $formati),
            'Agg' => $r->fascicoli->map(fn ($f) => ['TipoAggregazione' => $f->tipo === 'serie' ? 'Serie Documentale' : 'Fascicolo', 'IdAggregazione' => $f->codice])->values()->all(),
            'NomeDelDocumento' => $p?->nome,
            'VersioneDelDocumento' => 1,
            'TracciatureModificheDocumento' => $r->variazioni->map(fn ($v) => ['TipoModifica' => $v->cosa, 'SoggettoAutoreDellaModifica' => $v->operatore, 'DataModifica' => $v->creata_il->format('Y-m-d'), 'OraModifica' => $v->creata_il->format('H:i:s')])->values()->all(),
            'TempoDiConservazione' => $r->conservazione,
            'Note' => $r->annullata_il ? "Annullato il {$r->annullata_il->format('Y-m-d')}: {$r->annullamento_motivo} ({$r->annullamento_provvedimento})" : null,
        ]);
    }

    private function xmlGiornaliero(Giornaliero $g): string
    {
        return $this->xml('DocumentoAmministrativoInformatico', [
            'IdDoc' => ['ImprontaCrittograficaDelDocumento' => self::impronta($g->sha256), 'Identificativo' => 'registro-'.$g->giorno->format('Y-m-d')],
            'ModalitaDiFormazione' => 'generazione o raggruppamento anche in via automatica di un insieme di dati', 'TipologiaDocumentale' => 'Registro giornaliero di protocollo',
            'DatiDiRegistrazione' => ['TipologiaDiFlusso' => 'I', 'TipoRegistro' => 'Repertorio/Registro', 'DataRegistrazione' => $g->creato_il->format('Y-m-d'), 'CodiceRegistro' => 'PROTOCOLLO'],
            'Soggetti' => ['AmministrazioneCheEffettuaLaRegistrazione' => $this->scuola()], 'ChiaveDescrittiva' => ['Oggetto' => 'Registro giornaliero di protocollo del '.$g->giorno->format('d/m/Y')],
            'PrimaRegistrazione' => $g->primo, 'UltimaRegistrazione' => $g->ultimo, 'NumeroRegistrazioni' => $g->quante, 'Riservato' => false, 'IdentificativoDelFormato' => ['Formato' => 'application/pdf'], 'TempoDiConservazione' => 9999,
        ]);
    }

    private function xmlFascicolo(Fascicolo $f): string
    {
        return $this->xml('AggregazioneDocumentale', [
            'IdAgg' => ['TipoAggregazione' => $f->tipo === 'serie' ? 'Serie Documentale' : 'Fascicolo', 'IdAggregazione' => $f->codice],
            'TipologiaFascicolo' => ['studente' => 'persona fisica', 'personale' => 'persona fisica', 'classe' => 'attività', 'affare' => 'affare'][$f->tipo] ?? null,
            'Soggetti' => ['AmministrazioneTitolare' => $this->scuola(), 'Responsabile' => $f->responsabile?->nominativo], 'ChiaveDescrittiva' => ['Oggetto' => $f->oggetto],
            'DataApertura' => $f->aperto_il->format('Y-m-d'), 'DataChiusura' => $f->chiuso_il?->format('Y-m-d'), 'Classificazione' => $f->voce ? ['IndiceDiClassificazione' => $f->voce->codice, 'Descrizione' => $f->voce->nome] : null,
            'IndiceDocumenti' => ['IdDoc' => $f->registrazioni->map(fn ($r) => $r->numero_completo)->all()], 'ProgressivoAggregazione' => $f->id,
            'TempoDiConservazione' => $f->registrazioni->max('conservazione') ?? $f->voce?->conservazione,
        ]);
    }
}
