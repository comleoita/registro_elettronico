<x-pdf titolo="Credenziali">@foreach ($lettere as [$utente, $password])<div @class(['salto' => ! $loop->last])>@include('pdf.testata')<h1>Credenziali per il registro elettronico</h1>
<p>Gentile {{ $utente->nominativo }} ({{ strtolower($utente->ruolo->etichetta()) }}, classe {{ $classe->nome }}),</p><p>ecco le credenziali personali per accedere al registro elettronico all'indirizzo {{ config('app.url') }}.</p>
<table class="dati"><tr><th>Nome utente</th><td>{{ $utente->username }}</td></tr><tr><th>Password temporanea</th><td>{{ $password }}</td></tr></table>
<p>Al primo accesso sarà richiesto di scegliere una nuova password. Le credenziali sono strettamente personali e non vanno comunicate ad altri, nemmeno ai figli o ai compagni.</p></div>@endforeach</x-pdf>
