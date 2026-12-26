<div class="sito-griglia">@foreach ($lista as $x)<x-sito.carta :c="$x" :immagini="false" :elemento="$elemento ?? null" />@endforeach</div>
