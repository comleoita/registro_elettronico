<?php

namespace App\Enums;

enum Ruolo: string
{
    case Dirigente = 'dirigente';
    case Vicedirigente = 'vicedirigente';
    case Dsga = 'dsga';
    case Segreteria = 'segreteria';
    case Ata = 'ata';
    case Docente = 'docente';
    case Studente = 'studente';
    case Genitore = 'genitore';

    /** Lavorano in segreteria: hanno gli stessi permessi di base. */
    public const UFFICIO = [self::Dsga, self::Segreteria];

    /** Tutto il personale amministrativo, tecnico e ausiliario. */
    public const ATA = [self::Dsga, self::Segreteria, self::Ata];

    public function etichetta(): string
    {
        return match ($this) {
            self::Dirigente => 'Dirigente scolastico',
            self::Vicedirigente => 'Vicedirigente',
            self::Dsga => 'DSGA',
            self::Segreteria => 'Personale amministrativo',
            self::Ata => 'Collaboratore scolastico o tecnico',
            self::Docente => 'Docente',
            self::Studente => 'Studente',
            self::Genitore => 'Genitore',
        };
    }
}
