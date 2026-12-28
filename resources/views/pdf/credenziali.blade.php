<x-pdf titolo="Credenziali">@foreach ($testi as $testo)<div @class(['salto' => ! $loop->last])>@include('pdf.testata')<div class="testo">{!! $testo !!}</div></div>@endforeach</x-pdf>
