<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Votazione extends Model
{
    use Tracciabile;

    public const MODI = ['online' => 'Online: ognuno vota dal registro', 'presidente' => 'In aula: il presidente registra i voti'];

    protected $table = 'votazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['segreta' => 'boolean', 'aperta_il' => 'datetime', 'scade_il' => 'datetime', 'chiusa_il' => 'datetime'];
    }

    public function riunione(): BelongsTo
    {
        return $this->belongsTo(Riunione::class);
    }

    public function punto(): BelongsTo
    {
        return $this->belongsTo(PuntoRiunione::class);
    }

    public function opzioni(): HasMany
    {
        return $this->hasMany(OpzioneVoto::class)->orderBy('id');
    }

    public function conclusa(): bool
    {
        return $this->chiusa_il !== null || ($this->scade_il !== null && $this->scade_il->isPast());
    }

    public function inCorso(): bool
    {
        return $this->aperta_il !== null && ! $this->conclusa();
    }

    public function dalPresidente(): bool
    {
        return $this->modo === 'presidente';
    }

    public function votanti(): int
    {
        if ($this->dalPresidente()) {
            return (int) $this->opzioni->sum('voti');
        }

        return DB::table('votazione_votanti')->where('votazione_id', $this->id)->count();
    }

    public function haVotato(?Partecipante $p): bool
    {
        return $p !== null && DB::table('votazione_votanti')->where(['votazione_id' => $this->id, 'partecipante_id' => $p->id])->exists();
    }

    /** Valida se ha votato più della metà degli aventi diritto. */
    public function valida(): bool
    {
        return $this->votanti() * 2 > (int) $this->aventi_diritto;
    }

    /** Con voto palese: opzione => nomi. Nel voto segreto il collegamento non esiste. */
    public function nominativi(): array
    {
        return $this->segreta ? [] : DB::table('votazione_votanti')->join('riunione_partecipanti', 'riunione_partecipanti.id', '=', 'partecipante_id')->where('votazione_id', $this->id)
            ->orderBy('nome')->get(['opzione_id', 'nome'])->groupBy('opzione_id')->map->pluck('nome')->all();
    }

    /**
     * Voti espressi in aula e registrati da chi presiede; ripetere l'operazione li sostituisce.
     *
     * @param  array<int, int>  $totali  opzione => voti
     * @param  array<int, int>  $nomi  partecipante => opzione, solo con voto palese
     */
    public function registra(array $totali, array $nomi, int $aventi): void
    {
        DB::transaction(function () use ($totali, $nomi, $aventi) {
            DB::table('votazione_votanti')->where('votazione_id', $this->id)->delete();
            foreach ($nomi as $p => $o) {
                DB::table('votazione_votanti')->insert(['votazione_id' => $this->id, 'partecipante_id' => $p, 'opzione_id' => $o]);
            }
            $totali = $nomi ? array_count_values($nomi) : $totali;
            foreach ($this->opzioni()->get() as $o) {
                DB::table('votazione_opzioni')->where('id', $o->id)->update(['voti' => (int) ($totali[$o->id] ?? 0)]);
            }
            $this->update(['modo' => 'presidente', 'aventi_diritto' => $aventi, 'aperta_il' => $this->aperta_il ?? now(), 'scade_il' => null, 'chiusa_il' => now()]);
        });
        $this->unsetRelation('opzioni');
    }

    /** Registra il voto una sola volta; nel voto segreto la scelta non viene associata a nessuno. */
    public function vota(Partecipante $p, OpzioneVoto $o): bool
    {
        return DB::transaction(function () use ($p, $o) {
            $nuovo = DB::table('votazione_votanti')->insertOrIgnore(['votazione_id' => $this->id, 'partecipante_id' => $p->id, 'opzione_id' => $this->segreta ? null : $o->id]);
            if ($nuovo) {
                DB::table('votazione_opzioni')->where('id', $o->id)->increment('voti');
            }

            return (bool) $nuovo;
        });
    }
}
