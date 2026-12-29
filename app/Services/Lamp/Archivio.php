<?php

namespace App\Services\Lamp;

use App\Services\Importazione\Archivio as Base;

/** Copia provvisoria delle tabelle di LAMPSchool che servono. */
class Archivio extends Base
{
    /** Tabelle e colonne lette. Le password e i documenti restano fuori. */
    public const TABELLE = [
        'parametri' => ['parametro', 'valore'],
        'comuni' => ['idcomune', 'denominazione'],
        'classi' => ['idclasse', 'anno', 'sezione', 'specializzazione', 'oresett', 'idcoordinatore'],
        'materie' => ['idmateria', 'denominazione', 'sigla', 'media', 'progrpag'],
        'docenti' => ['iddocente', 'cognome', 'nome', 'datanascita', 'telefono', 'telcel', 'email', 'idutente', 'sostegno'],
        'utenti' => ['idutente', 'tipo'],
        'alunni' => ['idalunno', 'cognome', 'nome', 'datanascita', 'sesso', 'codfiscale', 'certificato', 'idcomnasc', 'indirizzo', 'idcomres', 'telefono', 'telcel', 'email', 'idclasse', 'autentrata', 'autuscita', 'idtutore'],
        'tutori' => ['idtutore', 'cognome', 'nome', 'datanascita', 'telefono', 'telcel', 'email', 'tipo', 'idalunno'],
        'cambiamenticlasse' => ['idcambiamentoclasse', 'idalunno', 'idclasse', 'datafine'],
        'cattnosupp' => ['iddocente', 'idmateria', 'idclasse', 'idalunno'],
        'lezioni' => ['idlezione', 'idclasse', 'datalezione', 'iddocente', 'idmateria', 'numeroore', 'orainizio', 'argomenti', 'attivita'],
        'firme' => ['idlezione', 'iddocente'],
        'valutazioniintermedie' => ['idvalint', 'idalunno', 'idmateria', 'iddocente', 'idclasse', 'tipo', 'data', 'voto', 'giudizio'],
        'assenze' => ['idalunno', 'data', 'giustifica', 'datagiustifica'],
        'ritardi' => ['idalunno', 'data', 'oraentrata', 'numeroore', 'giustifica', 'datagiustifica'],
        'usciteanticipate' => ['idalunno', 'data', 'orauscita', 'numeroore', 'giustifica', 'datagiustifica'],
        'notealunno' => ['idnotaalunno', 'idclasse', 'data', 'iddocente', 'testo', 'provvedimenti'],
        'noteindalu' => ['idnotaalunno', 'idalunno'],
        'noteclasse' => ['idnotaclasse', 'data', 'idclasse', 'iddocente', 'testo', 'provvedimenti'],
        'scrutini' => ['idscrutinio', 'idclasse', 'periodo', 'datascrutinio', 'stato', 'orainizioscrutinio', 'orafinescrutinio', 'luogoscrutinio'],
        'valutazionifinali' => ['idalunno', 'idmateria', 'votoscritto', 'votoorale', 'votopratico', 'votounico', 'assenze', 'periodo'],
        'giudizi' => ['idclasse', 'periodo', 'idalunno', 'giudizio'],
        'esiti' => ['idalunno', 'idclasse', 'esito', 'integrativo', 'credito'],
        'tipiesiti' => ['idtipoesito', 'descrizione', 'passaggio'],
    ];

    /** Senza queste il file non è di LAMPSchool. */
    protected const INDISPENSABILI = ['parametri', 'classi', 'alunni', 'docenti', 'materie'];

    protected const MARCA = 'tbl_';

    protected const NON_TROVATI = 'Qui non trovo i dati di LAMPSchool: mancano le tabelle di classi, alunni, docenti, materie o parametri.';

    /** @return array<string, mixed> parametri di LAMPSchool */
    public function parametri(): array
    {
        return array_column(iterator_to_array($this->righe('parametri'), false), 'valore', 'parametro');
    }
}
