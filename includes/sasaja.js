// Bendras sąsajos elgesys visiems puslapiams.
//
// Popup langai (<dialog>):
//   data-atidaryti="id"       – mygtukas atidaro dialogą su tokiu id
//   data-uzdaryti             – mygtukas dialogo viduje jį uždaro
//   data-atidaryti-iskart     – dialogas atidaromas užsikrovus puslapiui (pvz. formos klaidos)
//   #id adrese                – po redirect atidaromas tas dialogas (pvz. #u12)
//
// Kiekio laukas (kiekioLaukas() PHP):
//   [data-kiekis] su [data-zingsnis="-1|1"] mygtukais keičia vidinio <input> reikšmę min–max ribose
document.addEventListener('click', e => {
    const atidaryti = e.target.closest('[data-atidaryti]');
    if (atidaryti) document.getElementById(atidaryti.dataset.atidaryti)?.showModal();

    const uzdaryti = e.target.closest('[data-uzdaryti]');
    if (uzdaryti) uzdaryti.closest('dialog')?.close();

    // Paspaudus ant tamsaus fono už lango
    if (e.target.tagName === 'DIALOG') e.target.close();

    const zingsnis = e.target.closest('[data-zingsnis]');
    const kiekis = zingsnis?.closest('[data-kiekis]')?.querySelector('input');
    if (kiekis) {
        const n = (parseInt(kiekis.value, 10) || 0) + parseInt(zingsnis.dataset.zingsnis, 10);
        kiekis.value = Math.max(+kiekis.min, Math.min(+kiekis.max, n));
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelector('dialog[data-atidaryti-iskart]')?.showModal();

    if (location.hash.length > 1) {
        const el = document.getElementById(decodeURIComponent(location.hash.slice(1)));
        if (el && el.tagName === 'DIALOG' && !el.open) el.showModal();
    }
});

// Išskleidžiamas sąrašas su paieška (ieskomasPasirinkimas() PHP):
//   <div data-ieskomas [data-pateikti]> <input hidden> <input combobox> <ul listbox> <li data-reiksme>…
(() => {
    const be = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();   // „ė“ → „e“

    function init(box) {
        const hidden = box.querySelector('input[type=hidden]');
        const input  = box.querySelector('[role=combobox]');
        const list   = box.querySelector('[role=listbox]');
        const nera   = list.querySelector('[data-nera]');
        const opts   = [...list.querySelectorAll('[role=option]')];
        let aktyvi = -1;

        const matomos = () => opts.filter(o => !o.hidden);
        const tekstas = v => (opts.find(o => o.dataset.reiksme === v) || {}).textContent || '';

        function rodyti(rodyt) {
            list.classList.toggle('hidden', !rodyt);
            input.setAttribute('aria-expanded', rodyt);
        }
        function filtruoti(q) {
            const f = be(q.trim());
            opts.forEach(o => { o.hidden = f !== '' && !be(o.textContent).includes(f); });
            nera.classList.toggle('hidden', matomos().length > 0);
            pazymeti(matomos().length ? 0 : -1);
        }
        function pazymeti(i) {
            const m = matomos();
            opts.forEach(o => o.classList.remove('bg-primary-50'));
            aktyvi = Math.max(-1, Math.min(i, m.length - 1));
            if (aktyvi >= 0) { m[aktyvi].classList.add('bg-primary-50'); m[aktyvi].scrollIntoView({ block: 'nearest' }); }
        }
        function pasirinkti(o) {
            const keitesi = hidden.value !== o.dataset.reiksme;
            hidden.value = o.dataset.reiksme;
            input.value = o.dataset.reiksme === '' ? '' : o.textContent;
            opts.forEach(x => x.setAttribute('aria-selected', x === o));
            rodyti(false);
            if (keitesi && box.hasAttribute('data-pateikti')) box.closest('form')?.submit();
        }
        // Įvestas tekstas nesutampa su parinktimi – grąžinam buvusią reikšmę
        function atstatyti() {
            if (input.value.trim() === '') { if (hidden.value !== '') pasirinkti(opts.find(o => o.dataset.reiksme === '') || opts[0]); }
            else input.value = tekstas(hidden.value);
            rodyti(false);
        }

        input.addEventListener('focus', () => { input.select(); filtruoti(''); rodyti(true); });
        input.addEventListener('input', () => { filtruoti(input.value); rodyti(true); });
        input.addEventListener('keydown', e => {
            const atvira = !list.classList.contains('hidden');
            if (e.key === 'ArrowDown') { e.preventDefault(); if (!atvira) { filtruoti(''); rodyti(true); } else pazymeti(aktyvi + 1); }
            else if (e.key === 'ArrowUp' && atvira) { e.preventDefault(); pazymeti(aktyvi - 1); }
            else if (e.key === 'Enter' && atvira) { e.preventDefault(); const o = matomos()[aktyvi]; o ? pasirinkti(o) : atstatyti(); }
            else if (e.key === 'Escape' && atvira) { e.preventDefault(); atstatyti(); }
            else if (e.key === 'Tab') atstatyti();
        });
        // mousedown, kad input nespėtų prarasti fokuso prieš pasirenkant
        list.addEventListener('mousedown', e => {
            const o = e.target.closest('[role=option]');
            e.preventDefault();
            if (o) pasirinkti(o);
        });
        document.addEventListener('mousedown', e => { if (!box.contains(e.target) && !list.classList.contains('hidden')) atstatyti(); });
    }

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-ieskomas]').forEach(init));
})();
