@php($periodi = $alunno->periodiEstero)
@if ($periodi->isNotEmpty() || ($gestione && $alunno->classe?->ordine === 'secondo_grado'))
    <x-scheda titolo="Studio all'estero">
        @forelse ($periodi as $p)<p>Dal @giorno($p->dal) al @giorno($p->al): {{ $p->destinazione }}{{ $p->scuola ? ', '.$p->scuola : '' }} @if ($p->mobilita_id && $gestione && modulo('erasmus'))<a href="{{ route('erasmus.mobilita.show', $p->mobilita_id) }}">Mobilità Erasmus</a>@elseif ($gestione && ! $p->mobilita_id)<x-azione :url="route('alunni.eliminaEstero', [$alunno, $p])" metodo="delete" conferma="Eliminare il periodo all'estero? In quei giorni torneranno a contare le assenze." classe="btn btn-link btn-xs">Elimina</x-azione>@endif</p>
        @empty<p class="text-secondary">Nessun periodo.</p>@endforelse
        @if ($gestione)<details><summary>Aggiungi un periodo</summary><form method="post" action="{{ route('alunni.estero', $alunno) }}" class="pt-4">@csrf<div class="row">
            <x-campo nome="dal" etichetta="Dal" tipo="date" required /><x-campo nome="al" etichetta="Al" tipo="date" required />
            <x-campo nome="destinazione" etichetta="Paese o città" maxlength="120" required /><x-campo nome="scuola" etichetta="Scuola ospitante" maxlength="160" />
        </div><p class="small">In quei giorni non si fa l'appello e non contano assenze. Lo scrutinio non chiede voti e il Consiglio valuta lo studente al rientro.</p><button class="btn btn-primary btn-sm">Salva</button></form></details>@endif
    </x-scheda>
@endif
