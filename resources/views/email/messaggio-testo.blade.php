{!! impostazione('istituto_nome', 'Registro elettronico') !!}

{!! $titolo !!}

@foreach ($righe as $r)
{!! $r !!}

@endforeach
@if ($collegamento)
{!! $pulsante !!}: {!! $collegamento !!}

@endif
{!! $motivo !!}
