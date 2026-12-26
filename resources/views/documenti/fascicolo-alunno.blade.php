<x-layout :titolo="$alunno->nominativo" :percorso="['Fascicoli PEI e PDP' => route('fascicoli.index')]">
    <p>Classe {{ $alunno->classe?->nome_completo ?? 'nessuna' }}. Segnalazione: {{ $alunno->bes ? etichetta('bes', $alunno->bes) : 'nessuna' }}.</p>
    @include('documenti.fascicolo', ['documenti' => $alunno->documenti])
</x-layout>
