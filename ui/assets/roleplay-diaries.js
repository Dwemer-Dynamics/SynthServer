/**
 * SYNTH Diaries (templates/roleplay-diaries.twig): a shelf of every NPC with diary entries (GET /api/v1/roleplay/diaries)
 * and the open NPC's book (GET …/diaries?npc=Name), one entry per page, oldest first. The open NPC and page live in the
 * address (?npc=, &entry=); the old diary_book.php link's ?person= opens the same book. Read-only.
 */
SynthUi.page('roleplay-diaries', ctx => {
    'use strict';
    const {root, h, api, status, signal, url} = ctx;
    const line = root.querySelector('[data-status]');
    const layout = root.querySelector('[data-layout]');
    const shelf = root.querySelector('[data-shelf]');
    const title = root.querySelector('[data-book-title]');
    const bookStatus = root.querySelector('[data-book-status]');
    const page = root.querySelector('[data-page]');
    const index = root.querySelector('[data-index]');
    const previous = root.querySelector('[data-previous]');
    const next = root.querySelector('[data-next]');
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const params = new URLSearchParams(window.location.search);

    let authors = [];
    let book = null;
    let at = 0;
    let reading = 0;
    // A Fallout "YYYY-MM-DD HH:MM" as "23 October 2287, 14:05"; entries without a game time show their real date.
    const dateOf = entry => {
        const m = /^(\d{1,4})-(\d{2})-(\d{2}) (\d{2}:\d{2})$/.exec(String(entry.date ?? ''));
        if (m) return `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} ${Number(m[1])}, ${m[4]}`;
        return Number(entry.localts) > 0 ? new Date(Number(entry.localts) * 1000).toISOString().slice(0, 10) + ' (real time)' : '';
    };
    const remember = () => history.replaceState(null, '', url.ui('/', {section: 'roleplay', tab: 'diaries', npc: book?.npc ?? '', entry: book ? at + 1 : ''}));

    const show = position => {
        if (!book?.entries.length) return;
        at = Math.max(0, Math.min(position, book.entries.length - 1));
        const entry = book.entries[at];
        root.querySelector('[data-date]').textContent = [dateOf(entry), entry.location].filter(Boolean).join(' · ');
        root.querySelector('[data-topic]').textContent = entry.topic || '';
        root.querySelector('[data-text]').replaceChildren(...String(entry.text ?? '').split(/\n{2,}/).map(part => h('p', {text: part})));
        root.querySelector('[data-position]').textContent = `Entry ${at + 1} of ${book.entries.length}`;
        index.value = String(at);
        previous.disabled = at === 0;
        next.disabled = at === book.entries.length - 1;
        page.hidden = false;
        remember();
    };
    previous.addEventListener('click', () => show(at - 1));
    next.addEventListener('click', () => show(at + 1));
    index.addEventListener('change', () => show(Number(index.value)));
    root.addEventListener('keydown', event => {
        if (event.target.closest('input, select, textarea') || !book) return;
        if (event.key === 'ArrowLeft') show(at - 1);
        if (event.key === 'ArrowRight') show(at + 1);
    });
    root.querySelector('[data-print]').addEventListener('click', () => window.print());

    const drawShelf = () => shelf.replaceChildren(...authors.map(author => {
        const button = h('button', {type: 'button', class: 'diary-spine', 'aria-current': book?.npc === author.name ? 'true' : null},
            h('span', {text: author.name}), h('small', {text: author.entries + (author.entries === 1 ? ' entry' : ' entries')}));
        button.addEventListener('click', () => open(author.name, null, true));
        return h('li', {}, button);
    }));

    const open = async (npc, entry, focus = false) => {
        const sequence = ++reading;
        book = {npc, entries: []};
        drawShelf();
        title.textContent = 'The diary of ' + npc;
        page.hidden = true;
        index.replaceChildren();
        status(bookStatus, 'Opening the diary…');
        try {
            const data = await api.json(url.root('/roleplay/diaries?' + new URLSearchParams({npc})), {signal});
            if (sequence !== reading) return;
            book = {npc: data.npc ?? npc, entries: Array.isArray(data.entries) ? data.entries : []};
            index.replaceChildren(...book.entries.map((item, n) => h('option', {value: String(n), text: `${n + 1}. ${dateOf(item)}${item.topic ? ' · ' + item.topic : ''}`})));
            status(bookStatus, !book.entries.length ? npc + ' has not written anything yet.'
                : data.truncated ? 'Only the newest ' + book.entries.length + ' entries are shown.' : '');
            show(Number.isInteger(entry) ? entry : book.entries.length - 1);
            if (focus) title.focus();
        } catch (error) {
            if (error?.name !== 'AbortError' && sequence === reading) status(bookStatus, error.message || 'The diary could not be read.', 'error');
        }
    };

    (async () => {
        try {
            authors = ((await api.json(url.root('/roleplay/diaries'), {signal})).authors ?? []).filter(item => typeof item?.name === 'string' && item.name);
        } catch (error) {
            if (error?.name !== 'AbortError') status(line, error.message || 'Diaries could not be read.', 'error');
            return;
        }
        if (!authors.length) {
            status(line, 'No diaries yet. NPCs write them as you travel the Commonwealth together, when diaries are on for them.');
            return;
        }
        status(line, '');
        line.hidden = true;
        layout.hidden = false;
        const asked = (params.get('npc') ?? params.get('person') ?? '').trim();
        const known = authors.find(author => author.name.toLowerCase() === asked.toLowerCase());
        const entry = /^[1-9][0-9]{0,5}$/.test(params.get('entry') ?? '') ? Number(params.get('entry')) - 1 : null;
        open(known ? known.name : authors[0].name, known ? entry : null);
    })();
    return () => { reading++; };
});
