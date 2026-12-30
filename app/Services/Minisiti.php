<?php

namespace App\Services;

use App\Models\Sito\Contenuto;
use App\Models\Sito\Minisito;
use App\Support\Collegamento;
use Illuminate\Support\Facades\Cache;

/** Minisiti tematici: domini propri, collegamenti al sito della scuola e verifica del dominio. */
class Minisiti
{
    private const CHIAVE = 'minisiti.domini';

    /** Dominio => id, anche di quelli non in linea: da un dominio assegnato il registro non si apre mai. @return array<string, int> */
    public static function domini(): array
    {
        return Cache::rememberForever(self::CHIAVE, fn () => Minisito::withTrashed()->whereNotNull('dominio')->pluck('id', 'dominio')->all());
    }

    public static function dimentica(): void
    {
        Cache::forget(self::CHIAVE);
    }

    /** Nomi con cui si raggiunge il registro. Vuoto se la scuola non li ha elencati: allora si accetta qualunque nome. @return list<string> */
    public static function hostNoti(): array
    {
        $elenco = config('sito.host');

        return $elenco ? [...$elenco, self::hostPrincipale()] : [];
    }

    public static function hostPrincipale(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** Indirizzo già pronto per un minisito, quando il DNS manda al server tutti i nomi della scuola. */
    public static function proposto(Minisito $m): ?string
    {
        if (impostazione('dominio_pronto') !== '1' || impostazione('dominio_minisiti') !== '1') {
            return null;
        }
        $d = $m->slug.'.'.impostazione('dominio_scuola');
        // Nomi che di solito hanno già un loro uso, e quelli del registro.
        $occupati = in_array($m->slug, ['www', 'mail', 'smtp', 'imap', 'pop', 'webmail', 'ftp', 'cns', 'registro', 'autodiscover'], true)
            || in_array($d, [...Dominio::altri(), impostazione('dominio_registro'), self::hostPrincipale(), ...config('sito.host')], true);

        return $occupati || strlen($m->slug) > 63 || Minisito::withTrashed()->where('dominio', $d)->whereKeyNot($m->getKey())->exists() ? null : $d;
    }

    /** Dà un indirizzo ai minisiti che non ne hanno. Quello principale resta /minisiti/... finché la scuola non decide. */
    public function assegnaIndirizzi(?Minisito $solo = null): void
    {
        foreach ($solo ? [$solo] : Minisito::whereNull('dominio')->get() as $m) {
            if (! $m->dominio && $d = self::proposto($m)) {
                $m->update(['dominio' => $d]);
            }
        }
    }

    /** Indirizzo di una pagina del sito della scuola: da un dominio di minisito si torna sempre a quello principale. */
    public function scuola(string $url): string
    {
        $percorso = Collegamento::relativo($url) ?? '/';

        return request()->attributes->has('minisito') ? Collegamento::assoluto($percorso) : url($percorso);
    }

    /**
     * Collegamenti che ogni minisito riporta sempre. Con il sito della scuola spento,
     * privacy e note legali si leggono dentro il minisito.
     *
     * @return array<string, string>
     */
    public function legali(Minisito $m): array
    {
        $acceso = app(Sito::class)->attivo();
        $x = [];
        foreach (['note' => ['Note legali', 'note-legali'], 'privacy' => ['Privacy policy', 'privacy']] as $k => [$nome, $percorso]) {
            if ($c = $this->legale($k)) {
                $x[$nome] = $acceso ? $this->scuola($c->url) : $m->url($percorso);
            }
        }

        return $x + array_filter(['Dichiarazione di accessibilità' => impostazione('sito_accessibilita'), 'Obiettivi di accessibilità' => impostazione('sito_obiettivi')])
            + ($acceso ? ['Segnala un problema di accessibilità' => $this->scuola('/accessibilita'), 'Amministrazione trasparente' => $this->scuola('/amministrazione-trasparente')] : []);
    }

    public function legale(string $quale): ?Contenuto
    {
        $c = Contenuto::find(impostazione("sito_pagina_$quale"));

        return $c?->inLinea() && $c->visibilita === 'tutti' ? $c : null;
    }

    /**
     * Il dominio porta allo stesso server del registro? Si confrontano solo gli indirizzi del DNS:
     * il registro non apre mai il dominio scritto dall'utente.
     *
     * @return array{0: bool, 1: string}
     */
    public function verifica(string $dominio): array
    {
        $principale = self::hostPrincipale();
        if (! str_contains($principale, '.') || filter_var($principale, FILTER_VALIDATE_IP)) {
            return [false, "L'indirizzo principale del registro ($principale) non è un dominio: la verifica si può fare solo sul server definitivo."];
        }
        $nostri = $this->risolvi($principale);
        if (! $nostri) {
            return [false, "Il DNS non conosce $principale, l'indirizzo principale del registro: controlla APP_URL."];
        }
        $suoi = $this->risolvi($dominio);
        if (! $suoi) {
            return [false, "Il DNS non conosce ancora $dominio. Se hai appena creato il record, riprova tra qualche ora."];
        }

        return array_intersect($suoi, $nostri) ? [true, "Il DNS è a posto: $dominio porta allo stesso server di $principale."]
            : [false, "$dominio esiste, ma porta a un altro server: correggi il record DNS."];
    }

    /** Indirizzi IP di un nome. @return list<string> */
    protected function risolvi(string $host): array
    {
        // Il punto finale evita che il server aggiunga il proprio dominio al nome cercato.
        $v4 = gethostbynamel("$host.") ?: [];
        $v6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return [...$v4, ...$v6];
    }
}
