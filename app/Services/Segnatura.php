<?php

namespace App\Services;

use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Soggetto;
use App\Support\PdfTimbrato;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use DOMElement;
use RuntimeException;
use Throwable;

/** Segnatura di protocollo: timbro sulla copia in PDF, foglio che accompagna gli altri file, dati in XML. */
class Segnatura
{
    private const NS = 'http://www.agid.gov.it/protocollo/';

    /** Riga con gli estremi minimi: amministrazione, numero e data (art. 55, D.P.R. 445/2000). */
    public function riga(Registrazione $r): string
    {
        return implode(' - ', array_filter([impostazione('istituto_codice') ?: impostazione('istituto_nome', 'Istituto scolastico'), impostazione('protocollo_aoo') ? 'AOO '.impostazione('protocollo_aoo') : null, "Prot. {$r->numero_completo} del {$r->registrata_il->format('d/m/Y')}", ucfirst($r->verso), $r->voce?->codice, $r->annullata_il ? 'ANNULLATO' : null]));
    }

    /** Posizioni del timbro: di lato si legge in verticale. */
    public const POSIZIONI = ['sinistra' => 'In verticale, a sinistra', 'destra' => 'In verticale, a destra', 'alto-destra' => 'In alto a destra', 'alto-centro' => 'In alto al centro', 'alto-sinistra' => 'In alto a sinistra'];

    /** @return array{posizione: string, corpo: float, colore: string, distanza: int, cornice: bool, pagine: string} */
    public static function timbro(): array
    {
        return array_merge(['posizione' => 'sinistra', 'corpo' => 9.0, 'colore' => '#c00000', 'distanza' => 5, 'cornice' => false, 'pagine' => 'prima'], json_decode((string) impostazione('protocollo_timbro'), true) ?: []);
    }

    /** Copia del PDF con timbro e contrassegno; null se il file non si può timbrare senza rovinarlo. L'originale non cambia mai. */
    public function timbra(Documento $d, int $firme = 0): ?string
    {
        // Dopo la firma digitale vale quella copia: il timbro c'è già e non si tocca più nulla.
        if ($d->pdf() && ($f = $d->copiaFirma()->first()?->ultimaFirma())) {
            return $f->formato === 'pades' ? $f->contenuto() : $f->documento->originale();
        }

        return $d->pdf() ? $this->applica($d->contenuto(), $d->registrazione, Contrassegno::attivo() ? app(Contrassegno::class)->per($d) : null, $firme) : null;
    }

    /** @param array{testo: string, codici: list<string>}|null $glifo */
    public function applica(string $file, Registrazione $r, ?array $glifo = null, int $firme = 0): ?string
    {
        // Un PDF firmato perderebbe la validità della firma.
        if (preg_match('#/ByteRange\s*\[#', $file)) {
            return null;
        }
        try {
            return PdfTimbrato::crea($file, self::latino($this->riga($r)), self::timbro(), $glifo, $firme);
        } catch (Throwable) {
            return null; // PDF protetto o con una struttura che non si riesce a leggere: resta il foglio di segnatura.
        }
    }

    public function foglio(Registrazione $r, bool $ricevuta = false): string
    {
        return Pdf::loadView('pdf.protocollo.foglio', ['r' => $r->loadMissing(['soggetti', 'documenti', 'voce']), 'ricevuta' => $ricevuta])->output();
    }

