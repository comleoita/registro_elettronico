<?php

namespace App\Services;

use App\Support\ElencoPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** Esporta un elenco in CSV, Excel o PDF con l'intestazione dell'istituto. */
class EsportaTabella
{
    public function risposta(string $formato, string $titolo, array $colonne, iterable $righe): Response
    {
        $nome = Str::slug($titolo).'-'.now()->format('Ymd');
        $righe = collect($righe)->map(fn ($r) => array_map(fn ($v) => (string) $v, array_values($r)))->all();

        return match ($formato) {
            'csv' => $this->csv($nome, $colonne, $righe),
            'xlsx' => $this->xlsx($nome, $titolo, $colonne, $righe),
            'pdf' => count($righe) > ElencoPdf::SOGLIA ? response()->streamDownload(fn () => print ElencoPdf::crea([$titolo => ['colonne' => $colonne, 'righe' => $righe]], null, count($colonne) > 6), "$nome.pdf", ['Content-Type' => 'application/pdf']) : Pdf::loadView('pdf.elenco', compact('titolo', 'colonne', 'righe'))
                ->setPaper('a4', count($colonne) > 6 ? 'landscape' : 'portrait')->download("$nome.pdf"),
            default => abort(404),
        };
    }

    private function csv(string $nome, array $colonne, array $righe): Response
    {
        return response()->streamDownload(function () use ($colonne, $righe) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            foreach ([$colonne, ...$righe] as $r) {
                fputcsv($f, array_map([$this, 'neutralizza'], $r), ';', '"', '');
            }
            fclose($f);
        }, "$nome.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Un testo che inizia con =, +, - o @ verrebbe eseguito come formula da Excel. */
    private function neutralizza(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) && ! preg_match('/^[+\-]?[\d\s.,]+$/', $v) ? "'".$v : $v;
    }

    private function xlsx(string $nome, string $titolo, array $colonne, array $righe): Response
    {
        $file = new Spreadsheet;
        $foglio = $file->getActiveSheet()->setTitle(Str::limit(preg_replace('#[\\\\/*?:\[\]]#', ' ', $titolo), 28, ''));
        foreach ([$colonne, ...$righe] as $y => $r) {
            foreach (array_values($r) as $x => $v) {
                $foglio->getCell([$x + 1, $y + 1])->setValueExplicit($v, DataType::TYPE_STRING);
            }
        }
        $ultima = $foglio->getHighestColumn();
        $foglio->getStyle("A1:{$ultima}1")->getFont()->setBold(true);
        $foglio->freezePane('A2');
        for ($i = 1; $i <= count($colonne); $i++) {
            $foglio->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($file))->save('php://output'), "$nome.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
