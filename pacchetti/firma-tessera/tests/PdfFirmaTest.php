<?php

namespace FirmaTessera\Tests;

use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\LettorePdf;
use FirmaTessera\Supporto\PdfFirma;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/** Firma dentro PDF di forme diverse. I file in tests/pdf sono fatti con qpdf a partire da FPDF. */
class PdfFirmaTest extends TestCase
{
    private const TESTO = 'Firmato da :nome (prova)';

    public static function documenti(): array
    {
        return [
            'indice classico' => [self::pdf(pagine: 3)],
            'indice compresso' => [file_get_contents(__DIR__.'/pdf/compresso.pdf')],
            'linearizzato' => [file_get_contents(__DIR__.'/pdf/linearizzato.pdf')],
            'doppio indice' => [self::ibrido()],
        ];
    }

    /** Come i file di Word: gli oggetti nuovi risultano liberi nell'indice classico e stanno in quello compresso. */
    private static function ibrido(): string
    {
        $o = [
            1 => '<</Type /Catalog /Pages 2 0 R /Lang (a \) b) /Altro 6 0 R>>', 2 => '<</Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 300 300]>>',
            3 => '<</Type /Page /Parent 2 0 R /Annots 6 0 R /Resources <<>>>>',
        ];
        $f = "%PDF-1.5\n";
        foreach ($o as $n => $v) {
            $dove[$n] = strlen($f);
            $f .= "$n 0 obj\n$v\nendobj\n";
        }
        $dove[5] = strlen($f);
        $f .= "5 0 obj\n<</Type /ObjStm /N 1 /First 4 /Length 6>>\nstream\n6 0 []\nendstream\nendobj\n";
        $dove[4] = strlen($f);
        $riga = "\x02\x00\x00\x05\x00";
        $f .= "4 0 obj\n<</Type /XRef /Size 7 /W [1 3 1] /Index [6 1] /Length 5>>\nstream\n$riga\nendstream\nendobj\n";
        $x = strlen($f);
        $f .= "xref\n0 7\n0000000006 65535 f \n";
        for ($n = 1; $n <= 5; $n++) {
            $f .= sprintf("%010d 00000 n \n", $dove[$n]);
        }

        return $f."0000000000 65535 f \ntrailer\n<</Size 7 /Root 1 0 R /XRefStm {$dove[4]}>>\nstartxref\n$x\n%%EOF\n";
    }

    #[DataProvider('documenti')]
    public function test_due_firme_di_seguito_su_ogni_tipo_di_pdf(string $pdf): void
    {
        $uno = $this->firmaPdf($pdf, self::persona());
        $due = $this->firmaPdf($uno, self::persona(self::ALTRO));
        $this->assertStringStartsWith($pdf, $uno);
        $this->assertStringStartsWith($uno, $due);
        $this->assertSame(self::FISCALE, $this->app->make(VerificaFirma::class)->pdf($uno)[0]['fiscale']);
        $this->assertSame(self::ALTRO, $this->app->make(VerificaFirma::class)->pdf($due)[0]['fiscale']);

        $f = new LettorePdf($due);
        $catalogo = LettorePdf::dizionario($f->risolvi($f->coda['Root']));
        $modulo = LettorePdf::dizionario($f->risolvi($catalogo['AcroForm']));
        $campi = LettorePdf::elenco($modulo['Fields']);
        $this->assertCount(2, $campi);
        $this->assertSame('3', $modulo['SigFlags']);
        $riquadri = array_map(fn ($c) => LettorePdf::elenco(LettorePdf::dizionario($f->risolvi($c))['Rect']), $campi);
        $this->assertGreaterThan($riquadri[0][1], $riquadri[1][1], 'La seconda scritta sta sopra la prima');
        // Il campo è sull'ultima pagina, insieme a ciò che c'era già.
        $pagina = LettorePdf::dizionario($f->risolvi(LettorePdf::dizionario($f->risolvi($campi[0]))['P']));
        $this->assertSame($campi, array_slice(LettorePdf::elenco($pagina['Annots']), -2));
    }

    public function test_il_modulo_e_le_annotazioni_esistenti_restano(): void
    {
        $f = new LettorePdf(PdfFirma::prepara(file_get_contents(__DIR__.'/pdf/modulo.pdf'), 'Ada Neri', '', 0, self::TESTO));
        $modulo = LettorePdf::dizionario($f->risolvi(LettorePdf::dizionario($f->risolvi($f->coda['Root']))['AcroForm']));
        $this->assertCount(2, LettorePdf::elenco($modulo['Fields']));
        $this->assertSame('(/Helv 0 Tf 0 g)', $modulo['DA']);
    }

