<x-layout titolo="Risultati degli esami di Stato" :percorso="['Certificati' => route('certificati.index')]">
    @if (! $classe)<x-scheda><p class="mb-0">Non ci sono classi terminali.</p></x-scheda>
    @else
    <form class="row"><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->annoScolastico->nome.', '.$c->nome_completo])" :valore="$classe->id" col="col-md-8" data-invia /></form>
    @php($primo = $esami->first())
    <form method="post" action="{{ route('certificati.esami.classe', $classe) }}">@csrf @method('put')
        <x-scheda><div class="row pt-3"><x-campo nome="commissione" etichetta="Commissione" :valore="$primo?->commissione" maxlength="60" /><x-campo nome="data" etichetta="Data dell'esito" tipo="date" :valore="$primo?->data" /></div>
            <x-tabella :colonne="['Studente', $classe->ordine === 'secondo_grado' ? 'Voto, da 60 a 100' : 'Voto, da 6 a 10', 'Lode', 'Numero del diploma', '']" vuoto="Nessuno studente.">
                @foreach ($iscrizioni as $i)@php($e = $esami->get($i->alunno_id))@php($n = "esami[{$i->alunno_id}]")
                    <tr><td>{{ $i->alunno->nominativo }}<small class="fiscale">{{ $i->alunno->codice_fiscale }}</small></td>
                        <td><input type="number" class="form-control" name="{{ $n }}[voto]" value="{{ old("esami.{$i->alunno_id}.voto", $e?->voto) }}" aria-label="Voto di {{ $i->alunno->nominativo }}"></td>
                        <td><input type="checkbox" name="{{ $n }}[lode]" value="1" @checked(old("esami.{$i->alunno_id}.lode", $e?->lode)) aria-label="Lode a {{ $i->alunno->nominativo }}"></td>
                        <td><input type="text" class="form-control" name="{{ $n }}[diploma]" maxlength="60" value="{{ old("esami.{$i->alunno_id}.diploma", $e?->diploma) }}" aria-label="Diploma di {{ $i->alunno->nominativo }}"></td>
                        <td>@if ($e)<a class="btn btn-outline-primary btn-xs" href="{{ route('certificati.create', ['alunno' => $i->alunno_id, 'tipo' => 'esame']) }}">Certificato</a>@endif</td></tr>
                @endforeach
            </x-tabella><p class="small text-secondary mb-0">Lascia vuoto il voto di chi non ha superato l'esame.</p></x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>@endif
</x-layout>
