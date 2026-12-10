/**
 * TTS Studio (templates/tts-studio.twig), chevo's tts-studio.js and tts-studio-providers.js in SYNTH form. The open tab
 * is data-studio-tab:
 *   samples    the Voice Library from POST /voice/samples.php (metadata only), the chosen voice's facts, Play sample
 *              (POST /tts/voice-sample-audio), Audition, and the NPC voice preview (POST /voice/preview.php with npc_id);
 *   <provider> the saved connectors whose driver is data-driver (GET /edit/tts-connector) and Audition through them;
 *   fallbacks  each TTS connector's fallback_male and fallback_female metadata, saved with PATCH /edit/tts-connector/{id}.
 * Reading the page contacts no provider. Play sample reads the stored file; Audition and Preview are one provider call
 * each (POST /voice/preview.php), only when pressed, one at a time. The voice routes take the session token data-csrf.
 */
SynthUi.page('tts-studio', ctx => {
    'use strict';
    const {root, h, api, status, toast, signal, url, guard, data} = ctx;
    const tab = data.studioTab;
    const statusLine = root.querySelector('[data-status]');
    const player = root.querySelector('[data-player]');
    const audio = root.querySelector('[data-audio]');
    const nowPlaying = root.querySelector('[data-now-playing]');
    const DEFAULT_LINE = 'Patrolling the Commonwealth almost makes you wish for a Nuclear Winter.';
    const VOICE_ID = /^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/;
    let objectUrl = '';
    let speaking = false;
    let samples = [];

    const quiet = error => error?.name === 'AbortError';
    const sizeText = bytes => (bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MiB' : Math.max(1, Math.round(bytes / 1024)) + ' KiB');

    // Posts JSON to a voice route and plays the WAV it answers. Errors keep the route's fixed text.
    const playFrom = async (path, body, label, button) => {
        if (speaking) return;
        speaking = true;
        if (button) button.disabled = true;
        status(statusLine, label + '…');
        try {
            const response = await fetch(url.root(path), {
                method: 'POST', cache: 'no-store', credentials: 'same-origin', signal,
                headers: {'Content-Type': 'application/json', Accept: 'audio/wav, application/json'},
                body: JSON.stringify({...body, csrf_token: data.csrf}),
            });
            if (!response.ok) {
                const answer = await response.json().catch(() => ({}));
                throw new Error(typeof answer.error === 'string' ? answer.error : 'The server answered HTTP ' + response.status + '.');
            }
            const fallback = response.headers.get('X-Voice-Fallback') === '1';
            const blob = await response.blob();
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = URL.createObjectURL(blob);
            audio.src = objectUrl;
            player.hidden = false;
            nowPlaying.textContent = label + (fallback ? ' (no saved voice, so the connector\'s fallback voice spoke)' : '');
            status(statusLine, '');
            audio.play().catch(() => status(statusLine, 'Press play to listen.'));
        } catch (error) {
            if (!quiet(error)) status(statusLine, error.message === 'Failed to fetch' ? 'The server could not be reached.' : error.message, 'error');
        } finally {
            speaking = false;
            if (button) button.disabled = false;
        }
    };

    const loadSamples = async () => {
        const answer = await api.json(url.root('/voice/samples.php'), {method: 'POST', body: {csrf_token: data.csrf}, signal});
        samples = (answer.voice_samples || []).sort((a, b) => String(a.voice_id).localeCompare(String(b.voice_id)));
        return samples;
    };

    const loadConnectors = async () => {
        const page = await api.json(url.edit('/tts-connector') + '?limit=500', {signal});
        return (page.items || []).sort((a, b) => String(a.label ?? '').localeCompare(String(b.label ?? '')) || a.id - b.id);
    };
    const connectorName = connector => (connector.label || 'TTS connector ' + connector.id);

    // The Audition form (the template's copy) in a slot. voiceOf() gives the chosen voice on the samples tab; on a provider
    // tab the voice is typed, with the library's voice IDs offered.
    const mountAudition = (slot, connectors, voiceOf) => {
        slot.replaceChildren(root.querySelector('[data-audition-template]').content.cloneNode(true));
        const select = slot.querySelector('[data-connector]');
        const voiceInput = slot.querySelector('[data-voice]');
        const text = slot.querySelector('[data-text]');
        const button = slot.querySelector('[data-audition]');
        text.value = DEFAULT_LINE;
        if (voiceOf) slot.querySelector('[data-voice-label]').hidden = true;
        slot.querySelector('[data-voice-ids]').replaceChildren(...samples.map(sample => h('option', {value: sample.voice_id})));
        const usable = connectors.filter(connector => connector.driver && connector.driver !== 'none');
        select.replaceChildren(...(usable.length
            ? usable.map(connector => h('option', {value: String(connector.id), text: connectorName(connector) + ' · ' + connector.driver}))
            : [h('option', {value: '', text: 'No TTS connector here yet'})]));
        const ready = () => {
            const voice = voiceOf ? voiceOf() : voiceInput.value.trim();
            button.disabled = !select.value || !VOICE_ID.test(voice || '') || !text.value.trim();
        };
        [select, voiceInput, text].forEach(input => input.addEventListener('input', ready));
        button.addEventListener('click', () => {
            const voice = voiceOf ? voiceOf() : voiceInput.value.trim();
            const connector = usable.find(item => String(item.id) === select.value);
            playFrom('/voice/preview.php', {connector_id: Number(select.value), voice_id: voice, text: text.value.trim()},
                'Audition: ' + voice + ' through ' + (connector ? connectorName(connector) : 'the connector'), button);
        });
        ready();
        return ready;
    };

    // ---- Voice Samples

    const samplesTab = async () => {
        const grid = root.querySelector('[data-voices]');
        const filter = root.querySelector('[data-filter]');
        const count = root.querySelector('[data-count]');
        const reload = root.querySelector('[data-reload]');
        const title = root.querySelector('[data-detail-title]');
        const facts = root.querySelector('[data-facts]');
        let chosen = null;
        let refreshAudition = () => {};

        const render = () => {
            const needle = filter.value.trim().toLowerCase();
            const shown = samples.filter(sample => !needle || sample.voice_id.toLowerCase().includes(needle));
            grid.replaceChildren(...shown.map(sample => {
                const open = h('button', {type: 'button', class: 'tts-voice' + (chosen?.voice_id === sample.voice_id ? ' is-current' : ''),
                    'aria-pressed': chosen?.voice_id === sample.voice_id ? 'true' : 'false'},
                h('span', {class: 'tts-voice-id', text: sample.voice_id}),
                h('span', {class: 'synth-muted tts-voice-meta', text: [sample.duration_seconds != null ? sample.duration_seconds.toFixed(1) + ' s' : null,
                    sample.playable ? null : 'unreadable'].filter(Boolean).join(' · ')}));
                open.addEventListener('click', () => choose(sample));
                return h('li', {}, open);
            }));
            count.textContent = samples.length ? (shown.length === samples.length ? samples.length + ' voices' : shown.length + ' of ' + samples.length + ' voices')
                : 'No voice samples are stored yet. The game\'s voice export and the provider tabs add them.';
            grid.removeAttribute('aria-busy');
        };
        const choose = sample => {
            chosen = sample;
            title.textContent = sample.voice_id;
            root.querySelector('[data-detail-empty]').hidden = true;
            root.querySelector('[data-detail-body]').hidden = false;
            const rows = [
                ['Voice ID', h('code', {text: sample.voice_id})],
                ['Length', sample.duration_seconds != null ? sample.duration_seconds.toFixed(1) + ' s' : '-'],
                ['Size', sizeText(sample.bytes)],
                ['Sample rate', sample.sample_rate ? sample.sample_rate + ' Hz' : '-'],
                ['Stored', String(sample.stored_at || '').slice(0, 10)],
                ['Source', sample.source || (sample.selection === 'curated_catalog' ? 'Curated catalog' : '-')],
                ['Transcript', sample.has_reference_text ? sample.reference_text : '-'],
            ];
            facts.replaceChildren(...rows.flatMap(([term, value]) => [h('dt', {text: term}), h('dd', {}, value)]));
            root.querySelector('[data-play-sample]').disabled = !sample.playable;
            refreshAudition();
            render();
            title.focus();
        };

        root.querySelector('[data-play-sample]').addEventListener('click', event => {
            if (chosen) playFrom('/tts/voice-sample-audio', {voice_id: chosen.voice_id}, 'Sample: ' + chosen.voice_id, event.currentTarget);
        });
        root.querySelector('[data-copy-id]').addEventListener('click', async () => {
            if (!chosen) return;
            try { await navigator.clipboard.writeText(chosen.voice_id); toast('Copied ' + chosen.voice_id + '.'); } catch { toast('Copy failed: select the voice ID instead.'); }
        });
        filter.addEventListener('input', render);
        const refresh = async () => {
            reload.disabled = true;
            grid.setAttribute('aria-busy', 'true');
            try {
                await loadSamples();
                if (chosen && !samples.some(sample => sample.voice_id === chosen.voice_id)) chosen = null;
                render();
            } catch (error) {
                if (!quiet(error)) { count.textContent = ''; status(statusLine, 'Voice samples could not be read: ' + error.message, 'error'); }
            } finally {
                reload.disabled = false;
            }
        };
        reload.addEventListener('click', refresh);

        // NPC voice preview: the NPC is found through the edit API's npc search (name), then spoken as dialogue would.
        const search = root.querySelector('[data-npc-search]');
        const npcSelect = root.querySelector('[data-npc]');
        const npcText = root.querySelector('[data-npc-text]');
        const npcButton = root.querySelector('[data-npc-preview]');
        npcText.value = DEFAULT_LINE;
        let searchTimer = 0;
        let searchRun = 0;
        const npcReady = () => { npcButton.disabled = !npcSelect.value || !npcText.value.trim(); };
        search.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(async () => {
                const q = search.value.trim();
                const run = ++searchRun;
                if (q.length < 2) { npcSelect.replaceChildren(h('option', {value: '', text: 'Type two letters or more'})); npcReady(); return; }
                try {
                    const found = await api.json(url.edit('/npc') + '?' + new URLSearchParams({q: q.slice(0, 128), limit: '20', order: 'npc_name'}).toString(), {signal});
                    if (run !== searchRun) return;
                    const items = found.items || [];
                    npcSelect.replaceChildren(...(items.length ? items.map(npc => h('option', {value: String(npc.id),
                        text: npc.npc_name + ' · ' + (npc.voiceid || 'no saved voice')})) : [h('option', {value: '', text: 'No NPC matches'})]));
                } catch (error) {
                    if (!quiet(error)) status(statusLine, 'NPCs could not be searched: ' + error.message, 'error');
                }
                npcReady();
            }, 250);
        });
        [npcSelect, npcText].forEach(input => input.addEventListener('input', npcReady));
        npcButton.addEventListener('click', () => {
            const option = npcSelect.selectedOptions[0];
            playFrom('/voice/preview.php', {npc_id: Number(npcSelect.value), text: npcText.value.trim()}, 'Preview: ' + (option?.textContent || 'NPC'), npcButton);
        });

        await refresh();
        try {
            refreshAudition = mountAudition(root.querySelector('[data-audition-slot]'), await loadConnectors(), () => chosen?.voice_id || '');
        } catch (error) {
            if (!quiet(error)) status(statusLine, 'TTS connectors could not be read: ' + error.message, 'error');
        }
    };

    // ---- A provider tab

    const providerTab = async () => {
        const list = root.querySelector('[data-provider-connectors]');
        let connectors = [];
        try {
            connectors = (await loadConnectors()).filter(connector => connector.driver === data.driver);
        } catch (error) {
            if (!quiet(error)) status(statusLine, 'TTS connectors could not be read: ' + error.message, 'error');
            return;
        }
        list.replaceChildren(...(connectors.length ? connectors.map(connector => h('li', {},
            h('a', {href: url.ui('/configuration', {tab: 'ttscfg', record: connector.id}), text: connectorName(connector)}),
            h('span', {class: 'synth-muted', text: [connector.url, connector.model].filter(Boolean).join(' · ')}))) : [
            h('li', {class: 'synth-muted', text: 'No ' + data.providerLabel + ' connector is saved. Add one under TTS.'})]));
        list.removeAttribute('aria-busy');
        try { await loadSamples(); } catch (error) { if (!quiet(error)) samples = []; }
        mountAudition(root.querySelector('[data-audition-slot]'), connectors, null);
    };

    // ---- Fallback Voices

    const fallbacksTab = async () => {
        const body = root.querySelector('[data-fallbacks]');
        const dirty = new Set();
        const unguard = guard(() => dirty.size > 0);
        let connectors;
        try {
            connectors = await loadConnectors();
        } catch (error) {
            if (!quiet(error)) body.replaceChildren(h('tr', {}, h('td', {colspan: 5, class: 'synth-muted', text: 'TTS connectors could not be read: ' + error.message})));
            return unguard;
        }
        const metadataOf = record => (record.metadata && typeof record.metadata === 'object' && !Array.isArray(record.metadata) ? record.metadata : {});
        const textOf = value => (typeof value === 'string' ? value : '');
        const row = connector => {
            const metadata = metadataOf(connector);
            const field = (name, placeholder) => h('input', {type: 'text', maxlength: 128, autocomplete: 'off', spellcheck: 'false', placeholder,
                value: textOf(metadata[name]), 'aria-label': connectorName(connector) + ' ' + name.replace('_', ' ')});
            const male = field('fallback_male', 'maleadult02');
            const female = field('fallback_female', 'femaleadult02');
            const save = h('button', {type: 'button', class: 'btn-save', text: 'Save', disabled: true});
            const changed = () => male.value.trim() !== textOf(metadata.fallback_male) || female.value.trim() !== textOf(metadata.fallback_female);
            [male, female].forEach(input => input.addEventListener('input', () => {
                save.disabled = !changed();
                if (changed()) dirty.add(connector.id); else dirty.delete(connector.id);
            }));
            save.addEventListener('click', async () => {
                const values = {fallback_male: male.value.trim(), fallback_female: female.value.trim()};
                if (Object.values(values).some(value => value !== '' && !VOICE_ID.test(value))) {
                    status(statusLine, 'A voice ID has letters, digits, "_", "-" and "." only.', 'error');
                    return;
                }
                const next = {...metadata};
                Object.entries(values).forEach(([name, value]) => { if (value === '') delete next[name]; else next[name] = value; });
                save.disabled = true;
                try {
                    const answer = await api.json(url.edit('/tts-connector/' + connector.id), {method: 'PATCH', body: {metadata: next}, purpose: api.EDIT, signal});
                    Object.assign(connector, answer.item || {metadata: next});
                    dirty.delete(connector.id);
                    tr.replaceWith(row(connector));
                    toast('Saved the fallback voices of ' + connectorName(connector) + '.');
                } catch (error) {
                    if (quiet(error)) return;
                    save.disabled = false;
                    status(statusLine, error.unknown ? 'The server did not confirm the change. Reload to see whether it was saved.' : error.message, 'error');
                }
            });
            const tr = h('tr', {}, h('th', {scope: 'row', text: connectorName(connector)}), h('td', {text: connector.driver || '-'}),
                h('td', {}, male), h('td', {}, female), h('td', {}, save));
            return tr;
        };
        body.replaceChildren(...(connectors.length ? connectors.map(row)
            : [h('tr', {}, h('td', {colspan: 5, class: 'synth-muted', text: 'No TTS connector is saved yet. Add one under TTS.'}))]));
        return unguard;
    };

    let unguard = null;
    (async () => {
        if (tab === 'samples') await samplesTab();
        else if (tab === 'fallbacks') unguard = await fallbacksTab();
        else if (data.driver) await providerTab();
    })();

    return () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        if (typeof unguard === 'function') unguard();
    };
});
