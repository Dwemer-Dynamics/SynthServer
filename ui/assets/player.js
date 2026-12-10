/**
 * Player (templates/player.twig): GET /api/v1/player/summary fills the background form, the newest player diary
 * entries, the reported quests and the newest reads. Save sends only the changed background fields with
 * PATCH /api/v1/player/background ({purpose: SynthUi.api.EDIT}); leaving with unsaved changes asks first.
 */
SynthUi.page('player', ctx => {
    'use strict';
    const {root, h, api, status, signal, url, guard, toast} = ctx;
    const $ = selector => root.querySelector(selector);
    const form = $('[data-background]');
    const save = $('[data-save]');
    const fields = [...form.querySelectorAll('[data-field]')].filter(node => !node.readOnly);
    const valueOf = node => (node.type === 'checkbox' ? node.checked : node.value);
    let saved = {};

    const changes = () => Object.fromEntries(fields.filter(node => valueOf(node) !== saved[node.dataset.field])
        .map(node => [node.dataset.field, valueOf(node)]));
    const dirty = () => Object.keys(changes()).length > 0;
    const refreshSave = () => { save.disabled = !dirty(); };
    form.addEventListener('input', refreshSave);
    form.addEventListener('change', refreshSave);
    const release = guard(dirty);

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const body = changes();
        if (!Object.keys(body).length) return;
        const line = $('[data-save-status]');
        save.disabled = true;
        status(line, 'Saving…');
        try {
            await api.json(url.root('/player/background'), {method: 'PATCH', body, purpose: api.EDIT, signal});
            saved = {...saved, ...body};
            status(line, 'Saved.');
            toast('Player background saved.');
        } catch (error) {
            if (error?.name === 'AbortError') return;
            status(line, error.message || 'The player background could not be saved.', 'error');
        }
        refreshSave();
    });

    const when = value => { const d = new Date(String(value ?? '')); return Number.isNaN(d.getTime()) ? '' : d.toLocaleString(); };
    const localTime = seconds => (Number(seconds) > 0 ? new Date(Number(seconds) * 1000).toLocaleString() : '');
    const empty = text => h('p', {class: 'synth-muted', text});

    (async () => {
        const line = $('[data-status]');
        let data;
        try {
            data = await api.json(url.root('/player/summary'), {signal});
        } catch (error) {
            if (error?.name !== 'AbortError') status(line, error.message || 'The player could not be read.', 'error');
            return;
        }
        status(line, '');
        line.hidden = true;

        const player = data.player ?? {};
        form.querySelector('[data-field="name"]').value = player.name || 'Not reported yet';
        for (const node of fields) {
            const value = player[node.dataset.field];
            if (node.type === 'checkbox') node.checked = value === true; else node.value = typeof value === 'string' ? value : '';
            saved[node.dataset.field] = valueOf(node);
        }
        form.hidden = false;
        refreshSave();

        const diary = Array.isArray(data.diary) ? data.diary : [];
        $('[data-diary]').replaceChildren(diary.length ? h('ul', {class: 'pl-diary'}, ...diary.map(entry => h('li', {},
            h('details', {},
                h('summary', {}, h('strong', {text: entry.topic}), h('span', {class: 'synth-muted', text: ' · ' + [when(entry.written_at), entry.location].filter(Boolean).join(' · ')})),
                h('p', {class: 'pl-entry-text', text: entry.content})))))
            : empty(player.diary_enabled ? 'No diary entries written yet.' : 'The player diary is off. Turn it on under Background.'));

        const quests = Array.isArray(data.quests) ? data.quests : [];
        $('[data-quests]').replaceChildren(quests.length ? h('ul', {class: 'hd-quests'}, ...quests.map(q => h('li', {},
            h('p', {class: 'hd-quest-name'}, h('span', {text: q.name || 'Unnamed quest'}), q.status === 'selected' ? h('span', {class: 'synth-pill is-ok', text: 'Tracked'}) : '',
                q.id ? h('span', {class: 'synth-mono synth-muted', text: q.id}) : ''),
            h('p', {class: 'synth-muted', text: q.objective || 'No current objective reported.'}))))
            : empty('No quests reported yet. They appear once the game sends the quest log.'));

        const readables = Array.isArray(data.readables) ? data.readables : [];
        $('[data-readables]').replaceChildren(readables.length ? h('ul', {class: 'pl-readables'}, ...readables.map(item => {
            const text = String(item.text ?? '');
            const title = text.length > 140 ? text.slice(0, 139) + '…' : text;
            return h('li', {}, h('details', {},
                h('summary', {}, h('span', {text: title}), h('span', {class: 'synth-muted', text: ' · ' + [item.location, localTime(item.localts)].filter(Boolean).join(' · ')})),
                h('p', {class: 'pl-entry-text', text})));
        })) : empty('Nothing read yet. Notes, terminal entries, magazines and holotapes appear here after the player reads them.'));
    })();

    return release;
});
