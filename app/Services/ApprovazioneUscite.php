<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Autorizzazione;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\User;
use Illuminate\Support\Collection;

/** Chi deve approvare un'uscita prima di raccogliere le adesioni. Le soglie le decide il dirigente. */
class ApprovazioneUscite
{
    public const LIVELLI = ['nessuna' => 'Non serve approvazione', 'coordinatore' => 'Coordinatore della classe', 'dirigenza' => 'Dirigente o vicedirigente', 'dirigente' => 'Solo il dirigente'];

    private const PREDEFINITE = ['giorni' => '1', 'accompagnatori' => '1', 'lunga' => 'dirigenza', 'breve_pochi' => 'coordinatore', 'breve_molti' => 'dirigenza', 'altro' => 'nessuna'];

    /** Tipi che portano la classe fuori da scuola. */
    public const FUORI = ['uscita', 'visita', 'viaggio'];

    /** @return array<string, string> */
    public static function regole(): array
    {
        $r = [];
        foreach (self::PREDEFINITE as $k => $v) {
            $r[$k] = (string) impostazione("uscite_$k", $v);
        }

        return $r;
    }

    public static function salva(array $dati): void
    {
        foreach (array_intersect_key($dati, self::PREDEFINITE) as $k => $v) {
            Impostazione::scrivi("uscite_$k", (string) $v);
        }
    }

    private function classi(Autorizzazione $a): Collection
    {
        return Classe::whereIn('id', $a->alunni->pluck('pivot.classe_id')->unique())->get();
    }

    /** Livello previsto dalle soglie; il coordinatore non può approvare la propria uscita, né quella di classi non sue. */
    public function livello(Autorizzazione $a): string
    {
        $r = self::regole();
        $livello = match (true) {
            ! in_array($a->tipo, self::FUORI, true) => $r['altro'],
            $a->dal->diffInDays($a->al) + 1 > (int) $r['giorni'] => $r['lunga'],
            $a->accompagnatori->count() > (int) $r['accompagnatori'] => $r['breve_molti'],
            default => $r['breve_pochi'],
        };
        if ($livello === 'coordinatore') {
            $coordinatori = $this->classi($a)->pluck('coordinatore_id')->unique();
            if ($coordinatori->count() !== 1 || ! $coordinatori[0] || $coordinatori[0] === $a->autore->docente?->id) {
                return 'dirigenza';
            }
        }

        return $livello;
    }

    public function puoApprovare(User $u, Autorizzazione $a, ?string $livello = null): bool
    {
        return match ($livello ?? $a->approva ?? $this->livello($a)) {
            'nessuna' => true,
            'dirigente' => $u->dirigente(),
            'dirigenza' => $u->dirigenza(),
            default => $u->dirigenza() || ($a->autore_id !== $u->id && ($c = $this->classi($a))->isNotEmpty() && $c->every(fn ($x) => $u->coordina($x))),
        };
    }

    /** Utenti da avvisare quando arriva una richiesta. */
    public function approvatori(Autorizzazione $a): Collection
    {
        $coordinatore = $a->approva === 'coordinatore' ? $this->classi($a)->first()?->coordinatore?->user : null;
        if ($coordinatore?->attivo) {
            return collect([$coordinatore]);
        }

        return User::whereIn('ruolo', $a->approva === 'dirigente' ? [Ruolo::Dirigente] : [Ruolo::Dirigente, Ruolo::Vicedirigente])->where('attivo', true)->get();
    }

    /** Richieste che l'utente può decidere adesso. */
    public function daDecidere(User $u): Collection
    {
        if (! $u->dirigenza() && $u->classiCoordinate()->isEmpty()) {
            return collect();
        }

        return Autorizzazione::with(['alunni', 'autore'])->daApprovare()->orderBy('dal')->get()->filter(fn ($a) => $this->puoApprovare($u, $a))->values();
    }
}
