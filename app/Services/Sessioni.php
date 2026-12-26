<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Sessioni aperte di un utente. L'identificativo vero non esce mai: alla pagina arriva solo un'impronta. */
class Sessioni
{
    public function disponibili(): bool
    {
        return config('session.driver') === 'database';
    }

    private function tabella()
    {
        return DB::connection(config('session.connection'))->table(config('session.table'));
    }

    private function impronta(string $id): string
    {
        return hash_hmac('sha256', $id, config('app.key'));
    }

    public function elenco(User $u, Request $request): Collection
    {
        if (! $this->disponibili()) {
            return collect();
        }

        return $this->tabella()->where('user_id', $u->id)->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->orderByDesc('last_activity')->get()
            ->map(fn ($s) => (object) ['id' => $this->impronta($s->id), 'ip' => $s->ip_address, 'dispositivo' => self::dispositivo((string) $s->user_agent), 'attiva_il' => now()->setTimestamp($s->last_activity), 'questa' => $s->id === $request->session()->getId()]);
    }

    public function chiudi(User $u, string $impronta): bool
    {
        $id = $this->disponibili() ? $this->tabella()->where('user_id', $u->id)->pluck('id')->first(fn ($i) => hash_equals($this->impronta($i), $impronta)) : null;

        return $id !== null && $this->tabella()->where('user_id', $u->id)->where('id', $id)->delete() > 0;
    }

    public function chiudiTutte(User $u, ?string $tranne = null): void
    {
        if ($this->disponibili()) {
            $this->tabella()->where('user_id', $u->id)->when($tranne, fn ($q) => $q->where('id', '!=', $tranne))->delete();
        }
    }

    private static function dispositivo(string $agente): string
    {
        $cerca = fn (array $voci) => collect($voci)->first(fn ($nome, $segno) => str_contains($agente, $segno));

        return implode(' su ', array_filter([
            $cerca(['Edg' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari']),
            $cerca(['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'CrOS' => 'Chromebook', 'Mac OS' => 'Mac', 'Linux' => 'Linux']),
        ])) ?: 'Dispositivo sconosciuto';
    }
}