    /** @return array<string, array{int, string}> */
    public static function rotazioni(): array
    {
        // Pagina 200 x 400 che comincia in 10, 20: la scritta sta sempre in basso per chi legge.
        return ['0' => [0, 'y1'], '90' => [90, 'x2'], '180' => [180, 'y2'], '270' => [270, 'x1'], '-90' => [-90, 'x1']];
    }

    #[DataProvider('rotazioni')]
    public function test_scritta_in_basso_anche_sulle_pagine_girate(int $gradi, string $lato): void
    {
        $pdf = "%PDF-1.4\n";
        foreach (['<</Type /Catalog /Pages 2 0 R>>', "<</Type /Pages /Kids [3 0 R] /Count 1 /Rotate $gradi /MediaBox [0 0 900 900] /CropBox [10 20 210 420]>>", '<</Type /Page /Parent 2 0 R>>'] as $i => $o) {
            $dove[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n$o\nendobj\n";
        }
        $x = strlen($pdf);
        $pdf .= "xref\n0 4\n0000000000 65535 f \n".implode('', array_map(fn ($d) => sprintf("%010d 00000 n \n", $d), $dove))."trailer\n<</Size 4 /Root 1 0 R>>\nstartxref\n$x\n%%EOF";
        $pronto = PdfFirma::prepara($pdf, 'Ada Neri', '', 0, self::TESTO, 13);
        preg_match('/\/Rect \[([^\]]+)\]/', $pronto, $m);
        [$x1, $y1, $x2, $y2] = array_map(floatval(...), explode(' ', $m[1]));
        $this->assertEqualsWithDelta(['y1' => 33, 'x2' => 197, 'y2' => 407, 'x1' => 23][$lato], ['x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2][$lato], 0.02);
        $this->assertTrue($x1 >= 10 && $y1 >= 20 && $x2 <= 210 && $y2 <= 420);
        $this->assertSame($gradi % 180 !== 0, $y2 - $y1 > $x2 - $x1);
    }

    public function test_nomi_difficili_e_firma_senza_scritta(): void
    {
        $pdf = self::pdf();
        $con = PdfFirma::prepara($pdf, 'Niccolò D\'Šimić (Ł)', 'Motivo (à)', 0, self::TESTO);
        $this->assertStringContainsString("(Firmato da NICCOL\xD2 D'\x8AIMIC \\(L\\) \\(prova\\))", $con);
        $this->assertSame($con, PdfFirma::prepara($pdf, 'Niccolò D\'Šimić (Ł)', 'Motivo (à)', 0, self::TESTO));
        $senza = PdfFirma::prepara($pdf, 'Ada Neri', '', 0, null);
        $this->assertStringContainsString('/Rect [0 0 0 0]', $senza);
        $this->assertStringNotContainsString('/Reason', $senza);
    }

    public function test_un_documento_pieno_di_asterischi_non_cambia(): void
    {
        $pdf = str_replace("%PDF-1.3\n", "%PDF-1.3\n", self::pdf()).'% ['.str_repeat('*', 40)."]\n";
        $this->assertStringStartsWith($pdf, PdfFirma::prepara($pdf, 'Ada Neri', '', 0, self::TESTO));
    }

    public function test_pdf_che_non_si_possono_completare(): void
    {
        $certificato = str_replace('/PageLayout /OneColumn', '/Perms <</DocMDP 1 0 R>>', self::pdf(), $n);
        $casi = ['protetto' => file_get_contents(__DIR__.'/pdf/protetto.pdf'), 'rovinato' => substr(self::pdf(), 0, 400), 'vuoto' => '%PDF', 'indice sbagliato' => preg_replace('/startxref\n\d+/', "startxref\n12", self::pdf()), 'indice in cerchio' => preg_replace('/\/Size (\d+)/', '/Size $1 /Prev 3', self::pdf())];
        if ($n) {
            $casi['certificato'] = $certificato;
        }
        foreach ($casi as $caso => $pdf) {
            try {
                PdfFirma::prepara($pdf, 'Ada Neri', '', 0, self::TESTO);
                $this->fail("Accettato: $caso");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
