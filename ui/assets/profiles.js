/**
 * Profiles (templates/profiles.twig): the profile list beside one profile's editor, over the edit API entity `profile`
 * (/api/v1/edit/profile), with the LLM and TTS connectors for the connector choices and the config schema for setting
 * overrides. Every change is a draft until Save All, which sends one PATCH /api/v1/edit/profile/{id} with the changed
 * columns ({purpose: SynthUi.api.EDIT}). Metadata is written whole: the keys this page edits are replaced and every other
 * key the profile stores is kept as read. Switches and backup connectors are stored as the classic page stores them
 * ("1" when on, removed when off; a connector id as text, removed when none).
 *
 * NPC defaults: the profile with default_npc "1" is the one new NPCs start with; default_narrator "1" marks the Narrator's.
 * Neither can be deleted (the server refuses it too). Make NPC default and Make Narrator default move a flag with
 * PUT /api/v1/edit/profile/{id}/default, which unflags the previous default in the same step. Secret values in metadata
 * read as "" and are kept by the server when written back. Leaving or switching profiles with unsaved changes asks first.
 */
SynthUi.page('profiles', ctx => {
    'use strict';
    const {root, h, api, status, toast, signal, url, guard} = ctx;
    const $ = selector => root.querySelector(selector);
    const labels = JSON.parse(root.dataset.labels || '{}');
    const listBox = $('[data-pf-list]');
    const editorBox = $('[data-pf-editor]');
    const sideStatus = $('[data-pf-side-status]');
    const newForm = $('[data-pf-new]');

    // The classic editor's switches (metadata keys), its connector roles and the keys its own controls own.
    const SWITCHES = [
        ['Profiles & memories', [
            ['DYNAMIC_PROFILE_ENABLED', 'Dynamic Profile', 'Let gameplay evolve the profiles of NPCs using this profile.'],
            ['MIDDLE_TERM_MEMORY_ENABLED', 'Middle Term Memory', 'Keep a list of recent events after every 10 memory summaries.'],
        ]],
        ['Diary', [
            ['AUTO_DIARY_ENABLED', 'Auto Diary', 'Nearby NPCs write diary entries when the player sleeps or waits.'],
            ['AUTO_DIARY_WAIT_ENABLED', 'Auto Diary on wait', 'With Auto Diary on, also write entries on wait, not only sleep.'],
            ['LATEST_DIARY_CONTEXT_ENABLED', 'Include latest diary entry', 'Add the NPC’s newest diary entry to every reply prompt.'],
        ]],
        ['LLM', [
            ['LLM_RANDOMIZER_ENABLED', 'LLM Randomizer', 'Rotate among the four response connectors, roughly every 2–3 replies.'],
            ['LLM_FALLBACK_ENABLED', 'LLM Fallback Chain', 'Retry failed, rate-limited or empty replies through the backup connectors in order.'],
        ]],
    ];
    const CONNECTORS = [
        ['Response connectors', 'Live NPC dialogue. The game’s settings wheel picks the slot.', [
            ['llm_primary_id', 'Standard LLM', 'Normal roleplay replies; also native /talk.'],
            ['llm_secondary_id', 'Fast LLM', 'Lower latency for quick reactions.'],
            ['llm_tertiary_id', 'Powerful LLM', 'Deeper or more complex replies.'],
            ['llm_quaternary_id', 'Experimental LLM', 'A wildcard for variety.'],
        ]],
        ['Voice & background', 'Speech, diaries and structured background tasks.', [
            ['tts_connector_id', 'TTS Connector', 'The voice of spoken replies.', 'tts'],
            ['diary_connector_id', 'Diary LLM', 'Writes diary entries.'],
            ['llm_formatter_id', 'Formatter LLM', 'JSON formatting and structured background tasks.'],
        ]],
        ['Backup connectors', 'Tried in order when LLM Fallback Chain is on. Native /talk tries them only while no line of the turn has been sent.', [
            ['llm_fallback_id', 'Backup LLM 1', 'Tried first when the active connector fails.'],
            ['LLM_FALLBACK_2_ID', 'Backup LLM 2', 'Tried if backup 1 also fails.', 'llm', true],
            ['LLM_FALLBACK_3_ID', 'Backup LLM 3', 'Tried last.', 'llm', true],
        ]],
    ];
    // Metadata keys with their own controls on this or the classic page; never offered as setting overrides.
    const RESERVED = new Set([...SWITCHES.flatMap(([, rows]) => rows.map(([key]) => key)), 'LLM_FALLBACK_2_ID', 'LLM_FALLBACK_3_ID',
        'RPG_COMMENTS', 'RPG_COMMENTS_CHANCE', 'DYNAMIC_PROFILE_FIELDS', 'TTSFUNCTION', 'ENFORCE_ACTIONS_PROMPT', 'RECHAT_H', 'RECHAT_P', 'RECHAT_ALLOW_ACTIONS']);

    let profiles = [];
    let llm = [];
    let tts = [];
    let definitions = {};
    let globals = {}; // setting key => current global value, the starting value of a new override
    let current = null; // {profile, read(), saved, dirty()}
    let busy = false;

    const release = guard(() => Boolean(current?.dirty()));
    const isNpcDefaults = profile => String(profile.default_npc ?? '') === '1';
    const isNarratorDefault = profile => String(profile.default_narrator ?? '') === '1';
    const metadataOf = profile => (profile.metadata && typeof profile.metadata === 'object' && !Array.isArray(profile.metadata) ? profile.metadata : {});
    const connectorName = (list, id) => {
        const found = list.find(item => String(item.id) === String(id));
        return found ? (found.label || found.model || '#' + found.id) : '';
    };
    const leaveCurrent = () => !current?.dirty() || window.confirm(`Discard the unsaved changes to “${current.profile.label || 'this profile'}”?`);

    const drawList = () => {
        listBox.removeAttribute('aria-busy');
        listBox.replaceChildren(...profiles.map(profile => {
            const tags = [isNpcDefaults(profile) ? 'NPC defaults' : '', isNarratorDefault(profile) ? 'Narrator default' : '',
                profile.slot ? 'Slot ' + profile.slot : ''].filter(Boolean);
            const meta = [connectorName(llm, profile.llm_primary_id) || 'No Standard LLM', ...tags].join(' · ');
            const button = h('button', {type: 'button', class: 'pf-item' + (current?.profile.id === profile.id ? ' is-current' : '')
                + (current?.profile.id === profile.id && current.dirty() ? ' is-dirty' : ''), 'aria-current': current?.profile.id === profile.id ? 'true' : null},
                h('span', {class: 'pf-item-name', text: profile.label || 'Profile #' + profile.id}),
                isNpcDefaults(profile) ? h('span', {class: 'synth-pill is-ok', text: 'NPC defaults'}) : '',
                h('span', {class: 'pf-item-meta', text: meta}));
            button.addEventListener('click', () => { if (current?.profile.id !== profile.id && leaveCurrent()) open(profile.id); });
            return h('li', {}, button);
        }));
    };

    const connectorSelect = (id, kind, value) => {
        const list = kind === 'tts' ? tts : llm;
        const select = h('select', {id}, h('option', {value: '', text: '— None —'}),
            ...list.map(item => h('option', {value: String(item.id), text: item.label || item.model || (kind === 'tts' ? 'TTS #' : 'LLM #') + item.id})));
        const text = value === null || value === undefined ? '' : String(value);
        if (text && ![...select.options].some(option => option.value === text)) select.append(h('option', {value: text, text: `#${text} (missing)`}));
        select.value = text;
        return select;
    };

    // A setting override's control by its declared type. read() returns the value to store, or undefined when unset.
    const overrideControl = (definition, value, id) => {
        const type = String(definition.type || 'string');
        if (type === 'boolean') {
            const box = h('input', {type: 'checkbox', id});
            box.checked = value === true || value === 'true' || value === 1 || value === '1';
            return {node: h('label', {class: 'pf-check'}, box, h('span', {text: 'On'})), read: () => box.checked};
        }
        const options = Array.isArray(definition.options) ? definition.options.map(String) : null;
        if (options || type.startsWith('foreign:')) {
            const select = type.startsWith('foreign:') ? connectorSelect(id, 'llm', value) : h('select', {id}, ...options.map(option => h('option', {value: option, text: option})));
            if (!type.startsWith('foreign:')) select.value = value === null || value === undefined ? options[0] : String(value);
            return {node: select, read: () => (type.startsWith('foreign:') ? Number(select.value || 0) : select.value)};
        }
        if (type === 'integer' || type === 'number') {
            const input = h('input', {type: 'number', id, step: type === 'integer' ? '1' : 'any', value: value ?? ''});
            // An empty number is '': Save All refuses it, so an override is never dropped without Clear.
            return {node: input, read: () => (input.value.trim() === '' ? '' : Number(input.value))};
        }
        const input = type === 'longstring' ? h('textarea', {id, rows: 4}) : h('input', {type: 'text', id});
        input.value = value === null || value === undefined ? '' : String(value);
        return {node: input, read: () => input.value};
    };

    const open = id => {
        const profile = profiles.find(item => item.id === id);
        if (!profile) { current = null; editorBox.replaceChildren(h('p', {class: 'synth-muted', text: 'Choose a profile.'})); drawList(); return; }
        const metadata = metadataOf(profile);
        const fields = {}; // column => () => value
        const metaFields = {}; // metadata key => () => value or undefined (removed)

        const npcDefaults = isNpcDefaults(profile);
        const protectedProfile = npcDefaults || isNarratorDefault(profile);
        const saveAll = h('button', {type: 'button', class: 'btn-save', text: 'Save All', disabled: true});
        const remove = h('button', {type: 'button', class: 'danger', text: 'Delete', disabled: protectedProfile || profiles.length <= 1,
            title: protectedProfile ? 'A default profile cannot be deleted. Make another profile the default first.' : ''});
        const line = h('p', {class: 'synth-status', role: 'status'});
        const makeDefault = (role, text) => {
            const button = h('button', {type: 'button', class: 'btn-sm', text});
            button.addEventListener('click', async () => {
                if (busy) return;
                if (current?.dirty()) { status(line, 'Save All or undo your changes first.', 'error'); return; }
                const column = role === 'npc' ? 'default_npc' : 'default_narrator';
                busy = true;
                status(line, 'Saving…');
                try {
                    const answer = await api.json(url.edit('/profile/' + id + '/default'), {method: 'PUT', body: {role}, purpose: api.EDIT, signal});
                    profiles = profiles.map(item => (item.id === id ? answer.item : {...item, [column]: String(item[column] ?? '') === '1' ? '0' : item[column]}));
                    busy = false;
                    current = null;
                    open(id);
                    toast(role === 'npc' ? 'New NPCs now start with this profile.' : 'The Narrator now uses this profile by default.');
                } catch (error) {
                    if (error?.name === 'AbortError') return;
                    busy = false;
                    status(line, error.unknown ? 'The server did not confirm the change. Reload to see whether it was saved.' : error.message, 'error');
                }
            });
            return button;
        };

        const label = h('input', {type: 'text', id: 'pf-label', maxlength: 200, value: profile.label ?? ''});
        fields.label = () => label.value.trim();
        const taken = new Map(profiles.filter(item => item.id !== id && item.slot).map(item => [Number(item.slot), item.label || '#' + item.id]));
        const slot = h('select', {id: 'pf-slot'}, h('option', {value: '', text: '—'}),
            ...[1, 2, 3, 4].map(n => h('option', {value: String(n), disabled: taken.has(n), text: taken.has(n) ? `${n} (${taken.get(n)})` : String(n)})));
        slot.value = profile.slot ? String(profile.slot) : '';
        fields.slot = () => (slot.value === '' ? null : Number(slot.value));
        const prompt = h('textarea', {id: 'pf-prompt', rows: 5});
        prompt.value = profile.prompt ?? '';
        fields.prompt = () => (prompt.value.trim() === '' ? null : prompt.value);

        const core = h('section', {class: 'pf-section'}, h('h3', {text: 'Profile'}),
            h('div', {class: 'pf-grid'},
                h('div', {}, h('label', {for: 'pf-label', text: 'Name'}), label, h('p', {class: 'st-help', text: 'Shown when you assign the profile.'})),
                h('div', {}, h('label', {for: 'pf-slot', text: 'Settings wheel slot'}), slot, h('p', {class: 'st-help', text: 'Assigns this profile in game from the settings wheel.'}))),
            h('label', {for: 'pf-prompt', text: 'Profile prompt'}), prompt,
            h('p', {class: 'st-help', text: 'Optional instructions added to every request of the NPCs using this profile.'}));

        const switches = h('section', {class: 'pf-section'}, h('h3', {text: 'Switches'}),
            ...SWITCHES.map(([title, rows]) => h('fieldset', {}, h('legend', {text: title}), h('div', {class: 'pf-grid'}, ...rows.map(([key, name, help]) => {
                const box = h('input', {type: 'checkbox', id: 'pf-meta-' + key});
                box.checked = ![undefined, null, '', false, 0, '0'].includes(metadata[key]);
                metaFields[key] = () => (box.checked ? '1' : undefined);
                return h('label', {class: 'pf-check', for: box.id}, box, h('span', {text: name}), h('span', {class: 'st-help', text: help}));
            })))));

        const connectors = h('section', {class: 'pf-section'}, h('h3', {text: 'Connectors'}),
            ...CONNECTORS.map(([title, note, rows]) => h('fieldset', {}, h('legend', {text: title}), h('p', {class: 'st-help', text: note}),
                h('div', {class: 'pf-grid'}, ...rows.map(([key, name, help, kind = 'llm', inMetadata = false]) => {
                    const select = connectorSelect('pf-connector-' + key, kind, inMetadata ? metadata[key] : profile[key]);
                    if (inMetadata) metaFields[key] = () => (select.value === '' ? undefined : select.value);
                    else fields[key] = () => (select.value === '' ? null : Number(select.value));
                    return h('div', {}, h('label', {for: select.id, text: name}), select, h('p', {class: 'st-help', text: help}));
                })))));

        // Setting overrides: the declared general settings this profile replaces (Global → Profile → NPC).
        const overridable = Object.values(definitions).filter(definition => !definition.global_only && !definition.readonly && !RESERVED.has(definition.key));
        const overrideList = h('div', {});
        const overrideRows = new Map(); // key => {read, node}
        const addOverride = (key, value) => {
            const definition = definitions[key];
            const id = 'pf-override-' + key.replace(/[^A-Za-z0-9_-]/g, '-');
            const ignored = definition.global_only;
            const control = overrideControl(definition, value, id);
            const clear = h('button', {type: 'button', class: 'btn-sm', text: 'Clear'});
            const node = h('div', {class: 'pf-override'},
                h('div', {}, h('label', {for: id, text: labels[key] || key}), control.node),
                clear,
                h('p', {class: 'st-help', text: ignored ? 'Global only: this stored override is not applied. Clear it.'
                    : (definition.description || '').replace(/<[^>]*>/g, ' ')}));
            clear.addEventListener('click', () => { overrideRows.delete(key); node.remove(); drawPicker(); changed(); });
            overrideRows.set(key, {read: control.read, node});
            overrideList.append(node);
        };
        const picker = h('select', {'aria-label': 'Setting to override'});
        const drawPicker = () => {
            picker.replaceChildren(h('option', {value: '', text: 'Add an override…'}),
                ...overridable.filter(definition => !overrideRows.has(definition.key))
                    .sort((a, b) => (labels[a.key] || a.key).localeCompare(labels[b.key] || b.key))
                    .map(definition => h('option', {value: definition.key, text: labels[definition.key] || definition.key})));
        };
        // Only declared settings are listed (the schema leaves out secrets); every other stored key is kept as read.
        for (const [key, value] of Object.entries(metadata)) {
            if (!RESERVED.has(key) && definitions[key]) addOverride(key, value);
        }
        drawPicker();
        picker.addEventListener('change', () => {
            const key = picker.value;
            if (!key) return;
            addOverride(key, globals[key] ?? definitions[key].default ?? null);
            drawPicker();
            changed();
            overrideRows.get(key)?.node.querySelector('input, select, textarea')?.focus();
        });
        const overrides = h('section', {class: 'pf-section'}, h('h3', {text: 'Setting overrides'}),
            h('p', {class: 'st-help', text: 'Global → Profile → NPC. An override here replaces the global value for NPCs using this profile, unless the NPC sets its own. Clear inherits the global value again.'}),
            overrideList, h('div', {class: 'pf-add'}, picker));

        const read = () => {
            const columns = Object.fromEntries(Object.entries(fields).map(([key, get]) => [key, get()]));
            const meta = {...metadata};
            for (const [key, get] of Object.entries(metaFields)) { const value = get(); if (value === undefined) delete meta[key]; else meta[key] = value; }
            for (const key of Object.keys(meta)) if (!RESERVED.has(key) && definitions[key] && !overrideRows.has(key)) delete meta[key];
            for (const [key, row] of overrideRows) { const value = row.read(); if (value === undefined) delete meta[key]; else meta[key] = value; }
            return {...columns, metadata: meta};
        };
        const saved = read();
        const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
        const changes = () => {
            const now = read();
            return Object.fromEntries(Object.keys(now).filter(key => !same(now[key], saved[key])).map(key => [key, now[key]]));
        };
        current = {profile, dirty: () => Object.keys(changes()).length > 0};
        const changed = () => {
            saveAll.disabled = busy || !current.dirty();
            listBox.querySelector('.pf-item.is-current')?.classList.toggle('is-dirty', current.dirty());
        };

        const head = h('div', {class: 'pf-editor-head'}, h('h2', {text: profile.label || 'Profile #' + profile.id}),
            npcDefaults ? h('span', {class: 'synth-pill is-ok', text: 'NPC defaults'}) : '',
            isNarratorDefault(profile) ? h('span', {class: 'synth-pill', text: 'Narrator default'}) : '',
            npcDefaults ? '' : makeDefault('npc', 'Make NPC default'),
            isNarratorDefault(profile) ? '' : makeDefault('narrator', 'Make Narrator default'), remove, saveAll);
        const note = npcDefaults
            ? h('p', {class: 'synth-callout is-warning', text: 'NPC defaults: newly registered NPCs start with this profile. It cannot be deleted; make another profile the NPC default to move it.'})
            : '';
        editorBox.replaceChildren(head, note, line, core, switches, connectors, overrides);
        editorBox.oninput = changed;
        editorBox.onchange = changed;
        drawList();

        saveAll.addEventListener('click', async () => {
            const body = changes();
            if (busy || !Object.keys(body).length) return;
            if (body.label === '') { status(line, 'A profile needs a name.', 'error'); label.focus(); return; }
            const empty = [...overrideRows].find(([key, row]) => row.read() === '' && ['integer', 'number'].includes(definitions[key]?.type));
            if (empty) {
                status(line, `Enter a value for “${labels[empty[0]] || empty[0]}”, or Clear that override.`, 'error');
                empty[1].node.querySelector('input')?.focus();
                return;
            }
            busy = true;
            changed();
            status(line, 'Saving…');
            try {
                if ('slot' in body && body.slot !== null) {
                    // The slot must still be free: another tab may have taken it since the list was read.
                    const check = await api.json(url.edit('/profile') + '?limit=10&filter[slot]=' + body.slot, {signal});
                    if ((check.items || []).some(item => item.id !== id)) throw Object.assign(new Error(`Slot ${body.slot} is already assigned to another profile.`), {unknown: false});
                }
                const answer = await api.json(url.edit('/profile/' + id), {method: 'PATCH', body, purpose: api.EDIT, signal});
                profiles = profiles.map(item => (item.id === id ? answer.item : item));
                busy = false;
                current = null;
                open(id);
                toast('Profile saved. NPCs using it pick up the change from their next request.');
            } catch (error) {
                if (error?.name === 'AbortError') return;
                busy = false;
                changed();
                status(line, error.unknown ? 'The server did not confirm the change. Reload to see whether it was saved.' : error.message, 'error');
            }
        });
        remove.addEventListener('click', async () => {
            if (busy || protectedProfile || !window.confirm(`Delete the profile “${profile.label || '#' + id}”? Reassign its NPCs to another profile first.`)) return;
            busy = true;
            try {
                await api.json(url.edit('/profile/' + id), {method: 'DELETE', purpose: api.EDIT, signal});
                profiles = profiles.filter(item => item.id !== id);
                busy = false;
                current = null;
                open((profiles.find(isNpcDefaults) || profiles[0])?.id);
                toast('Profile deleted.');
            } catch (error) {
                if (error?.name === 'AbortError') return;
                busy = false;
                status(line, error.unknown ? 'The server did not confirm the delete. Reload to see whether it happened.' : error.message, 'error');
            }
        });
    };

    newForm.addEventListener('submit', async event => {
        event.preventDefault();
        const input = newForm.querySelector('input');
        const name = input.value.trim();
        if (!name || busy || !leaveCurrent()) return;
        busy = true;
        status(sideStatus, 'Creating…');
        try {
            const answer = await api.json(url.edit('/profile'), {method: 'POST', body: {label: name}, purpose: api.EDIT, signal});
            profiles = [...profiles, answer.item];
            input.value = '';
            status(sideStatus, '');
            busy = false;
            current = null;
            open(answer.item.id);
            toast('Profile created. Choose its connectors, then Save All.');
        } catch (error) {
            if (error?.name === 'AbortError') return;
            busy = false;
            status(sideStatus, error.message || 'The profile could not be created.', 'error');
        }
    });

    (async () => {
        let lists;
        try {
            lists = await Promise.all([
                api.json(url.edit('/profile') + '?limit=500&order=id', {signal}),
                api.json(url.edit('/llm-connector') + '?limit=500&order=id', {signal}),
                api.json(url.edit('/tts-connector') + '?limit=500&order=id', {signal}),
                api.json(url.edit('/config/_schema'), {signal}),
                api.json(url.edit('/config'), {signal}),
            ]);
        } catch (error) {
            if (error?.name === 'AbortError') return;
            listBox.removeAttribute('aria-busy');
            editorBox.replaceChildren(h('p', {class: 'error', role: 'alert', text: error.message || 'The profiles could not be read.'}));
            return;
        }
        [profiles, llm, tts] = lists.slice(0, 3).map(list => (Array.isArray(list.items) ? list.items : []));
        definitions = Object.fromEntries((lists[3].entity?.settings || []).map(definition => [definition.key, definition]));
        globals = Object.fromEntries((lists[4].items || []).map(item => [item.key, item.value]));
        const wanted = Number(new URLSearchParams(window.location.search).get('profile'));
        open((profiles.find(item => item.id === wanted) || profiles.find(isNpcDefaults) || profiles[0])?.id);
    })();

    return release;
});
