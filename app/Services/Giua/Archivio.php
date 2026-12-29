<?php

namespace App\Services\Giua;

use App\Services\Importazione\Archivio as Base;

/**
 * Copia provvisoria delle tabelle di giua@school che servono (struttura 1.6).
 * Password, codici di accesso, fotografie, circolari, messaggi e documenti non si leggono.
 */
class Archivio extends Base
{
    public const TABELLE = [
        'configurazione' => ['parametro', 'valore'],
        'istituto' => ['nome'],
        'sede' => ['id', 'nome', 'nome_breve'],
        'corso' => ['id', 'nome', 'nome_breve'],
        'classe' => ['id', 'anno', 'sezione', 'gruppo', 'ore_settimanali', 'sede_id', 'corso_id', 'coordinatore_id', 'segretario_id'],
        'materia' => ['id', 'nome', 'nome_breve', 'tipo', 'media', 'ordinamento'],
        'utente' => ['id', 'ruolo', 'cognome', 'nome', 'sesso', 'data_nascita', 'comune_nascita', 'provincia_nascita', 'codice_fiscale', 'citta', 'provincia', 'indirizzo', 'numeri_telefono', 'email', 'abilitato',
            'bes', 'note_bes', 'autorizza_entrata', 'autorizza_uscita', 'note', 'frequenza_estero', 'religione', 'credito3', 'credito4', 'classe_id', 'alunno_id'],
        'cattedra' => ['id', 'attiva', 'supplenza', 'tipo', 'materia_id', 'docente_id', 'classe_id', 'alunno_id', 'docente_supplenza_id'],
        'orario_docente' => ['orario_id', 'cattedra_id'],
        'cambio_classe' => ['id', 'alunno_id', 'inizio', 'fine', 'classe_id'],
        'lezione' => ['id', 'data', 'ora', 'classe_id', 'gruppo', 'tipo_gruppo', 'materia_id', 'argomento', 'attivita', 'sostituzione'],
        'firma' => ['id', 'lezione_id', 'docente_id', 'tipo', 'argomento', 'attivita', 'alunno_id'],
        'valutazione' => ['id', 'tipo', 'visibile', 'media', 'voto', 'giudizio', 'argomento', 'docente_id', 'alunno_id', 'lezione_id', 'materia_id'],
        'assenza' => ['data', 'giustificato', 'motivazione', 'alunno_id'],
        'entrata' => ['data', 'ora', 'ritardo_breve', 'motivazione', 'giustificato', 'alunno_id'],
        'uscita' => ['data', 'ora', 'motivazione', 'giustificato', 'alunno_id'],
        'nota' => ['id', 'tipo', 'data', 'testo', 'provvedimento', 'annullata', 'classe_id', 'docente_id'],
        'nota_alunno' => ['nota_id', 'alunno_id'],
        'annotazione' => ['id', 'data', 'testo', 'visibile', 'avviso_id', 'classe_id', 'docente_id'],
        'scrutinio' => ['id', 'periodo', 'data', 'inizio', 'fine', 'stato', 'classe_id', 'dati', 'visibile'],
        'proposta_voto' => ['id', 'periodo', 'orale', 'scritto', 'pratico', 'unico', 'debito', 'recupero', 'assenze', 'alunno_id', 'classe_id', 'materia_id'],
        'voto_scrutinio' => ['id', 'orale', 'scritto', 'pratico', 'unico', 'debito', 'recupero', 'assenze', 'scrutinio_id', 'alunno_id', 'materia_id'],
        'esito' => ['id', 'esito', 'credito', 'dati', 'scrutinio_id', 'alunno_id'],
        'storico_esito' => ['classe', 'credito', 'alunno_id'],
    ];

    protected const INDISPENSABILI = ['configurazione', 'sede', 'classe', 'materia', 'utente'];

    protected const MARCA = 'gs_';

    protected const NON_TROVATI = 'Qui non trovo i dati di giua@school: mancano le tabelle di configurazione, sedi, classi, materie o utenti.';

    /** Oltre questa misura un elenco salvato non si interpreta. */
    private const ELENCO_MASSIMO = 1_000_000;

    /**
     * Elenco che giua@school salva nel formato di serializzazione di PHP. Il file viene da fuori:
     * nessuna classe si crea e nessun codice si esegue; ciò che non è un semplice elenco vale vuoto.
     */
    public static function elenco(?string $s): array
    {
        if ($s === null || strlen($s) > self::ELENCO_MASSIMO || ! preg_match('/^a:\d+:\{/', $s)) {
            return [];
        }
        $v = @unserialize($s, ['allowed_classes' => false, 'max_depth' => 8]);

        return is_array($v) ? $v : [];
    }

    /** @return array<string, ?string> parametri della configurazione */
    public function configurazione(): array
    {
        return array_column(iterator_to_array($this->righe('configurazione'), false), 'valore', 'parametro');
    }

    /** Righe di una tabella indicate per il loro numero. @return array<int, array<string, ?string>> */
    public function perNumero(string $tabella, string $dove = '1'): array
    {
        $fuori = [];
        foreach ($this->righe($tabella, 'cast(id as integer)', $dove) as $r) {
            $fuori[(int) $r['id']] = $r;
        }

        return $fuori;
    }
}
