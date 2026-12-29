// Gestione dei minisiti: righe di menu e collegamenti, anteprima dei colori.
document.querySelectorAll('[data-righe]').forEach((box) => {
    const lista = box.querySelector('ol');
    const nuova = box.querySelector('[data-nuova]');
    let n = lista.children.length;
    // L'indirizzo serve solo per la scelta "Un altro indirizzo".
    const mostra = (li) => { const url = li.querySelector('[name$="[url]"]'); if (url) url.hidden = li.querySelector('select').value !== 'url'; };
    const conta = () => { nuova.hidden = lista.children.length >= Number(box.dataset.righe); };
    [...lista.children].forEach(mostra);
    conta();
    lista.addEventListener('change', (e) => { if (e.target.matches('select')) mostra(e.target.closest('li')); });
    lista.addEventListener('click', (e) => {
        const b = e.target.closest('button');
        const li = b?.closest('li');
        if (!b) return;
        if ('via' in b.dataset) { li.remove(); conta(); nuova.focus(); return; }
        const altra = 'su' in b.dataset ? li.previousElementSibling : li.nextElementSibling;
        if (altra) { 'su' in b.dataset ? altra.before(li) : altra.after(li); b.focus(); }
    });
    nuova.addEventListener('click', () => {
        const pezzo = document.createElement('ol');
        pezzo.innerHTML = box.querySelector('template').innerHTML.replaceAll('__N__', n++);
        const li = pezzo.firstElementChild;
        lista.append(li);
        mostra(li);
        conta();
        li.querySelector('input:not([type=hidden])').focus();
    });
});

const aspetto = document.querySelector('[data-aspetto]');
if (aspetto) {
    const luce = (c) => {
        const [r, g, b] = [1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16) / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const rapporto = (a, b) => { const [x, y] = [luce(a), luce(b)]; return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
    // Stessi calcoli di App\Support\Contrasto: il server ripete la correzione al salvataggio.
    const suBianco = (c) => {
        let rgb = [1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16));
        while (rapporto(c, '#ffffff') < 4.5) { rgb = rgb.map((v) => Math.floor(v * 0.95)); c = '#' + rgb.map((v) => v.toString(16).padStart(2, '0')).join(''); }
        return c;
    };
    const testoSu = (c) => (rapporto('#ffffff', c) >= 4.5 ? '#ffffff' : '#000000');
    const campi = Object.fromEntries([...aspetto.querySelectorAll('[data-colore]')].map((c) => [c.dataset.colore, c]));
    const quadro = aspetto.querySelector('.anteprima-minisito');
    const disegna = () => {
        const principale = suBianco(campi.principale.value);
        Object.entries({ principale, testata: campi.testata.value, 'testata-testo': testoSu(campi.testata.value), piede: campi.piede.value, 'piede-testo': testoSu(campi.piede.value) }).forEach(([k, v]) => quadro.style.setProperty(`--${k}`, v));
        aspetto.querySelector('[data-contrasto]').textContent = principale !== campi.principale.value ? 'Il colore dei collegamenti è troppo chiaro per leggersi su bianco: useremo questa tinta più scura, come nell\'anteprima.' : 'I colori scelti si leggono bene.';
    };
    aspetto.addEventListener('input', (e) => { if (e.target.dataset.colore) disegna(); });
    // Il giornalino ha le rubriche e parte da colori suoi, se nessuno li aveva ancora scelti.
    const rubriche = aspetto.querySelector('[data-rubriche]');
    aspetto.querySelectorAll('[name=tema]').forEach((t) => t.addEventListener('change', () => {
        const giornalino = aspetto.querySelector('[name=tema]:checked').value === 'giornalino';
        rubriche.hidden = !giornalino;
        const valori = Object.values(campi).map((c) => c.value).join(' ');
        const [da, a] = giornalino ? [rubriche.dataset.standard, rubriche.dataset.carta] : [rubriche.dataset.carta, rubriche.dataset.standard];
        if (valori === da) { a.split(' ').forEach((c, i) => { campi[['principale', 'testata', 'piede'][i]].value = c; }); disegna(); }
    }));
    aspetto.querySelectorAll('[data-tavolozza]').forEach((b) => b.addEventListener('click', () => {
        b.dataset.tavolozza.split(' ').forEach((c, i) => { campi[['principale', 'testata', 'piede'][i]].value = c; });
        disegna();
    }));
    disegna();
}
