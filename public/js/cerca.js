// Ricerca veloce: Ctrl+K apre la finestra, Invio apre il primo risultato.
(() => {
    const finestra = document.getElementById('cerca');
    if (!finestra) return;
    const campo = finestra.querySelector('input');
    const persone = finestra.querySelector('[data-persone]');
    const pagine = [...finestra.querySelectorAll('[data-pagine] li')];
    const niente = finestra.querySelector('[data-niente]');
    const semplice = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    let attesa;
    let turno = 0;
    const conta = () => { niente.hidden = !campo.value.trim() || persone.children.length > 0 || pagine.some((p) => !p.hidden); };
    const cerca = async () => {
        const q = campo.value.trim();
        const mio = ++turno;
        const dati = q.length > 1 && finestra.dataset.cerca
            ? await fetch(`${finestra.dataset.cerca}?${new URLSearchParams({ q })}`, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : [])).catch(() => []) : [];
        if (mio !== turno) return;
        persone.replaceChildren(...dati.map((d) => {
            const li = document.createElement('li');
            const a = Object.assign(document.createElement('a'), { href: d.url, textContent: d.nome });
            a.append(Object.assign(document.createElement('small'), { textContent: d.tipo }));
            li.append(a);
            return li;
        }));
        conta();
    };
    campo.addEventListener('input', () => {
        const q = semplice(campo.value.trim());
        pagine.forEach((p) => { p.hidden = !semplice(p.textContent).includes(q); });
        clearTimeout(attesa);
        attesa = setTimeout(cerca, 200);
    });
    campo.addEventListener('keydown', async (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(attesa);
        await cerca();
        finestra.querySelector('.cerca-esiti li:not([hidden]) a')?.click();
    });
    finestra.addEventListener('shown.bs.modal', () => { campo.focus(); campo.select(); });
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); document.querySelector('[data-bs-target="#cerca"]')?.click(); }
    });
})();
