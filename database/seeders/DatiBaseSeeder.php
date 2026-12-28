<?php

namespace Database\Seeders;

use App\Models\ClasseConcorso;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\OraLezione;
use App\Support\TipoScuola;
use Illuminate\Database\Seeder;

/** Dati indispensabili a ogni installazione: classi di concorso, materie più comuni, scansione oraria. */
class DatiBaseSeeder extends Seeder
{
    /** nome => [sigla, ordine, classi di concorso, tipo, fa media] */
    private const MATERIE = [
        'Religione cattolica o attività alternative' => ['IRC', 10, ['IRC'], 'irc', false],
        'Attività alternativa alla religione cattolica' => ['ALT', 11, [], 'alternativa', false],
        'Studio assistito durante l\'ora di religione' => ['STU', 12, [], 'studio', false],
        'Lingua e letteratura italiana' => ['ITA', 20, ['A-11', 'A-12', 'A-13']],
        'Lingua e cultura latina' => ['LAT', 25, ['A-11', 'A-13']],
        'Lingua e cultura greca' => ['GRE', 27, ['A-13']],
        'Storia' => ['STO', 30, ['A-12', 'A-19']],
        'Storia e geografia' => ['GST', 32, ['A-11', 'A-12', 'A-13']],
        'Filosofia' => ['FIL', 35, ['A-18', 'A-19']],
        'Lingua inglese' => ['ING', 40, ['A-22']],
        'Seconda lingua comunitaria' => ['LI2', 42, ['A-22']],
        'Matematica' => ['MAT', 50, ['A-26', 'A-27', 'A-28', 'A-47']],
        'Fisica' => ['FIS', 55, ['A-20', 'A-27']],
        'Scienze naturali' => ['SCI', 60, ['A-50', 'A-28']],
        'Informatica' => ['INF', 65, ['A-41']],
        'Diritto ed economia' => ['DIR', 70, ['A-46']],
        'Economia aziendale' => ['ECO', 72, ['A-45']],
        'Tecnologia' => ['TEC', 75, ['A-60']],
        'Disegno e storia dell\'arte' => ['ART', 80, ['A-01', 'A-54']],
        'Musica' => ['MUS', 85, ['A-30']],
        'Scienze motorie e sportive' => ['MOT', 90, ['A-48']],
        'Educazione civica' => ['CIV', 95, [], 'civica'],
        'Sostegno' => ['SOS', 200, ['ADEE', 'ADMM', 'ADSS'], 'sostegno', false],
    ];

    public function run(): void
    {
        $f = fopen(database_path('dati/classi_concorso.csv'), 'r');
        $campi = fgetcsv($f, 0, ';', '"', '');
        while ($r = fgetcsv($f, 0, ';', '"', '')) {
            $dati = array_combine($campi, $r);
            ClasseConcorso::firstOrCreate(['codice' => $dati['codice']], ['accorpa' => $dati['accorpa'] ?: null] + $dati);
        }
        fclose($f);

        $id = ClasseConcorso::pluck('id', 'codice');
        $ordini = array_keys(TipoScuola::ordini());
        // Nel primo ciclo le discipline sono quelle dei quadri ministeriali; qui restano religione, educazione civica e sostegno.
        $materie = in_array('secondo_grado', $ordini, true) ? self::MATERIE : array_filter(self::MATERIE, fn ($m) => ($m[3] ?? 'ordinaria') !== 'ordinaria');
        foreach ($materie as $nome => $m) {
            $materia = Materia::firstOrCreate(['nome' => $nome], ['sigla' => $m[0], 'ordine' => $m[1], 'tipo' => $m[3] ?? 'ordinaria', 'fa_media' => $m[4] ?? true]);
            if ($materia->wasRecentlyCreated) {
                $materia->classiConcorso()->sync(array_map(fn ($c) => $id[$c], $m[2]));
            }
        }

        if (TipoScuola::attuale()) {
            foreach (array_intersect_key(['primaria' => ['SP', 5], 'primo_grado' => ['SM-30', 3]], array_flip($ordini)) as [$codice, $anni]) {
                $indirizzo = Indirizzo::firstWhere('codice', $codice);
                foreach (range(1, $anni) as $anno) {
                    $indirizzo?->preparaMaterie($anno);
                }
            }
        }

        if (OraLezione::doesntExist()) {
            foreach ([['08:00', '09:00'], ['09:00', '10:00'], ['10:00', '11:00'], ['11:00', '12:00'], ['12:00', '13:00'], ['13:00', '14:00']] as $i => [$da, $a]) {
                OraLezione::create(['numero' => $i + 1, 'inizio' => $da, 'fine' => $a]);
            }
        }
    }
}
