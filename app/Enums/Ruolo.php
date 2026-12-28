<?php

namespace App\Enums;

enum Ruolo: string
{
    case Dirigente = 'dirigente';
    case Vicedirigente = 'vicedirigente';
    case Segreteria = 'segreteria';
    case Ata = 'ata';
    case Docente = 'docente';
    case Studente = 'studente';
    case Genitore = 'genitore';

    public function etichetta(): string
    {
        return match ($this) {
            self::Dirigente => 'Dirigente scolastico',
            self::Vicedirigente => 'Vicedirigente',
            self::Segreteria => 'Personale amministrativo',
            self::Ata => 'Collaboratore scolastico o tecnico',
            self::Docente => 'Docente',
            self::Studente => 'Studente',
            self::Genitore => 'Genitore',
        };
    }
}
