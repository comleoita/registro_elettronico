<?php

use App\Models\AnnoScolastico;
use App\Models\Impostazione;
use App\Support\ModuliRegistro;

function impostazione(string $chiave, mixed $default = null): mixed
{
    return Impostazione::leggi($chiave, $default);
}

/** Vero se la dirigenza tiene acceso questo modulo del registro: protocollo, libri, fsl, sito o elezioni. */
function modulo(string $nome): bool
{
    return ModuliRegistro::acceso($nome);
}

function anno_corrente(): ?AnnoScolastico
{
    return once(fn () => AnnoScolastico::where('corrente', true)->first());
}

/** Voce di config/registro.php leggibile, con ripiego sulla chiave. */
function etichetta(string $elenco, ?string $chiave): string
{
    return $chiave === null ? '' : (config("registro.$elenco")[$chiave] ?? $chiave);
}

/** Comune della scuola senza CAP e provincia, per "luogo e data" sui documenti. */
function comune_scuola(): string
{
    $comune = trim((string) impostazione('istituto_comune'));

    return trim(preg_replace(['/^\d{5}[\s,-]*/', '/[\s,-]*(\([A-Za-z]{2}\)|\s[A-Z]{2})$/'], '', $comune));
}

/** Indirizzo pubblico del logo della scuola, se è stato caricato. */
function logo_scuola(): ?string
{
    $file = impostazione('istituto_logo');

    return $file ? route('logo', ['v' => substr(md5($file), 0, 8)]) : null;
}

/** Indirizzo di uno stile o di uno script: cambia quando cambia il file, così il browser non usa quello vecchio. */
function risorsa(string $file): string
{
    return asset($file).'?v='.dechex(@filemtime(public_path($file)) ?: 0);
}
