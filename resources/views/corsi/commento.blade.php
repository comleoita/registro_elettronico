{{-- Un commento o una risposta: ogni livello rientra un po' di più, fino al quinto. --}}
<div @class(['commento', 'nascosto' => $m->nascosto_il, 'risposta livello-'.min(5, $m->livello) => $m->livello]) id="commento-{{ $m->id }}">
    @if ($m->eliminato_il)<em class="text-secondary">Commento eliminato</em>
    @else
        <strong>{{ $m->autore?->nominativo ?? 'Utente' }}</strong> <small>{{ $m->created_at->translatedFormat('j M, H:i') }}{{ $m->nascosto_il ? ' · nascosto agli studenti' : '' }}</small><div class="testo-libero">{!! $m->html !!}</div>
        <div class="commento-comandi">
            @if ($scrive)<details class="rispondi"><summary>Rispondi</summary>@include('corsi.scrivi-commento', ['id' => "rispondi-$m->id", 'risposta' => $m])</details>@endif
            @if ($gestisce)<x-azione :url="route('corsi.commenti.nascondi', $m)" metodo="put" classe="btn btn-link btn-xs">{{ $m->nascosto_il ? 'Mostra' : 'Nascondi' }}</x-azione>@endif
            @if ($gestisce || ($m->autore_id === $u->id && $commenta))<x-azione :url="route('corsi.commenti.elimina', $m)" metodo="delete" conferma="Eliminare il commento?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif
        </div>
    @endif
</div>