    public static function latino(string $t): string
    {
        return iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $t) ?: '';
    }

    public function interoperabile(): bool
    {
        return (bool) (impostazione('protocollo_ipa') && impostazione('protocollo_aoo'));
    }

    /**
     * Dati di segnatura secondo l'allegato 6 alle Linee guida AgID sui documenti informatici.
     * Manca la firma XML: per la trasmissione ufficiale il file va sigillato con il sigillo elettronico qualificato della scuola.
     */
    public function xml(Registrazione $r): string
    {
        if (! $this->interoperabile()) {
            throw new RuntimeException('Per la segnatura XML servono il codice IPA e il codice AOO della scuola.');
        }
        $r->loadMissing(['soggetti', 'documenti', 'voce', 'fascicoli']);
        $principale = $r->documenti->firstWhere('principale', true) ?? throw new RuntimeException('La registrazione non ha documenti.');
        $x = new DOMDocument('1.0', 'UTF-8');
        $x->formatOutput = true;
        $nodo = function (DOMElement|DOMDocument $in, string $nome, ?string $testo = null, array $attributi = []) use ($x): DOMElement {
            $e = $x->createElementNS(self::NS, "prot:$nome");
            if ($testo !== null) {
                $e->appendChild($x->createTextNode($testo));
            }
            foreach ($attributi as $k => $v) {
                $e->setAttributeNS(self::NS, "prot:$k", $v);
            }
            $in->appendChild($e);

            return $e;
        };
        $radice = $nodo($x, 'SegnaturaInformatica', null, ['versione' => '3.0.0', 'lang' => 'it']);
        $i = $nodo($radice, 'Intestazione');
        $id = $nodo($i, 'Identificatore');
        foreach (['CodiceAmministrazione' => impostazione('protocollo_ipa'), 'CodiceAOO' => impostazione('protocollo_aoo'), 'CodiceRegistro' => 'PROTOCOLLO', 'NumeroRegistrazione' => $r->progressivo, 'DataRegistrazione' => $r->registrata_il->format('Y-m-d'), 'OraRegistrazione' => $r->registrata_il->format('H:i:s')] as $k => $v) {
            $nodo($id, $k, $v);
        }
        $nodo($i, 'Oggetto', $r->oggetto);
        $c = $nodo($i, 'Classifica');
        $nodo($c, 'Denominazione', $r->voce?->nome ?? 'Non classificato');
        $nodo($c, 'CodiceFlat', $r->voce?->codice ?? '-');
        if ($f = $r->fascicoli->first()) {
            $e = $nodo($i, 'Fascicolo');
            $nodo($e, 'Denominazione', $f->oggetto);
            $nodo($e, 'CodiceFascicolo', $f->codice);
        }
        $d = $nodo($radice, 'Descrizione');
        $mittenti = $r->soggetti->where('ruolo', 'mittente');
        $scuola = fn (DOMElement $in) => $this->scuola($nodo, $in);
        $m = $nodo($d, 'Mittente');
        $r->verso === 'entrata' && $mittenti->isNotEmpty() ? $this->soggetto($nodo, $m, $mittenti->first()) : $scuola($m);
        $destinatari = $r->soggetti->whereIn('ruolo', ['destinatario', 'conoscenza']);
        if ($destinatari->isEmpty()) {
            $scuola($nodo($d, 'Destinatario', null, ['confermaRicezione' => 'false', 'perConoscenza' => 'false']));
        }
        foreach ($destinatari as $s) {
            $this->soggetto($nodo, $nodo($d, 'Destinatario', null, ['confermaRicezione' => 'false', 'perConoscenza' => $s->ruolo === 'conoscenza' ? 'true' : 'false']), $s);
        }
        foreach ($r->documenti as $doc) {
            $e = $nodo($d, $doc->is($principale) ? 'DocumentoPrimario' : 'Allegato', null, ['nomeFile' => $doc->nome, 'mimeType' => $doc->mime]);
            $nodo($e, 'Impronta', base64_encode(hex2bin($doc->sha256)), ['algoritmo' => 'SHA-256']);
        }

        return $x->saveXML();
    }

    private function scuola(callable $nodo, DOMElement $in): void
    {
        $a = $nodo($in, 'Amministrazione');
        $nodo($a, 'DenominazioneAmministrazione', impostazione('istituto_nome', 'Istituto scolastico'));
        $nodo($a, 'CodiceIPAAmministrazione', impostazione('protocollo_ipa'));
        $nodo($a, 'CodiceIPAAOO', impostazione('protocollo_aoo'));
    }

    private function soggetto(callable $nodo, DOMElement $in, Soggetto $s): void
    {
        if ($s->tipo === 'persona') {
            $p = $nodo($in, 'PersonaFisica');
            [$cognome, $nome] = [...explode(' ', $s->nome, 2), ''];
            $nodo($p, 'Nome', $nome ?: '-');
            $nodo($p, 'Cognome', $cognome);

            return;
        }
        $nodo($nodo($in, 'PersonaGiuridica'), 'Denominazione', $s->nome);
    }
}
