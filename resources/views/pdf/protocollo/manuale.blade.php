<x-pdf titolo="Manuale di gestione documentale"><style>.testo h3 { page-break-after: avoid; } .testo table th { background: #e8f0f9; text-align: left; }</style>@include('pdf.testata')
<div class="testo">{!! $testo !!}</div></x-pdf>
