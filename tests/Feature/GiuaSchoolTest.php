<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\AttivitaSostegno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\CreditoPrecedente;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Genitore;
use App\Models\GruppoClasse;
use App\Models\ImportazioneLamp;
use App\Models\Indirizzo;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\Nota;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Models\Sostituzione;
use App\Models\Voto;
use App\Services\Giua\Archivio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class GiuaSchoolTest extends TestCase
{
    /** Tabelle e colonne come le crea giua@school 1.6, comprese quelle che l'importazione non deve leggere. */
    private const SCHEMA = [
        'configurazione' => 'id creato modificato categoria parametro descrizione valore gestito',
        'istituto' => 'id creato modificato tipo tipo_sigla nome nome_breve email pec url_sito url_registro',
        'sede' => 'id creato modificato nome nome_breve citta indirizzo1 indirizzo2 telefono ordinamento',
        'corso' => 'id creato modificato nome nome_breve',
        'classe' => 'id sede_id corso_id coordinatore_id segretario_id creato modificato anno sezione gruppo ore_settimanali',
        'materia' => 'id creato modificato nome nome_breve tipo valutazione media ordinamento',
        'utente' => 'id responsabile_bes_sede_id classe_id alunno_id creato modificato username password email token token_creato prelogin prelogin_creato abilitato spid ultimo_accesso otp ultimo_otp dispositivo nome cognome sesso data_nascita comune_nascita provincia_nascita codice_fiscale citta provincia indirizzo numeri_telefono notifica rappresentante dati ruolo responsabile_bes rspp bes note_bes autorizza_entrata autorizza_uscita note frequenza_estero religione credito3 credito4 giustifica_online richiesta_certificato foto',
        'cattedra' => 'id materia_id docente_id classe_id alunno_id docente_supplenza_id creato modificato attiva supplenza tipo',
        'orario_docente' => 'id orario_id cattedra_id creato modificato giorno ora',
        'cambio_classe' => 'id alunno_id classe_id creato modificato inizio fine note',
        'lezione' => 'id classe_id materia_id modulo_formativo_id creato modificato data ora gruppo tipo_gruppo argomento attivita sostituzione',
        'firma' => 'id lezione_id docente_id alunno_id creato modificato argomento attivita tipo',
        'valutazione' => 'id docente_id alunno_id lezione_id materia_id creato modificato tipo visibile media voto giudizio argomento ordine',
        'assenza' => 'id alunno_id docente_id docente_giustifica_id utente_giustifica_id creato modificato data giustificato motivazione dichiarazione certificati',
        'entrata' => 'id alunno_id docente_id docente_giustifica_id utente_giustifica_id creato modificato data ora ritardo_breve note valido motivazione giustificato',
        'uscita' => 'id alunno_id docente_id docente_giustifica_id utente_giustifica_id creato modificato data ora note valido motivazione giustificato',
        'nota' => 'id classe_id docente_id docente_provvedimento_id creato modificato tipo data testo provvedimento annullata',
        'nota_alunno' => 'nota_id alunno_id',
        'annotazione' => 'id avviso_id classe_id docente_id creato modificato data testo visibile',
        'scrutinio' => 'id classe_id creato modificato periodo data inizio fine stato dati visibile sincronizzazione',
        'proposta_voto' => 'id alunno_id classe_id materia_id docente_id creato modificato periodo orale scritto pratico unico debito recupero assenze dati',
        'voto_scrutinio' => 'id scrutinio_id alunno_id materia_id creato modificato orale scritto pratico unico debito recupero assenze dati',
        'esito' => 'id scrutinio_id alunno_id creato modificato esito media credito credito_precedente dati',
        'storico_esito' => 'id alunno_id creato modificato classe esito periodo media credito credito_precedente dati',
    ];

    private string $cartella;

    /** I file delle importazioni si chiamano col numero: in parallelo con LampSchoolTest serve una cartella propria. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->cartella = sys_get_temp_dir().'/giuaschool-test-'.getmypid();
        $this->app->useStoragePath($this->cartella);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cartella);
        parent::tearDown();
    }

    /** @var array<string, string> codici fiscali inventati, uguali a ogni chiamata */
    private array $cf = [];

    private function cf(string $chi, string $cognome, string $nome, string $nascita = '2010-03-04', string $sesso = 'M'): string
    {
        return $this->cf[$chi] ??= $this->fiscale($cognome, $nome, $nascita, $sesso);
    }

    /** Un istituto superiore inventato, con una classe articolata, un trasferito, un supplente e la religione. */
    private function sql(int $anno): string
    {
        $dopo = $anno + 1;
        $alu = fn (int $id, string $cognome, string $nome, ?int $classe, array $altro = []) => $altro + ['id' => $id, 'ruolo' => 'ALU', 'cognome' => $cognome, 'nome' => $nome, 'sesso' => 'M', 'classe_id' => $classe, 'abilitato' => 1, 'bes' => 'N', 'religione' => 'S', 'frequenza_estero' => 0, 'password' => 'ParolaDaNonLeggere', 'username' => "u$id", 'numeri_telefono' => 'a:0:{}'];
        $doc = fn (int $id, string $cognome, string $nome, array $altro = []) => $altro + ['id' => $id, 'ruolo' => 'DOC', 'cognome' => $cognome, 'nome' => $nome, 'abilitato' => 1, 'password' => 'ParolaDaNonLeggere', 'username' => "u$id"];
        $righe = [
            'configurazione' => array_map(fn ($p, $v) => ['parametro' => $p, 'valore' => $v],
                ['anno_scolastico', 'anno_inizio', 'anno_fine', 'periodo1_nome', 'periodo1_fine', 'periodo2_nome', 'periodo2_fine', 'periodo3_nome', 'voti_finali_R'],
                ["$anno/$dopo", "$anno-09-12", "$dopo-06-08", 'Primo Quadrimestre', "$dopo-01-31", 'Secondo Quadrimestre', "$dopo-06-08", '',
                    serialize(['min' => 20, 'valori' => '20,21,22,23,24,25,26,27', 'votiAbbr' => '"NC","Insufficiente","Mediocre","Sufficiente","Discreto","Buono","Distinto","Ottimo"'])]),
            'istituto' => [['id' => 1, 'nome' => 'Istituto "Prova" d\'esempio']],
            'sede' => [['id' => 1, 'nome' => 'Sede centrale', 'nome_breve' => 'Centrale'], ['id' => 2, 'nome' => 'Sede staccata', 'nome_breve' => 'Staccata']],
            'corso' => [['id' => 1, 'nome' => 'Liceo scientifico', 'nome_breve' => 'LS'], ['id' => 2, 'nome' => 'Informatica e telecomunicazioni', 'nome_breve' => 'INF'], ['id' => 3, 'nome' => 'Chimica e materiali', 'nome_breve' => 'CHI']],
            'classe' => [
                ['id' => 1, 'anno' => 3, 'sezione' => 'Q', 'gruppo' => '', 'ore_settimanali' => 30, 'sede_id' => 1, 'corso_id' => 1, 'coordinatore_id' => 10, 'segretario_id' => 11],
                ['id' => 2, 'anno' => 3, 'sezione' => 'R', 'gruppo' => null, 'ore_settimanali' => 32, 'sede_id' => 1, 'corso_id' => 2],
                ['id' => 3, 'anno' => 3, 'sezione' => 'R', 'gruppo' => 'INF', 'ore_settimanali' => 32, 'sede_id' => 1, 'corso_id' => 2],
                ['id' => 4, 'anno' => 3, 'sezione' => 'R', 'gruppo' => 'CHI', 'ore_settimanali' => 32, 'sede_id' => 1, 'corso_id' => 3],
                ['id' => 5, 'anno' => 5, 'sezione' => 'Q', 'gruppo' => '', 'ore_settimanali' => 30, 'sede_id' => 2, 'corso_id' => 1],
            ],
            'materia' => [
                ['id' => 1, 'nome' => 'Sostituzione', 'nome_breve' => 'Sost.', 'tipo' => 'U', 'media' => 0],
                ['id' => 2, 'nome' => 'Religione Cattolica o attività alternative', 'nome_breve' => 'Religione', 'tipo' => 'R', 'media' => 0],
                ['id' => 3, 'nome' => 'Condotta', 'nome_breve' => 'Condotta', 'tipo' => 'C', 'media' => 1],
                ['id' => 4, 'nome' => 'Educazione civica', 'nome_breve' => 'Ed. civica', 'tipo' => 'E', 'media' => 1],
                ['id' => 5, 'nome' => 'Matematica', 'nome_breve' => 'Matematica', 'tipo' => 'N', 'media' => 1],
                ['id' => 6, 'nome' => 'Sostegno', 'nome_breve' => 'Sostegno', 'tipo' => 'S', 'media' => 0],
                ['id' => 7, 'nome' => 'Sistemi e reti', 'nome_breve' => 'Sistemi', 'tipo' => 'N', 'media' => 1],
                ['id' => 8, 'nome' => 'Laboratorio di teatro', 'nome_breve' => 'Teatro', 'tipo' => 'N', 'media' => 1],
            ],
            'utente' => [
                $doc(10, "D'Amico", 'Nicolò', ['codice_fiscale' => $this->cf('d10', "D'Amico", 'Nicolò', '1980-05-01'), 'email' => 'nicolo@example.org', 'numeri_telefono' => serialize(['06 1234567', '333 1112223'])]),
                $doc(11, 'Sostegni', 'Sara', ['codice_fiscale' => $this->cf('d11', 'Sostegni', 'Sara', '1985-05-01', 'F')]),
                $doc(12, 'Titolari', 'Tina'),
                $doc(13, 'Supplenti', 'Ugo', ['ruolo' => 'STA', 'email' => 'u13@noemail.local', 'numeri_telefono' => 'O:8:"stdClass":0:{}']),
                $doc(14, 'Capo', 'Ada', ['ruolo' => 'PRE']),
                $alu(20, 'Alfa', 'Aldo', 1, ['religione' => 'A', 'bes' => 'H', 'note_bes' => 'Ha il PEI', 'autorizza_uscita' => 'Esce alle 13', 'codice_fiscale' => $this->cf('a20', 'Alfa', 'Aldo'), 'numeri_telefono' => 'a:1:{i:0;O:8:"stdClass":0:{}}']),
                $alu(21, 'Beta', 'Bice', 3, ['sesso' => 'F', 'codice_fiscale' => $this->cf('a21', 'Beta', 'Bice', '2010-03-04', 'F')]),
                $alu(22, 'Gamma', 'Gino', 5, ['data_nascita' => '2008-01-02', 'credito3' => 9, 'codice_fiscale' => '']),
                $alu(23, 'Delta', 'Dino', null, ['abilitato' => 0, 'codice_fiscale' => $this->cf('a23', 'Delta', 'Dino')]),
                $alu(24, 'Epsilon', 'Elsa', 4, ['sesso' => 'F', 'codice_fiscale' => 'NONVALIDO']),
                $alu(25, 'Senza', 'Classe', null),
                ['id' => 30, 'ruolo' => 'GEN', 'alunno_id' => 20, 'cognome' => 'Alfa', 'nome' => 'Marta', 'sesso' => 'F', 'codice_fiscale' => $this->cf('g30', 'Alfa', 'Marta', '1980-02-02', 'F'), 'email' => 'marta@example.org', 'password' => 'ParolaDaNonLeggere', 'abilitato' => 1],
                ['id' => 31, 'ruolo' => 'GEN', 'alunno_id' => 20, 'cognome' => 'Alfa', 'nome' => 'Aldo', 'sesso' => 'M', 'abilitato' => 1],
            ],
            'cattedra' => [
                ['id' => 1, 'materia_id' => 5, 'docente_id' => 10, 'classe_id' => 1, 'attiva' => 1, 'supplenza' => 0, 'tipo' => 'N'],
                ['id' => 2, 'materia_id' => 7, 'docente_id' => 10, 'classe_id' => 3, 'attiva' => 1, 'supplenza' => 0, 'tipo' => 'I'],
                ['id' => 3, 'materia_id' => 5, 'docente_id' => 12, 'classe_id' => 5, 'attiva' => 0, 'supplenza' => 0, 'tipo' => 'N'],
                ['id' => 4, 'materia_id' => 5, 'docente_id' => 13, 'classe_id' => 5, 'docente_supplenza_id' => 12, 'attiva' => 1, 'supplenza' => 1, 'tipo' => 'N'],
                ['id' => 5, 'materia_id' => 6, 'docente_id' => 11, 'classe_id' => 1, 'alunno_id' => 20, 'attiva' => 1, 'supplenza' => 0, 'tipo' => 'N'],
                ['id' => 6, 'materia_id' => 2, 'docente_id' => 12, 'classe_id' => 1, 'attiva' => 1, 'supplenza' => 0, 'tipo' => 'A'],
                ['id' => 7, 'materia_id' => 8, 'docente_id' => 11, 'classe_id' => 5, 'attiva' => 0, 'supplenza' => 0, 'tipo' => 'N'],
            ],
            // Due orari: vale quello più pieno. Il secondo ha tre ore per la prima cattedra.
            'orario_docente' => [
                ['id' => 1, 'orario_id' => 1, 'cattedra_id' => 1, 'giorno' => 1, 'ora' => 1],
                ['id' => 2, 'orario_id' => 2, 'cattedra_id' => 1, 'giorno' => 1, 'ora' => 1],
                ['id' => 3, 'orario_id' => 2, 'cattedra_id' => 1, 'giorno' => 2, 'ora' => 3],
                ['id' => 4, 'orario_id' => 2, 'cattedra_id' => 1, 'giorno' => 4, 'ora' => 2],
            ],
            'cambio_classe' => [
                ['id' => 1, 'alunno_id' => 21, 'classe_id' => 1, 'inizio' => "$anno-09-01", 'fine' => "$anno-10-15"],
                ['id' => 2, 'alunno_id' => 23, 'classe_id' => 1, 'inizio' => "$anno-09-01", 'fine' => "$anno-11-20"],
            ],
            'lezione' => [
                ['id' => 1, 'data' => "$anno-11-03", 'ora' => 1, 'classe_id' => 1, 'materia_id' => 5, 'tipo_gruppo' => 'N', 'argomento' => "Numeri; (ripasso)\r\n-- fine", 'sostituzione' => 0],
                ['id' => 2, 'data' => "$anno-11-03", 'ora' => 2, 'classe_id' => 3, 'materia_id' => 7, 'gruppo' => 'INF', 'tipo_gruppo' => 'C', 'argomento' => 'Reti', 'sostituzione' => 0],
                ['id' => 3, 'data' => "$anno-11-03", 'ora' => 2, 'classe_id' => 4, 'materia_id' => 5, 'gruppo' => 'CHI', 'tipo_gruppo' => 'C', 'sostituzione' => 0],
                ['id' => 4, 'data' => "$anno-11-04", 'ora' => 3, 'classe_id' => 1, 'materia_id' => 1, 'tipo_gruppo' => 'N', 'sostituzione' => 1],
                ['id' => 5, 'data' => "$anno-11-05", 'ora' => 4, 'classe_id' => 1, 'materia_id' => 2, 'gruppo' => 'A', 'tipo_gruppo' => 'R', 'sostituzione' => 0],
                ['id' => 6, 'data' => "$anno-12-20", 'ora' => 1, 'classe_id' => 1, 'materia_id' => 5, 'tipo_gruppo' => 'N', 'argomento' => 'Dopo la data', 'sostituzione' => 0],
                ['id' => 7, 'data' => "$anno-10-05", 'ora' => 1, 'classe_id' => 5, 'materia_id' => 5, 'tipo_gruppo' => 'N', 'sostituzione' => 0],
                ['id' => 8, 'data' => "$anno-11-10", 'ora' => 1, 'classe_id' => 5, 'materia_id' => 5, 'tipo_gruppo' => 'N', 'sostituzione' => 0],
            ],
            'firma' => array_map(fn ($f) => ['id' => $f[0], 'lezione_id' => $f[1], 'docente_id' => $f[2], 'tipo' => $f[3] ?? 'N'] + ($f[4] ?? []), [
                [1, 1, 10], [2, 1, 11, 'S', ['argomento' => 'Lavoro individuale', 'alunno_id' => 20]], [3, 2, 10], [4, 3, 10], [5, 4, 13], [6, 5, 12], [7, 6, 10], [8, 7, 12], [9, 8, 13],
            ]),
            'valutazione' => array_map(fn ($v) => ['id' => $v[0], 'alunno_id' => $v[1], 'lezione_id' => $v[2], 'materia_id' => $v[3], 'docente_id' => $v[4], 'voto' => $v[5], 'giudizio' => $v[6], 'visibile' => $v[7], 'media' => 1, 'tipo' => 'O', 'argomento' => 'Prova'], [
                [1, 20, 1, 5, 10, 7.5, 'Bene', 1], [2, 20, 1, 5, 10, 6, null, 1], [3, 20, 1, 5, 10, 3, 'Riservato', 0], [4, 21, 2, 7, 10, null, 'Solo giudizio', 1], [5, 20, 5, 2, 12, 25, null, 1],
            ]),
            'assenza' => [['id' => 1, 'alunno_id' => 20, 'data' => "$anno-11-10", 'giustificato' => "$anno-11-11", 'motivazione' => 'Febbre']],
            'entrata' => [['id' => 1, 'alunno_id' => 20, 'data' => "$anno-11-12", 'ora' => '08:10:00', 'ritardo_breve' => 1, 'valido' => 1]],
            'uscita' => [['id' => 1, 'alunno_id' => 22, 'data' => "$anno-11-12", 'ora' => '11:00:00', 'valido' => 1]],
            'nota' => [
                ['id' => 1, 'classe_id' => 3, 'docente_id' => 10, 'tipo' => 'C', 'data' => "$anno-11-12", 'testo' => 'Gruppo rumoroso'],
                ['id' => 2, 'classe_id' => 1, 'docente_id' => 10, 'tipo' => 'I', 'data' => "$anno-11-13", 'testo' => 'Disturba', 'provvedimento' => 'Richiamo', 'annullata' => "$anno-11-14"],
            ],
            'nota_alunno' => [['nota_id' => 2, 'alunno_id' => 20], ['nota_id' => 2, 'alunno_id' => 21]],
            'annotazione' => [
                ['id' => 1, 'classe_id' => 1, 'docente_id' => 10, 'data' => "$anno-11-15", 'testo' => 'Portare il libro', 'visibile' => 1],
                ['id' => 2, 'classe_id' => 1, 'docente_id' => 10, 'data' => "$anno-11-15", 'testo' => 'Fra docenti', 'visibile' => 0],
            ],
            'scrutinio' => [
                ['id' => 1, 'classe_id' => 1, 'periodo' => 'P', 'data' => "$anno-11-30", 'stato' => 'C', 'inizio' => '14:00:00', 'dati' => 'a:0:{}'],
                ['id' => 2, 'classe_id' => 3, 'periodo' => 'P', 'data' => "$anno-11-30", 'stato' => 'C'],
                ['id' => 3, 'classe_id' => 1, 'periodo' => 'F', 'data' => "$dopo-06-10", 'stato' => 'C', 'dati' => 'a:0:{}'],
                ['id' => 4, 'classe_id' => 1, 'periodo' => 'G', 'data' => "$dopo-08-28", 'stato' => 'C'],
                ['id' => 5, 'classe_id' => 5, 'periodo' => 'F', 'data' => "$dopo-06-10", 'stato' => 'C'],
                ['id' => 6, 'classe_id' => 5, 'periodo' => 'P', 'data' => null, 'stato' => 'N'],
                ['id' => 7, 'classe_id' => 4, 'periodo' => 'F', 'data' => "$dopo-06-10", 'stato' => 'C', 'dati' => serialize(['no_scrutinabili' => [24 => ['ore' => 500, 'percentuale' => 40]], 'quando' => new \DateTime('2025-01-01')])],
            ],
            'proposta_voto' => [
                ['id' => 1, 'alunno_id' => 20, 'classe_id' => 1, 'materia_id' => 5, 'periodo' => 'P', 'unico' => 5, 'assenze' => 4],
                ['id' => 2, 'alunno_id' => 20, 'classe_id' => 1, 'materia_id' => 4, 'periodo' => 'P', 'unico' => 7],
                ['id' => 3, 'alunno_id' => 20, 'classe_id' => 1, 'materia_id' => 4, 'periodo' => 'P', 'unico' => 8],
            ],
            'voto_scrutinio' => array_map(fn ($v) => ['id' => $v[0], 'scrutinio_id' => $v[1], 'alunno_id' => $v[2], 'materia_id' => $v[3], 'unico' => $v[4]] + ($v[5] ?? []), [
                [1, 1, 20, 5, 6], [2, 1, 20, 3, 4], [3, 1, 20, 2, 25], [4, 2, 21, 7, 0], [5, 3, 20, 5, 5, ['debito' => 'Equazioni', 'recupero' => 'C', 'assenze' => 12]], [6, 3, 20, 3, 8], [7, 4, 20, 5, 6], [8, 5, 22, 5, 9],
            ]),
            'esito' => [
                ['id' => 1, 'scrutinio_id' => 3, 'alunno_id' => 20, 'esito' => 'S', 'dati' => 'a:0:{}'],
                ['id' => 2, 'scrutinio_id' => 4, 'alunno_id' => 20, 'esito' => 'A', 'credito' => 10],
                ['id' => 3, 'scrutinio_id' => 5, 'alunno_id' => 22, 'esito' => 'A', 'credito' => 12],
            ],
            'storico_esito' => [['id' => 1, 'alunno_id' => 22, 'classe' => '4Q', 'esito' => 'A', 'periodo' => 'F', 'credito' => 11]],
        ];
        $sql = "-- MariaDB dump\n/*!40101 SET NAMES utf8 */;\n";
        foreach (self::SCHEMA as $tabella => $colonne) {
            $colonne = explode(' ', $colonne);
            $sql .= "DROP TABLE IF EXISTS `gs_$tabella`;\nCREATE TABLE `gs_$tabella` (\n".implode(",\n", array_map(fn ($c) => "  `$c` longtext DEFAULT NULL", $colonne)).",\n  KEY `k` (`{$colonne[0]}`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8;\n";
            foreach ($righe[$tabella] ?? [] as $r) {
                $sql .= "INSERT INTO `gs_$tabella` VALUES (".implode(',', array_map(fn ($c) => isset($r[$c]) ? "'".strtr((string) $r[$c], ['\\' => '\\\\', "'" => "\\'", "\r" => '\r', "\n" => '\n'])."'" : 'NULL', $colonne)).");\n";
            }
        }

        return $sql;
    }

    private function carica(string $sql, array $altro = [])
    {
        return $this->post('/impostazioni/importa/file', $altro + ['da' => 'giua', 'file' => UploadedFile::fake()->createWithContent('giua.sql', $sql)]);
    }

    private function copia(ImportazioneLamp $i, string $fino, array $scelte = []): ImportazioneLamp
    {
        $this->put("/impostazioni/importa/{$i->id}", ['fino' => $fino] + $scelte)->assertSessionHasNoErrors()->assertRedirect("/impostazioni/importa/{$i->id}/conferma");
        $this->post("/impostazioni/importa/{$i->id}/avvia", ['capito' => 1, 'copia_fatta' => 1, 'data' => $fino])->assertSessionHasNoErrors();
        $this->postJson("/impostazioni/importa/{$i->id}/avanza")->assertOk()->assertJson(['inCorso' => false]);
        $i->refresh();
        $this->assertSame('finita', $i->stato, (string) $i->messaggio);

        return $i;
    }

    private static function alunno(string $cognome): Alunno
    {
        return Alunno::where('cognome', $cognome)->sole();
    }

    public function test_importa_l_anno_in_corso(): void
    {
        $anno = anno_corrente();
        $y = $anno->inizio->year;
        $this->travelTo("$y-12-28 10:00");
        $voti = Voto::count();
        $dopo = Voto::where('data', '>', "$y-12-01")->count();
        $this->come('dirigente');
        $this->carica($this->sql($y))->assertSessionHasNoErrors()->assertRedirect();
        $i = ImportazioneLamp::sole();
        $this->assertSame(['giua', "$y/".($y + 1)], [$i->provenienza, $i->nome_anno]);
        $this->get("/impostazioni/importa/{$i->id}")->assertOk()->assertSee('giua@school')->assertSee('Laboratorio di teatro')->assertSee('Liceo scientifico')->assertSee('Giudizio sospeso');
        $this->assertSame($voti, Voto::count());

        $liceo = Indirizzo::where('ordine', 'secondo_grado')->first();
        $i = $this->copia($i, "$y-12-01", ['materie' => [8 => ''], 'indirizzi' => [$liceo->id], 'esiti' => ['S' => 'sospeso', 'A' => 'ammesso']]);
        $this->assertFileDoesNotExist($i->percorso());
        $this->get("/impostazioni/importa/{$i->id}")->assertOk()->assertSee('Importazione finita')->assertSee('codici fiscali mancanti');

        // Classi: i gruppi di giua@school diventano gruppi di una sola classe articolata.
        $q = Classe::where(['anno_scolastico_id' => $anno->id, 'sezione' => 'Q', 'anno' => 3])->sole();
        $r = Classe::where(['anno_scolastico_id' => $anno->id, 'sezione' => 'R', 'anno' => 3])->sole();
        $this->assertSame(['Centrale', $liceo->id], [$q->sede, $q->indirizzo_id]);
        $this->assertSame(['CHI', 'INF'], $r->gruppi->pluck('nome')->all());
        [$chi, $inf] = $r->gruppi->pluck('id')->all();

        // Persone.
        $aldo = self::alunno('Alfa');
        $this->assertSame([$this->cf['a20'], 'alternativa', 'L104'], [$aldo->codice_fiscale, $aldo->religione, $aldo->bes]);
        $this->assertStringContainsString('PEI', $aldo->note_riservate);
        $this->assertNull(self::alunno('Gamma')->codice_fiscale);
        $this->assertNull(self::alunno('Epsilon')->codice_fiscale);
        $this->assertFalse(Alunno::where('cognome', 'Senza')->exists());
        $this->assertFalse(Docente::where('cognome', 'Capo')->exists());
        $nicolo = Docente::where('cognome', "D'Amico")->sole();
        $this->assertSame(['nicolo@example.org', '06 1234567', '333 1112223', 'nicolò.damico'], [$nicolo->email, $nicolo->telefono, $nicolo->cellulare, str_replace('nicolo.', 'nicolò.', $nicolo->user->username)]);
        $this->assertNull(Docente::where('cognome', 'Supplenti')->sole()->email);
        $this->assertSame($nicolo->id, $q->coordinatore_id);
        $marta = Genitore::where(['cognome' => 'Alfa', 'nome' => 'Marta'])->sole();
        $this->assertSame([$aldo->id], $marta->alunni->pluck('id')->all());
        $this->assertSame('madre', $marta->alunni->first()->pivot->parentela);
        $this->assertFalse(Genitore::where(['cognome' => 'Alfa', 'nome' => 'Aldo'])->exists());
        $this->get('/anagrafica/mancanti')->assertOk()->assertSee('Gamma')->assertSee('Epsilon');

        // Cambi di classe: chi si è spostato e chi è andato via.
        $bice = self::alunno('Beta')->iscrizioni()->orderBy('dal')->get();
        $this->assertSame([[$q->id, "$y-10-15", null], [$r->id, null, $inf]], $bice->map(fn ($x) => [$x->classe_id, $x->al?->format('Y-m-d'), $x->gruppo_id])->all());
        $dino = self::alunno('Delta')->iscrizioni()->sole();
        $this->assertSame([$q->id, "$y-11-20"], [$dino->classe_id, $dino->al->format('Y-m-d')]);
        $this->assertSame($chi, self::alunno('Epsilon')->iscrizioni()->sole()->gruppo_id);

        // Cattedre, sostegno e supplenza.
        $quinta = Classe::where(['anno_scolastico_id' => $anno->id, 'sezione' => 'Q', 'anno' => 5])->sole();
        $titolare = Cattedra::where('classe_id', $quinta->id)->whereRelation('materia', 'nome', 'Matematica')->sole();
        $this->assertNull($titolare->al);
        $s = Sostituzione::where('cattedra_id', $titolare->id)->sole();
        $this->assertSame(['Supplenti', "$y-11-10"], [$s->supplente->cognome, $s->dal->format('Y-m-d')]);
        $this->assertSame($inf, Cattedra::where(['classe_id' => $r->id, 'tipo' => 'compresenza'])->sole()->gruppo_id);
        $this->assertSame(3, Cattedra::where(['classe_id' => $q->id, 'tipo' => 'titolare'])->max('ore_settimanali'));
        $this->assertSame(1, Cattedra::where(['classe_id' => $r->id, 'tipo' => 'compresenza'])->sole()->ore_settimanali);
        $this->assertSame([$aldo->id], Cattedra::where(['classe_id' => $q->id, 'tipo' => 'sostegno'])->sole()->alunniSeguiti->pluck('id')->all());
        $alternativa = Materia::where('tipo', 'alternativa')->first();
        $this->assertTrue(Cattedra::where(['classe_id' => $q->id, 'materia_id' => $alternativa->id])->exists());

        // Lezioni: l'ora in due gruppi dello stesso docente resta una; il sostegno è a parte e riservato.
        $lezioni = Lezione::where('classe_id', $q->id)->orderBy('data')->orderBy('tipo')->get();
        $this->assertSame(['ordinaria', 'sostegno', 'supplenza', 'ordinaria'], $lezioni->pluck('tipo')->all());
        $this->assertSame("Numeri; (ripasso)\r\n-- fine", $lezioni[0]->argomento);
        $this->assertSame($alternativa->id, $lezioni[3]->materia_id);
        $this->assertSame($inf, Lezione::where('classe_id', $r->id)->sole()->gruppo_id);
        $this->assertSame('Lavoro individuale', AttivitaSostegno::where('alunno_id', $aldo->id)->sole()->testo);

        // Voti: quello nascosto resta fuori, la religione di chi fa l'alternativa è un'altra materia.
        $suoi = Voto::where('alunno_id', $aldo->id)->orderBy('data')->orderBy('colonna')->get();
        $this->assertSame([7.5, 6.0, 8.0], $suoi->pluck('valore')->all());
        $this->assertSame([1, 2, 1], $suoi->pluck('colonna')->all());
        $this->assertSame($alternativa->id, $suoi[2]->materia_id);
        $this->assertSame('NV', Voto::where('alunno_id', self::alunno('Beta')->id)->sole()->codice);

        $eventi = EventoPresenza::where('alunno_id', $aldo->id)->orderBy('data')->get();
        $this->assertSame(['assenza', 'ritardo'], $eventi->pluck('tipo')->all());
        $this->assertSame(['Febbre', 'Ritardo breve'], $eventi->pluck('motivazione')->all());
        $this->assertNotNull($eventi[1]->giustificata_il);
        $this->assertSame('uscita', EventoPresenza::where('alunno_id', self::alunno('Gamma')->id)->sole()->tipo);

        $this->assertSame($inf, Nota::where('testo', 'Gruppo rumoroso')->sole()->gruppo_id);
        $this->assertSame(2, Nota::where('testo', 'Disturba')->whereNotNull('annullata_il')->count());
        $this->assertTrue(Nota::where('testo', 'Portare il libro')->where('tipo', 'generica')->exists());
        $this->assertFalse(Nota::where('testo', 'Fra docenti')->exists());

        // Scrutinio del primo periodo: religione, civica, condotta "NC", non classificato; il finale è dopo la data.
        $primo = Scrutinio::where('classe_id', $q->id)->sole();
        $this->assertTrue($primo->chiuso());
        $di = fn (int $materia) => ScrutinioVoto::where(['scrutinio_id' => $primo->id, 'alunno_id' => $aldo->id, 'materia_id' => $materia])->sole();
        $mate = Materia::where('nome', 'Matematica')->value('id');
        $this->assertSame([5, 6, 4], [$di($mate)->proposto, $di($mate)->definitivo, $di($mate)->ore_assenza]);
        $this->assertSame(8, $di(Materia::where('tipo', 'civica')->value('id'))->proposto);
        $this->assertSame(8, $di($alternativa->id)->definitivo);
        $this->assertNull(ScrutinioEsito::where(['scrutinio_id' => $primo->id, 'alunno_id' => $aldo->id])->sole()->comportamento);
        $gruppo = Scrutinio::where('classe_id', $r->id)->sole();
        $this->assertTrue(ScrutinioVoto::where('scrutinio_id', $gruppo->id)->sole()->non_classificato);

        // Ciò che viene dopo la data resta.
        $mie = [$q->id, $r->id, $quinta->id];
        $this->assertSame($dopo, Voto::whereNotIn('classe_id', $mie)->count());
        foreach (["/registro/{$q->id}?data=$y-11-03", "/registro/{$r->id}?data=$y-11-03", '/classi', route('alunni.index')] as $u) {
            $this->assertSame(200, $this->get($u)->status(), $u);
        }

        // Ripetendo la copia non si raddoppia nulla.
        $conti = fn () => [Alunno::count(), Docente::count(), Genitore::count(), Classe::count(), Cattedra::count(), Sostituzione::count(), Lezione::count(), Voto::count(), Nota::count(), EventoPresenza::count(), Scrutinio::count(), ScrutinioVoto::count(), ScrutinioEsito::count(), AttivitaSostegno::count(), Materia::count(), GruppoClasse::count()];
        $prima = $conti();
        $this->carica($this->sql($y))->assertSessionHasNoErrors();
        $j = ImportazioneLamp::latest('id')->first();
        $this->assertNotNull($j->analisi['alunni'][20]['uguale']);
        $this->assertNotNull($j->analisi['docenti'][10]['uguale']);
        $zeta = fn (string $c) => Docente::where('cognome', $c)->value('id');
        $this->copia($j, "$y-12-01", ['materie' => [8 => ''], 'indirizzi' => [$liceo->id], 'docenti' => [12 => $zeta('Titolari'), 13 => $zeta('Supplenti')], 'alunni' => [24 => self::alunno('Epsilon')->id]]);
        $this->assertSame($prima, $conti());
    }

    public function test_scrutinio_finale_recupero_e_crediti_di_un_anno_passato(): void
    {
        $corrente = anno_corrente();
        $y = $corrente->inizio->year - 1;
        $this->come('dirigente');
        $this->carica($this->sql($y))->assertSessionHasNoErrors();
        $i = $this->copia(ImportazioneLamp::sole(), ($y + 1).'-08-31', ['esiti' => ['S' => 'sospeso', 'A' => 'ammesso']]);
        $this->assertSame($corrente->id, AnnoScolastico::where('corrente', true)->sole()->id);
        $anno = AnnoScolastico::with('periodi')->firstWhere('nome', "$y/".($y + 1));
        $this->assertSame(['Primo Quadrimestre', 'Secondo Quadrimestre'], $anno->periodi->sortBy('inizio')->pluck('nome')->all());

        $aldo = self::alunno('Alfa');
        $finale = $anno->periodi->firstWhere('finale', true);
        $q = Classe::where(['anno_scolastico_id' => $anno->id, 'sezione' => 'Q', 'anno' => 3])->sole();
        $s = Scrutinio::where(['classe_id' => $q->id, 'periodo_id' => $finale->id])->sole();
        $this->assertSame(($y + 1).'-08-28', $s->data_integrativo->format('Y-m-d'));
        $v = ScrutinioVoto::where(['scrutinio_id' => $s->id, 'alunno_id' => $aldo->id])->sole();
        $this->assertSame([5, 6, 'corso', 'Equazioni', 12], [$v->definitivo, $v->voto_recupero, $v->recupero, $v->carenze, $v->ore_assenza]);
        $e = ScrutinioEsito::where(['scrutinio_id' => $s->id, 'alunno_id' => $aldo->id])->sole();
        $this->assertSame(['sospeso', 'ammesso', 10, 8], [$e->esito, $e->esito_integrativo, $e->credito, $e->comportamento]);

        $gino = self::alunno('Gamma');
        $this->assertSame(['ammesso_esame', 12], [($x = ScrutinioEsito::where('alunno_id', $gino->id)->sole())->esito, $x->credito]);
        $this->assertSame([3 => 9, 4 => 11], CreditoPrecedente::where('alunno_id', $gino->id)->orderBy('anno_corso')->pluck('credito', 'anno_corso')->all());
        $this->assertSame('non_validato', ScrutinioEsito::where('alunno_id', self::alunno('Epsilon')->id)->sole()->esito);
    }

    public function test_solo_la_dirigenza_e_solo_file_di_giua(): void
    {
        $sql = $this->sql(2024);
        foreach (['docente.scienze', 'segreteria', 'studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get('/impostazioni/importa')->assertForbidden();
            $this->get('/impostazioni/importa?da=giua')->assertForbidden();
            $this->carica($sql)->assertForbidden();
            $this->post('/impostazioni/importa/database', ['da' => 'giua'])->assertForbidden();
        }
        $this->come('dirigente');
        $this->get('/impostazioni/importa')->assertOk()->assertSee('giua@school')->assertSee('Prefisso delle tabelle');
        $this->get('/impostazioni/importa?da=giua')->assertOk()->assertDontSee('Prefisso delle tabelle');
        $this->get('/impostazioni/lampschool')->assertOk();
        // Un file di un altro programma, o di giua@school caricato come LAMPSchool, si rifiuta.
        $this->carica("CREATE TABLE altro (id int);\nINSERT INTO altro VALUES (1);")->assertSessionHasErrors('prefisso');
        $this->carica("CREATE TABLE tbl_parametri (parametro text);\nINSERT INTO tbl_parametri VALUES ('x');")->assertSessionHasErrors('prefisso');
        $this->carica($sql, ['da' => 'lampschool'])->assertSessionHasErrors('prefisso');
        $this->carica($sql, ['da' => 'altro'])->assertSessionHasErrors('da');
        $this->carica(str_replace("'2024/2025'", "'boh'", $sql))->assertSessionHasErrors('prefisso');
        $this->post('/impostazioni/importa/database', ['da' => 'giua', 'host' => 'localhost;charset=x', 'porta' => 3306, 'database' => 'a', 'utente' => 'b'])->assertSessionHasErrors('host');
        $this->assertSame(0, ImportazioneLamp::count());

        // Nell'archivio provvisorio le password non entrano nemmeno.
        $this->carica(gzencode($sql))->assertSessionHasNoErrors();
        $i = ImportazioneLamp::sole();
        $this->assertStringNotContainsString('ParolaDaNonLeggere', file_get_contents($i->percorso()));
        $i->delete();
        $this->assertFileDoesNotExist($i->percorso());
    }

    public function test_gli_elenchi_salvati_non_creano_oggetti(): void
    {
        $this->assertSame(['1', '2'], Archivio::elenco(serialize(['1', '2'])));
        $this->assertSame([], Archivio::elenco('O:8:"stdClass":0:{}'));
        $this->assertSame([], Archivio::elenco('a:1:{'));
        $this->assertSame([], Archivio::elenco(serialize(array_fill(0, 200000, 'x'))));
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, Archivio::elenco('a:1:{i:0;O:8:"stdClass":0:{}}')[0]);
    }
}
