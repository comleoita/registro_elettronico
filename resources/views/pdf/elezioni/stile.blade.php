{{-- Aspetto comune dei manifesti; le misure crescono con il formato A3. --}}
@php($k = $a3 ? 1.41 : 1)
<style>
@page { margin: {{ 13 * $k }}mm {{ 14 * $k }}mm; }
.testata .nome { font-size: {{ 13 * $k }}pt; } .testata .cont { font-size: {{ 7.5 * $k }}pt; } .testata .emblema { height: {{ 44 * $k }}pt; } .testata .ministero { height: {{ 17 * $k }}pt; } .testata .logo { max-height: {{ 48 * $k }}pt; max-width: {{ 80 * $k }}pt; }
h1 { font-size: {{ 21 * $k }}pt; color: #0b4a8f; margin: {{ 8 * $k }}pt 0 {{ 3 * $k }}pt; line-height: 1.1; }
.sotto { text-align: center; font-size: {{ 11 * $k }}pt; margin: 0 0 {{ 10 * $k }}pt; }
.testo { font-size: {{ 9.5 * $k }}pt; } .testo p { margin-bottom: {{ 5 * $k }}pt; }
.quando { border: {{ 1.4 * $k }}pt solid #0b4a8f; background: #eaf1fa; text-align: center; font-size: {{ 14 * $k }}pt; font-weight: bold; padding: {{ 7 * $k }}pt; margin: 0 0 {{ 9 * $k }}pt; }
.fascia { background: #0b4a8f; color: #fff; font-size: {{ 12.5 * $k }}pt; font-weight: bold; padding: {{ 3.5 * $k }}pt {{ 8 * $k }}pt; }
.fascia small { font-size: {{ 8.5 * $k }}pt; font-weight: normal; }
.blocco { page-break-inside: avoid; margin: {{ 9 * $k }}pt 0; } .blocco td { vertical-align: top; }
.colonna { border: .8pt solid #b9c9dc; border-top: 0; padding: {{ 5 * $k }}pt {{ 8 * $k }}pt; font-size: {{ 10.5 * $k }}pt; line-height: 1.4; }
.colonna b.t { font-size: {{ 8 * $k }}pt; color: #0b4a8f; } .colonna .vuoto { color: #555; font-size: {{ 9 * $k }}pt; }
.firma { text-align: right; font-size: {{ 9.5 * $k }}pt; margin-top: {{ 10 * $k }}pt; page-break-inside: avoid; } .nota { font-size: {{ 7 * $k }}pt; }
</style>
