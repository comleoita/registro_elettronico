<x-layout titolo="Studenti seguiti" :percorso="['Cattedre' => route('cattedre.index')]">
    <x-scheda :titolo="$cattedra->docente->nominativo.', '.$cattedra->classe->nome">
        <p>Scegli gli studenti affidati al docente di sostegno. L'informazione è riservata: la vedono i docenti della classe e la dirigenza, mai le altre famiglie.</p>
        <form method="post" action="{{ route('sostegno.assegna', $cattedra) }}">@csrf @method('put')
            <div class="row">@foreach ($alunni as $a)<x-spunta nome="alunni[]" :etichetta="$a->nominativo.($a->bes ? ' ('.$a->bes.')' : '')" :val="$a->id" :valore="$cattedra->alunniSeguiti->contains($a)" col="col-md-4 mb-2" />@endforeach</div>
            <button class="btn btn-primary btn-sm mt-3">Salva</button>
        </form>
    </x-scheda>
</x-layout>
