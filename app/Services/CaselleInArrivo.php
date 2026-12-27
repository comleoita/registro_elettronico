<?php

namespace App\Services;

use App\Models\Impostazione;
use App\Support\ClienteImap;
use App\Support\ClientePop;
use App\Support\Segreti;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Caselle PEO e PEC da cui arrivano i documenti da protocollare: spente finché non si inseriscono i dati di accesso. */
class CaselleInArrivo
{
    public const PROTOCOLLI = ['imap' => 'IMAP (consigliato)', 'pop' => 'POP3'];

    public const PORTE = ['imap' => 993, 'pop' => 995];

    private const PER_VOLTA = 50;

    private static function v(string $casella, string $campo, ?string $altrimenti = null): ?string
    {
        return impostazione("casella_{$casella}_$campo", $altrimenti);
    }

    public function attiva(string $casella): bool
    {
        return self::v($casella, 'attiva') === '1' && self::v($casella, 'host') && self::v($casella, 'utente') && Segreti::leggi("casella_{$casella}_password");
    }

    private function connetti(string $casella): ClienteImap|ClientePop
    {
        $tipo = self::v($casella, 'tipo', 'imap');
        $classe = $tipo === 'pop' ? ClientePop::class : ClienteImap::class;

        return new $classe((string) self::v($casella, 'host'), (int) self::v($casella, 'porta', (string) self::PORTE[$tipo]), (string) self::v($casella, 'utente'), (string) Segreti::leggi("casella_{$casella}_password"), self::v($casella, 'protezione', 'ssl') === 'ssl');
    }

    /** Prova l'accesso senza scaricare nulla. */
    public function prova(string $casella): void
    {
        $c = $this->connetti($casella);
        $c instanceof ClienteImap ? $c->apri(self::v($casella, 'cartella') ?: 'INBOX') : $c->elenco();
        $c->chiudi();
    }

    /** Legge tutte le caselle accese: il problema di una non ferma l'altra. */
    public function leggi(): int
    {
        if (! modulo('protocollo')) {
            return 0;
        }

        return collect(array_keys(Posta::CASELLE))->filter($this->attiva(...))->sum($this->leggiCasella(...));
    }

    /** Segna subito da dove partire: i messaggi che arrivano prima della lettura successiva non vanno persi. */
    public function inizia(string $casella): void
    {
        if ($this->attiva($casella) && ! self::v($casella, 'ultimo')) {
            $this->leggiCasella($casella);
        }
    }

    private function leggiCasella(string $casella): int
    {
        try {
            $c = $this->connetti($casella);
            $n = $c instanceof ClienteImap ? $this->imap($casella, $c) : $this->pop($casella, $c);
            $c->chiudi();
            Impostazione::scrivi("casella_{$casella}_errore", null);
            Impostazione::scrivi("casella_{$casella}_letta", now()->format('Y-m-d H:i:s'));

            return $n;
        } catch (Throwable $e) {
            report($e);
            Impostazione::scrivi("casella_{$casella}_errore", mb_substr($e->getMessage(), 0, 250));

            return 0;
        }
    }

    /** Alla prima lettura parte dai messaggi che arrivano da quel momento: la posta vecchia non si importa da sola. */
    private function imap(string $casella, ClienteImap $c): int
    {
        $chiave = "casella_{$casella}_ultimo";
        $validita = $c->apri(self::v($casella, 'cartella') ?: 'INBOX');
        [$prima, $ultimo] = [...explode(':', (string) impostazione($chiave, ':')), ''];
        if ($prima !== $validita) {
            $ultimo = max([0, ...$c->dopo(0)]);
            Impostazione::scrivi($chiave, "$validita:$ultimo");
        }
        $n = 0;
        foreach (array_slice($c->dopo((int) $ultimo), 0, self::PER_VOLTA) as $uid) {
            $nuovo = app(PostaProtocollo::class)->messaggio($c->messaggio($uid), $casella);
            Impostazione::scrivi($chiave, "$validita:$uid");
            $n += $nuovo ? 1 : 0; // Le ricevute non sono nuovi messaggi.
        }

        return $n;
    }

    /** POP3 non numera i messaggi in modo stabile: si ricordano quelli già visti e ancora presenti sul server. */
    private function pop(string $casella, ClientePop $c): int
    {
        $sul = array_map(fn ($id) => hash('sha256', $id), $c->elenco());
        $t = fn () => DB::table('posta_letti')->where('casella', $casella);
        $visti = $t()->pluck('messaggio')->flip();
        $chiave = "casella_{$casella}_ultimo";
        if (impostazione($chiave) !== 'pop') {
            $t()->delete();
            foreach (array_chunk(array_values(array_unique($sul)), 500) as $gruppo) {
                DB::table('posta_letti')->insert(array_map(fn ($m) => ['casella' => $casella, 'messaggio' => $m], $gruppo));
            }
            Impostazione::scrivi($chiave, 'pop');

            return 0;
        }
        foreach (array_chunk($visti->keys()->diff($sul)->values()->all(), 500) as $spariti) {
            $t()->whereIn('messaggio', $spariti)->delete();
        }
        $n = 0;
        foreach (array_slice(array_filter($sul, fn ($m) => ! $visti->has($m)), 0, self::PER_VOLTA, true) as $numero => $m) {
            $nuovo = app(PostaProtocollo::class)->messaggio($c->messaggio($numero), $casella);
            DB::table('posta_letti')->insertOrIgnore(['casella' => $casella, 'messaggio' => $m]);
            $n += $nuovo ? 1 : 0; // Le ricevute non sono nuovi messaggi.
        }

        return $n;
    }
}
