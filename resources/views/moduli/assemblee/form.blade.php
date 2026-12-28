<x-layout titolo="Chiedi un'assemblea" :percorso="['Assemblee' => route('moduli.assemblee.index')]">
    <p>Se ne può tenere una al mese. Quella di classe dura al massimo due ore, quella di istituto al massimo le ore di lezione di un giorno.@if ($al) L'ultimo giorno utile è il {{ $al->format('d/m/Y') }}.@endif</p>
    <form method="post" action="{{ route('moduli.assemblee.store') }}" data-assemblea="{{ json_encode($docenti) }}">@csrf
        <x-scheda titolo="Quando"><div class="row">
            <x-scelta nome="per" etichetta="Assemblea di" :opzioni="$per" :valore="array_key_first($per)" required />
            <x-campo nome="data" etichetta="Giorno" tipo="date" :min="$dal->format('Y-m-d')" :max="$al?->format('Y-m-d')" required />
            <x-scelta nome="ora" etichetta="Dalla" :opzioni="$ore->mapWithKeys(fn ($n) => [$n => $n.'ª ora'])" vuoto="Scegli" required />
            <x-scelta nome="durata" etichetta="Durata" :opzioni="$ore->mapWithKeys(fn ($n) => [$n => $n === 1 ? '1 ora' : $n.' ore'])" valore="1" required />
        </div><p class="mb-0" data-docenti role="status"></p></x-scheda>
        <x-scheda titolo="Argomenti"><div class="row">
            <x-area nome="ordine_giorno" etichetta="Ordine del giorno" righe="4" maxlength="3000" required />
            <div class="col-12 row" data-solo-istituto><x-campo nome="luogo" etichetta="Luogo" maxlength="150" aiuto="Per esempio palestra o auditorium." /><x-campo nome="esperti" etichetta="Esperti invitati" maxlength="1000" aiuto="Facoltativo. Li autorizza il Consiglio di istituto, per non più di quattro assemblee all'anno." /></div>
        </div></x-scheda>
        <div class="row"><x-spunta nome="consenso" etichetta="I docenti delle ore scelte sono d'accordo" col="col-12" required data-classe="I docenti delle ore scelte sono d'accordo" data-istituto="La chiede la maggioranza del comitato studentesco o almeno il 10% degli studenti" /></div>
        <button class="btn btn-primary">Invia la richiesta</button>
    </form>
</x-layout>
