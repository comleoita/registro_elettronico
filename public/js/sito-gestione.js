// Gestione del sito: ordine di riquadri, elementi e voci di menu, con il trascinamento o con Su e Giù.
document.querySelectorAll('[data-ordina]').forEach((lista) => {
    const token = document.querySelector('input[name=_token]').value;
    const righe = () => [...lista.children].filter((li) => li.dataset.id);
    let prima = righe();
    const salva = async () => {
        const dati = new FormData();
        righe().forEach((li) => dati.append('ids[]', li.dataset.id));
        const r = await fetch(lista.dataset.ordina, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' }, body: dati }).catch(() => null);
        if (r?.ok) { prima = righe(); return; }
        prima.forEach((li) => lista.append(li));
        window.avvisa('Non è stato possibile salvare il nuovo ordine. Ricarica la pagina e riprova.');
    };
    lista.addEventListener('click', (e) => {
        const b = e.target.closest('[data-sposta]');
        const li = b?.closest('li');
        if (!b || li.parentElement !== lista) return;
        const altra = b.dataset.sposta === '1' ? li.nextElementSibling : li.previousElementSibling;
        if (!altra) return;
        b.dataset.sposta === '1' ? altra.after(li) : altra.before(li);
        b.focus();
        salva();
    });
    // Si trascina solo dalla maniglia, così testo e pulsanti restano utilizzabili.
    lista.addEventListener('pointerdown', (e) => {
        const li = e.target.closest('li');
        if (li?.parentElement === lista) li.draggable = Boolean(e.target.closest('.maniglia'));
    });
    let mossa = null;
    lista.addEventListener('dragstart', (e) => { if (e.target.parentElement === lista) { mossa = e.target; mossa.classList.add('in-moto'); e.dataTransfer.effectAllowed = 'move'; } });
    lista.addEventListener('dragover', (e) => {
        if (!mossa) return;
        e.preventDefault();
        const su = righe().find((li) => li !== mossa && li.contains(e.target));
        if (!su) return;
        const r = su.getBoundingClientRect();
        e.clientY > r.top + r.height / 2 ? su.after(mossa) : su.before(mossa);
    });
    lista.addEventListener('dragend', () => { if (mossa) { mossa.classList.remove('in-moto'); mossa.draggable = false; mossa = null; salva(); } });
});
