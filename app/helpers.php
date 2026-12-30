<?php

use App\Enums\Ruolo;
use App\Models\AnnoScolastico;
use App\Models\Impostazione;
use App\Models\User;
use App\Support\Dirigenti;
use App\Support\ModuliRegistro;

function impostazione(string $chiave, mixed $default = null): mixed
{
    return Impostazione::leggi($chiave, $default);
}

/** Vero se la dirigenza tiene acceso questo modulo del registro: l'elenco è in ModuliRegistro. */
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

/** Nome del DSGA per firme e documenti: l'utenza con quel ruolo, altrimenti quello scritto nei dati dell'istituto. */
function nome_dsga(): ?string
{
    return once(fn () => User::where('ruolo', Ruolo::Dsga)->where('attivo', true)->latest('id')->first()?->nominativo) ?? (impostazione('istituto_dsga') ?: null);
}

/** Nome del dirigente scolastico in servizio in quella data; senza data, quello attuale. */
function nome_dirigente(?DateTimeInterface $alla = null): string
{
    return Dirigenti::alla($alla);
}

/** Nome della scuola sui documenti: tipo e denominazione insieme, senza ripetere il tipo se è già scritto nel nome. */
function nome_scuola(string $altrimenti = 'Istituto scolastico'): string
{
    $nome = trim((string) impostazione('istituto_nome'));
    $tipo = trim((string) impostazione('sito_tipo'));

    return $nome === '' ? $altrimenti : ($tipo === '' || mb_stripos($nome, $tipo) !== false ? $nome : "$tipo $nome");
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
