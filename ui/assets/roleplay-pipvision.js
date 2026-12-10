/**
 * PipVision Gallery (templates/roleplay-pipvision.twig): every capture from GET /api/v1/roleplay/pipvision, locked ones (the
 * kept looks of their places) first, filtered in the page by use and text (?show=, ?q=). A card opens the capture; Save
 * sends PATCH /api/v1/edit/pipvision/{id} with the changed values (a native capture's description is never sent), Delete
 * sends DELETE.
 */
SynthUi.page('roleplay-pipvision', ctx => {
    'use strict';
    const {root, h, api, status, signal, url, toast} = ctx;
    const form = root.querySelector('[data-filters]');
    const line = root.querySelector('[data-status]');
    const grid = root.querySelector('[data-grid]');
    const dialog = root.querySelector('[data-dialog]');
    const editForm = root.querySelector('[data-form]');
    const dialogStatus = dialog.querySelector('[data-dialog-status]');
    const image = dialog.querySelector('[data-image]');
    // Pictures are served below the application root (media.php/… or data/pictures/gallery/…), one level above /ui.
    const appBase = String(root.dataset.uiBase ?? '').replace(/\/ui$/, '');
    const SHOWS = {'': () => true, looks: item => item.locked, prompts: item => item.active, unused: item => !item.active};

    const params = new URLSearchParams(window.location.search);
    const state = {show: Object.hasOwn(SHOWS, params.get('show') ?? '') ? params.get('show') ?? '' : '', q: (params.get('q') ?? '').trim().slice(0, 200)};
    form.elements.show.value = state.show;
    form.elements.q.value = state.q;
    let items = [];

    const where = item => [item.worldspace_name, item.location_name].filter(Boolean).join(' / ');
    const subject = item => item.subject_name || (item.subject_type ? item.subject_type[0].toUpperCase() + item.subject_type.slice(1) : 'Scene');
    const render = () => {
        const words = state.q.toLowerCase();
        const shown = items.filter(SHOWS[state.show]).filter(item => !words
            || [item.location_name, item.worldspace_name, item.subject_name, item.description].some(text => String(text ?? '').toLowerCase().includes(words)));
        history.replaceState(null, '', url.ui('/', {section: 'roleplay', tab: 'pipvision', show: state.show, q: state.q}));
        grid.replaceChildren(...shown.map(item => {
            const card = h('button', {type: 'button', class: 'pipvision-card' + (item.locked ? ' is-locked' : ''), 'aria-label': 'Open capture ' + item.id + ': ' + subject(item)},
                item.image ? h('img', {src: appBase + '/' + item.image, alt: '', loading: 'lazy'}) : h('span', {class: 'pipvision-missing', text: 'Picture unavailable'}),
                h('span', {class: 'pipvision-card-body'},
                    h('strong', {text: subject(item)}),
                    h('span', {class: 'synth-muted', text: where(item)}),
                    h('span', {class: 'pipvision-flags'},
                        item.locked ? h('span', {class: 'synth-pill is-ok', text: 'Kept look'}) : '',
                        item.active ? '' : h('span', {class: 'synth-pill', text: 'Not in prompts'}))));
            card.addEventListener('click', () => open(item, card));
            return card;
        }));
        status(line, !items.length ? 'No captures yet. Use the PipVision hotkey in game to capture the scene in front of you.'
            : shown.length ? `${shown.length} of ${items.length} captures.` : 'No captures match these filters.');
    };
    form.addEventListener('input', () => {
        state.show = form.elements.show.value;
        state.q = form.elements.q.value.trim().slice(0, 200);
        render();
    });
    form.addEventListener('submit', event => event.preventDefault());

    let current = null;
    let opener = null;
    const open = (item, from) => {
        current = item;
        opener = from;
        dialog.querySelector('[data-dialog-title]').textContent = subject(item);
        image.hidden = !item.image;
        if (item.image) {
            image.src = appBase + '/' + item.image;
            image.alt = 'PipVision capture of ' + subject(item);
        }
        dialog.querySelector('[data-meta]').textContent = [where(item), item.captured_at, [item.provider, item.model].filter(Boolean).join(' / ')].filter(Boolean).join(' · ');
        editForm.elements.description.value = item.description;
        editForm.elements.description.readOnly = item.native;
        dialog.querySelector('[data-native-note]').hidden = !item.native;
        editForm.elements.locked.checked = item.locked;
        editForm.elements.active.checked = item.active;
        status(dialogStatus, '');
        dialog.showModal();
    };
    const close = () => {
        dialog.close();
        (opener?.isConnected ? opener : root).focus?.();
    };
    dialog.querySelector('[data-close]').addEventListener('click', close);
    editForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!current) return;
        const changes = {};
        if (editForm.elements.locked.checked !== current.locked) changes.locked = editForm.elements.locked.checked;
        if (editForm.elements.active.checked !== current.active) changes.active = editForm.elements.active.checked;
        if (!current.native && editForm.elements.description.value !== current.description) changes.description = editForm.elements.description.value;
        if (!Object.keys(changes).length) {
            close();
            return;
        }
        status(dialogStatus, 'Saving…');
        try {
            await api.json(url.edit('/pipvision/' + current.id), {method: 'PATCH', body: changes, purpose: api.EDIT, signal});
            Object.assign(current, changes);
            close();
            toast('Capture saved.');
            render();
        } catch (error) {
            if (error?.name !== 'AbortError') status(dialogStatus, error.message || 'The capture could not be saved.', 'error');
        }
    });
    dialog.querySelector('[data-delete]').addEventListener('click', async () => {
        if (!current || !window.confirm('Delete this capture across saves? NPCs stop seeing it. This cannot be undone.')) return;
        try {
            await api.json(url.edit('/pipvision/' + current.id), {method: 'DELETE', purpose: api.EDIT, signal});
            items = items.filter(item => item !== current);
            current = null;
            dialog.close();
            toast('Capture deleted.');
            render();
        } catch (error) {
            if (error?.name !== 'AbortError') status(dialogStatus, error.message || 'The capture could not be deleted.', 'error');
        }
    });

    (async () => {
        try {
            items = (await api.json(url.root('/roleplay/pipvision'), {signal})).items ?? [];
            render();
        } catch (error) {
            if (error?.name !== 'AbortError') status(line, error.message || 'Captures could not be read.', 'error');
        }
    })();
});
