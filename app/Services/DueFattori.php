<?php

namespace App\Services;

use App\Models\ChiaveDueFattori;
use App\Models\User;
use App\Support\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

/** Codice temporaneo come secondo passaggio dell'accesso, con codici di recupero monouso. */
class DueFattori
{
    private const CODICI = 10;

    public function attivo(User $u): bool
    {
        return ChiaveDueFattori::whereKey($u->id)->whereNotNull('attivo_il')->exists();
    }

    /** @return string[] ruoli per cui la dirigenza lo ha reso obbligatorio */
    public static function ruoli(): array
    {
        return array_filter(explode(',', (string) impostazione('due_fattori_ruoli', '')));
    }

    public static function obbligatorio(User $u): bool
    {
        return in_array($u->ruolo->value, self::ruoli(), true);
    }

    /** SPID, CIE e CNS bastano da soli, salvo diversa scelta della dirigenza. */
    public static function sostituito(?string $metodo): bool
    {
        return in_array($metodo, ['spid', 'cie', 'cns'], true) && impostazione('due_fattori_non_con_spid', '1') === '1';
    }

    /** Chiave in attesa di conferma: resta la stessa finché non viene attivata. */
    public function prepara(User $u): ChiaveDueFattori
    {
        return ChiaveDueFattori::firstOrCreate(['user_id' => $u->id], ['segreto' => Totp::segreto()]);
    }

    /** Immagine vettoriale generata qui: la chiave non passa da servizi esterni. */
    public function qr(ChiaveDueFattori $c, User $u): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString(Totp::uri($c->segreto, $u->username, impostazione('istituto_nome', 'Registro elettronico')));

        return substr($svg, strpos($svg, '<svg'));
    }

    /** @return string[]|null codici di recupero, da mostrare una volta sola */
    public function attiva(User $u, string $codice): ?array
    {
        $c = ChiaveDueFattori::find($u->id);
        if (! $c || $c->attivo_il || ! $this->accetta($c, $codice)) {
            return null;
        }
        $c->update(['attivo_il' => now()]);

        return $this->nuoviRecuperi($u);
    }

    /** @return string[] */
    public function nuoviRecuperi(User $u): array
    {
        $alfabeto = 'abcdefghjkmnpqrstuvwxyz23456789';
        $codici = array_map(function () use ($alfabeto) {
            $c = implode('', array_map(fn () => $alfabeto[random_int(0, strlen($alfabeto) - 1)], range(1, 12)));

            return implode('-', str_split($c, 4));
        }, range(1, self::CODICI));
        ChiaveDueFattori::findOrFail($u->id)->update(['recupero' => array_map($this->impronta(...), $codici)]);

        return $codici;
    }

    private function impronta(string $codice): string
    {
        return hash_hmac('sha256', preg_replace('/[^a-z0-9]/', '', strtolower($codice)), config('app.key'));
    }

    /** Codice dell'app o di recupero; ognuno vale una sola volta. */
    public function verifica(User $u, string $codice): bool
    {
        $c = ChiaveDueFattori::whereKey($u->id)->whereNotNull('attivo_il')->first();

        return $c !== null && ($this->accetta($c, $codice) || $this->recupera($c, $codice));
    }

    private function accetta(ChiaveDueFattori $c, string $codice): bool
    {
        $codice = preg_replace('/\s+/', '', $codice);
        $passo = preg_match('/^\d{6}$/', $codice) ? Totp::passo($c->segreto, $codice, now()->getTimestamp()) : null;

        // L'aggiornamento condizionato rifiuta un codice già usato, anche in due richieste contemporanee.
        return $passo !== null && ChiaveDueFattori::whereKey($c->user_id)->where(fn ($q) => $q->whereNull('ultimo_passo')->orWhere('ultimo_passo', '<', $passo))->update(['ultimo_passo' => $passo]) === 1;
    }

    private function recupera(ChiaveDueFattori $c, string $codice): bool
    {
        $impronta = $this->impronta($codice);

        return DB::transaction(function () use ($c, $impronta) {
            $c = ChiaveDueFattori::whereKey($c->user_id)->lockForUpdate()->first();
            $prima = $c->getRawOriginal('recupero');
            $restano = array_values(array_filter($c->recupero ?? [], fn ($i) => ! hash_equals($i, $impronta)));
            if ($prima === null || count($restano) === count($c->recupero)) {
                return false;
            }

            return ChiaveDueFattori::whereKey($c->user_id)->where('recupero', $prima)->update(['recupero' => encrypt(json_encode($restano), false)]) === 1;
        });
    }

    public function azzera(User $u): void
    {
        ChiaveDueFattori::whereKey($u->id)->delete();
    }
}
