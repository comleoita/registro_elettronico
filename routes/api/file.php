<?php

use App\Http\Controllers as C;

// Sono le stesse funzioni delle pagine: anche i permessi sono gli stessi. Gli indirizzi arrivano già pronti nel campo "url" delle altre risposte.
$pdf = 'application/pdf';

return ['nome' => 'File', 'descrizione' => 'File e PDF. Gli indirizzi si trovano nel campo url delle altre risposte e chiedono lo stesso token.', 'ordine' => 200,
    'rotte' => [
        'GET allegati/{allegato}' => ['tutti', [C\AllegatoController::class, '__invoke'], 'Allegato', 'chiave' => 'allegato', 'scarica' => '*/*'],
        'GET circolari/{circolare}/pdf' => ['tutti', [C\CircolareController::class, 'pdf'], 'Circolare in PDF', 'chiave' => 'circolare', 'scarica' => $pdf],
        'GET pagelle/{scrutinio}/{alunno}/pdf' => ['tutti', [C\ScrutinioController::class, 'pagella'], 'Pagella pubblicata', 'chiave' => 'pagella', 'scarica' => $pdf],
        'GET recuperi/{scrutinio}/{alunno}/pdf' => ['tutti', [C\ScrutinioController::class, 'recuperi'], 'Comunicazione dei recuperi', 'chiave' => 'recuperi', 'modulo' => 'registro', 'scarica' => $pdf],
        'GET pagelline/{pagellina}/{alunno}/pdf' => ['tutti', [C\PagellinaController::class, 'studente'], 'Pagellina pubblicata', 'chiave' => 'pagellina', 'modulo' => 'registro', 'scarica' => $pdf],
        'GET pagelle/anni-passati/{registro}/pdf' => ['tutti', [C\ArchivioController::class, 'scarica'], 'Pagella di un anno passato', 'chiave' => 'archivio', 'scarica' => $pdf],
        'GET competenze/{scrutinio}/{alunno}/pdf' => ['tutti', [C\CompetenzeController::class, 'pdf'], 'Certificazione delle competenze', 'chiave' => 'competenze', 'scarica' => $pdf],
        'GET certificati/{certificato}/pdf' => ['tutti', [C\CertificatoController::class, 'pdf'], 'Certificato', 'chiave' => 'certificato', 'scarica' => $pdf],
        'GET documenti-classe/{documento}/pdf' => ['tutti', [C\DocumentoDidatticoController::class, 'pdf'], 'Programma o documento della classe', 'chiave' => 'documento', 'scarica' => $pdf],
        'GET richieste/{richiesta}/pdf' => ['tutti', [C\RichiestaController::class, 'pdf'], 'Richiesta in PDF', 'chiave' => 'richiesta', 'scarica' => $pdf],
        'GET autorizzazioni/{autorizzazione}/{alunno}/pdf' => ['tutti', [C\AutorizzazioneController::class, 'pdf'], 'Autorizzazione di uno studente', 'chiave' => 'autorizzazione', 'scarica' => $pdf],
        'GET libri/{elenco}/pdf' => ['tutti', [C\LibroController::class, 'pdf'], 'Elenco dei libri di testo', 'chiave' => 'libri', 'modulo' => 'libri', 'scarica' => $pdf],
        'GET attestati/{attestato}/pdf' => ['tutti', [C\AttivitaController::class, 'attestato'], 'Attestato di un\'attività', 'chiave' => 'attestato', 'scarica' => $pdf],
        'GET riunioni/{riunione}/pdf/{documento}' => ['tutti', [C\RiunioneController::class, 'pdf'], 'Documento di una riunione', 'chiave' => 'riunione', 'scarica' => $pdf, 'testi' => ['documento' => ['convocazione', 'verbale', 'presenze', 'firme']]],
        'GET delibere/{delibera}/pdf' => ['tutti', [C\VotazioneController::class, 'pdfDelibera'], 'Delibera', 'chiave' => 'delibera', 'scarica' => $pdf],
        'GET corsi/elementi/{elemento}/materiale/{allegato}' => ['tutti', [C\Corsi\ElementoController::class, 'materiale'], 'File del materiale collegato a una lezione', 'chiave' => 'materiale', 'scarica' => '*/*'],
        'GET elezioni/nomine/{nomina}/decreto' => ['tutti', [C\ElezioneController::class, 'decreto'], 'Decreto di nomina', 'chiave' => 'nomina', 'modulo' => 'elezioni', 'scarica' => $pdf],
    ]];
