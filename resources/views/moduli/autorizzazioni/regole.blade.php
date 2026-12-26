@use('App\Services\ApprovazioneUscite')
<x-layout titolo="Chi approva le uscite" :percorso="['Gite e autorizzazioni' => route('moduli.autorizzazioni.index')]">
    <form method="post" action="{{ route('moduli.autorizzazioni.regole') }}">@csrf @method('put')
        <x-scheda titolo="Soglie"><div class="row">
            <x-campo nome="giorni" etichetta="Un'uscita è breve se dura al massimo" tipo="number" min="1" max="30" :valore="$regole['giorni']" col="col-md-6" required aiuto="Giorni." />
            <x-campo nome="accompagnatori" etichetta="Pochi accompagnatori: al massimo" tipo="number" min="0" max="30" :valore="$regole['accompagnatori']" col="col-md-6" required aiuto="Docenti." />
        </div></x-scheda>
        <x-scheda titolo="Chi approva"><div class="row">
            @foreach (['breve_pochi' => 'Uscita breve con pochi accompagnatori', 'breve_molti' => 'Uscita breve con più accompagnatori', 'lunga' => 'Uscita più lunga della soglia', 'altro' => 'Conferenze, eventi e attività a scuola'] as $k => $n)<x-scelta :nome="$k" :etichetta="$n" :opzioni="ApprovazioneUscite::LIVELLI" :valore="$regole[$k]" />@endforeach
        </div><p class="small text-secondary mb-0">Se le classi hanno coordinatori diversi, o se l'uscita la organizza il coordinatore stesso, decide sempre la dirigenza. Il dirigente può approvare in ogni caso.</p></x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
</x-layout>
