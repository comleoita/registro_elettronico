<?php

namespace App\Services;

use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Verifica;
use FirmaTessera\Servizi\VerificaFirma;
use RuntimeException;
use Throwable;

/** Controlla le firme digitali dei file arrivati: PDF firmati e buste .p7m. */
class FirmeRicevute
{
    public function __construct(private VerificaFirma $verifica) {}

    public static function p7m(Documento $d): bool
    {
        return str_ends_with(mb_strtolower($d->nome), '.p7m');
    }

    public function controlla(Documento $d): Verifica
    {
        $file = $d->contenuto();
        $firme = [];
        $errore = null;
        try {
            if (self::p7m($d)) {
                [, $firme] = $this->apri($file);
            } elseif (str_starts_with($file, '%PDF') && str_contains($file, '/ByteRange')) {
                $firme = $this->verifica->pdf($file);
            }
        } catch (RuntimeException $e) {
            $errore = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $errore = 'La firma non si riesce a leggere.';
        }
        $esito = match (true) {
            $errore !== null => 'non_valida', ! $firme => 'nessuna',
            collect($firme)->contains(fn ($f) => Verifica::dubbi($f) !== []) => 'dubbia', default => 'valida',
        };

        return Verifica::updateOrCreate(['documento_id' => $d->id], ['esito' => $esito, 'errore' => $errore === null ? null : mb_substr($errore, 0, 300), 'firme' => $firme, 'verificata_il' => now()]);
    }

    /** Una busta può contenerne altre: si arriva al documento. @return array{0: string, 1: list<array>} */
    private function apri(string $file): array
    {
        $firme = [];
        for ($i = 0; $i < 5; $i++) {
            $r = $this->verifica->p7m($file);
            $firme = [...$firme, ...$r['firme']];
            $file = $r['contenuto'];
            if (! str_starts_with($file, "\x30\x82") && ! str_starts_with($file, "\x30\x83") && ! str_starts_with($file, "\x30\x80")) {
                break;
            }
        }

        return [$file, $firme];
    }

    /** Il documento dentro la busta .p7m, con il suo nome. @return array{nome: string, contenuto: string} */
    public function contenuto(Documento $d): array
    {
        $nome = $d->nome;
        while (str_ends_with(mb_strtolower($nome), '.p7m')) {
            $nome = substr($nome, 0, -4);
        }

        return ['nome' => $nome ?: 'documento', 'contenuto' => $this->apri($d->contenuto())[0]];
    }

    /** Documenti arrivati negli ultimi giorni e non ancora controllati. */
    public function recenti(int $quanti = 15): int
    {
        $n = 0;
        $q = Documento::whereHas('registrazione', fn ($r) => $r->where('verso', 'entrata')->whereNull('origine_type')->whereNull('scartata_il')->where('registrata_il', '>=', now()->subDays(3))->where(fn ($w) => $w->doesntHave('busta')->orWhereHas('busta', fn ($b) => $b->whereNotNull('aperta_il'))))
            ->whereNotIn('id', Verifica::select('documento_id'))->where(fn ($w) => $w->where('mime', 'application/pdf')->orWhere('nome', 'like', '%.p7m'));
        foreach ($q->limit($quanti)->get() as $d) {
            rescue(fn () => $this->controlla($d));
            $n++;
        }

        return $n;
    }
}
