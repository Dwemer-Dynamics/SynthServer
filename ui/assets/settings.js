/**
 * Global Settings (templates/settings.twig): the declared general settings in chevo's five categories. Reads
 * GET /api/v1/edit/config/_schema (types, options, global-only) and GET /api/v1/edit/config (values), plus the LLM
 * connectors for the connector choices. Every change is a draft until Save All, which sends one
 * PATCH /api/v1/edit/config/{key} {value} per changed setting ({purpose: SynthUi.api.EDIT}); the server validates each
 * (ConfigManager::setEditable). A refused setting keeps its draft and says why. Categories switch in place, so drafts
 * survive; leaving the page with drafts asks first (SynthUi.guard).
 *
 * The layout below is the classic page's (ui/global_settings.php $gsSections) regrouped into chevo's categories.
 * A setting the server does not declare is left out.
 */
SynthUi.page('settings', ctx => {
    'use strict';
    const {root, h, api, status, toast, signal, url, guard} = ctx;
    const $ = selector => root.querySelector(selector);
    const labels = JSON.parse(root.dataset.labels || '{}');
    const contextOptions = JSON.parse(root.dataset.contextOptions || '{}');
    const CONTEXT = 'PROMPT_CONTEXT_OPTIONS';

    // [category, [[card title, note, [setting or [setting, {min, max, values}]]]]]
    const LAYOUT = {
        'prompt-rechat': [
            ['Prompt & Rechat', 'The roleplay rules every NPC follows and how NPCs answer one another.', ['PROMPT_HEAD', 'EMOTEMOODS',
                'COMPACT_NPC_CONTEXT_HISTORY', 'SHORT_TERM_MEMORY_IN_COMPACT_CHAT', 'PROMPT_HEAD_MARKDOWN_ENABLED',
                ['RECHAT_MODE', {values: ['tight', 'conversational', 'group', 'random']}], 'ENFORCE_STRICT_RECHAT_RESPONSE']],
        ],
        'global-connectors': [
            ['Global Connectors', 'The language models behind background tasks. Dialogue models are chosen per profile.', [
                'JEV_ACTIONS_ENABLED', 'CORE_CONNECTOR_DECISION', ['JEV_ACTION_TIMEOUT_MS', {min: 50, max: 750}], 'JEV_ACTION_MIN_CONFIDENCE',
                'TWO_STEP_ACTIONS_ENABLED', 'CORE_CONNECTOR_TWO_STEP', ['TWO_STEP_ACTION_TIMEOUT_MS', {min: 500, max: 10000}],
                'CORE_CONNECTOR_PLAYER', 'CORE_CONNECTOR_SUMMARY', 'CORE_CONNECTOR_MEDIUMTERM',
                'SCENE_CLASSIFIER_ENABLED', 'CORE_CONNECTOR_SCENECLASSIFIER', 'CORE_CONNECTOR_PROFILES', 'CORE_CONNECTOR_DIRECTOR',
                'RELATIONSHIP_SYSTEM_ENABLED', 'RELLLM_CONNECTOR', 'NEVER_CLEAR_RELATIONSHIP_DATA',
                'WORLDKNOWLEDGE_CUSTOM', 'CORE_CONNECTOR_WORLDKNOWLEDGE_CUSTOM']],
        ],
        'ai-memory': [
            ['Memory', 'Long-term memory search and summaries.', ['FEATURES@MEMORY_EMBEDDING@ENABLED', 'FEATURES@MEMORY_EMBEDDING@TXTAI_URL',
                'FEATURES@MEMORY_EMBEDDING@USE_TEXT2VEC', 'FEATURES@MEMORY_EMBEDDING@AUTO_CREATE_SUMMARY_INTERVAL']],
            ['Profiles & biographies', 'Locking edited NPC profiles and filling in empty ones from play.', ['AUTO_LOCK_PROFILE',
                'AUTOFILL_CUSTOM_PROFILES', ['AUTOFILL_CUSTOM_PROFILES_TRIGGER', {min: 10, max: 100}], 'BIOGRAPHY_AUTOFILL_ENABLED',
                ['BIOGRAPHY_AUTOFILL_MIN_LINES', {min: 10, max: 100}], 'CLEAN_CONTEXT_FOCUS_CHAT_HISTORY']],
        ],
        'context-knowledge': [
            ['Context', 'What NPCs are told about their surroundings on every turn.', ['GROUND_ITEMS_DESCRIPTIONS_ONLY',
                'INVENTORY_ITEMS_DESCRIPTIONS_ONLY', 'HIDE_AMBIENT_COMBAT', 'POWER_AWARENESS_ENABLED', 'CONDITION_CONTEXT_ENABLED', 'PROMPT_TIMESTAMP']],
            ['Context Selections', 'The sections of the system prompt. Unticked sections are left out for every NPC.', [CONTEXT]],
        ],
        'world': [
            ['World Knowledge', 'Commonwealth lore NPCs may know, matched to the conversation.', ['WORLDKNOWLEDGE_INFINIUM',
                ['WORLDKNOWLEDGE_AMOUNT', {values: ['1', '2', '3']}], ['WORLDKNOWLEDGE_RESULT_LIMIT', {values: ['1', '2', '3', '4', '5']}],
                'LOCATION_WORLDKNOWLEDGE', 'RACE_WORLDKNOWLEDGE', 'FACTION_WORLDKNOWLEDGE', 'WORLDKNOWLEDGE_EXTRACTOR_FALLBACK',
                ['WORLDKNOWLEDGE_EXTRACTOR_TIMEOUT_MS', {min: 250, max: 3000}]]],
            ['Filters & Blacklists', 'Places, items and event types NPCs never hear about. One value per comma.', ['LOCATION_BLACKLIST',
                'ITEM_BLACKLIST', 'SHORTER_NEARBY_ITEM_LIST', 'EVENT_TYPE_FILTER']],
        ],
    };
    const BUCKETS = {enabled_sections: 'Top-level sections', enabled_character_subsections: 'Character', enabled_appearance_subsections:
        'Appearance & state', enabled_general_subsections: 'General instructions', enabled_nearby_actor_subsections: 'Nearby actor details'};

    const tabs = [...root.querySelectorAll('[data-tabs] [role="tab"]')];
    const panelsBox = $('[data-panels]');
    const saveAll = $('[data-save-all]');
    const discard = $('[data-discard]');
    const statusLine = $('[data-status]');
    const rows = [];
    let busy = false;

    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const dirtyRows = () => rows.filter(row => !same(row.read(), row.saved));
    const refresh = () => {
        const dirty = dirtyRows();
        saveAll.disabled = busy || dirty.length === 0;
        discard.disabled = busy || dirty.length === 0;
        saveAll.textContent = dirty.length ? `Save All (${dirty.length})` : 'Save All';
        for (const tab of tabs) {
            const count = dirty.filter(row => row.category === tab.dataset.tab).length;
            const badge = tab.querySelector('[data-count]');
            badge.hidden = count === 0;
            badge.textContent = count ? ' ' + count : '';
        }
        for (const row of rows) row.node.classList.toggle('is-dirty', !same(row.read(), row.saved));
    };
    const release = guard(() => dirtyRows().length > 0);

    const activate = (key, focus = false) => {
        const known = tabs.some(tab => tab.dataset.tab === key) ? key : tabs[0].dataset.tab;
        for (const tab of tabs) {
            const on = tab.dataset.tab === known;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            if (on && focus) tab.focus();
        }
        for (const panel of panelsBox.children) panel.hidden = panel.dataset.category !== known;
        const address = new URL(window.location.href);
        address.searchParams.set('settings_tab', known);
        history.replaceState(history.state, '', address);
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.tab));
        tab.addEventListener('keydown', event => {
            const step = {ArrowRight: 1, ArrowLeft: -1}[event.key];
            if (!step) return;
            event.preventDefault();
            activate(tabs[(index + step + tabs.length) % tabs.length].dataset.tab, true);
        });
    });

    // One control for a declared setting. Returns {control, read, write}; read() gives the value Save All sends.
    const controlFor = (definition, extra, id, connectors) => {
        const type = String(definition.type || 'string');
        const disabled = definition.readonly === true;
        if (type === 'boolean') {
            const box = h('input', {type: 'checkbox', id, disabled});
            return {control: h('label', {class: 'st-switch'}, box, h('span', {text: 'On'})), read: () => box.checked,
                write: value => { box.checked = value === true || value === 'true' || value === 1 || value === '1'; }};
        }
        const values = extra.values || (Array.isArray(definition.options) ? definition.options.map(String) : null);
        if (type.startsWith('foreign:') || values) {
            const choices = type.startsWith('foreign:')
                ? [['0', '— None —'], ...connectors.map(item => [String(item.id), item.label || item.model || 'LLM #' + item.id])]
                : values.map(value => [value, value]);
            const select = h('select', {id, disabled}, ...choices.map(([value, text]) => h('option', {value, text})));
            const numeric = type.startsWith('foreign:') || type === 'integer';
            return {control: select, read: () => (numeric ? Number(select.value) : select.value), write: value => {
                const text = value === null || value === undefined || value === '' ? (numeric ? '0' : '') : String(value);
                if (![...select.options].some(option => option.value === text)) select.append(h('option', {value: text, text: text + ' (not listed)'}));
                select.value = text;
            }};
        }
        if (type === 'integer' || type === 'number') {
            const input = h('input', {type: 'number', id, disabled, step: type === 'integer' ? '1' : 'any', min: extra.min, max: extra.max, inputmode: 'decimal'});
            // The server checks the type only; the classic page's ranges are checked here, before anything is sent.
            const check = () => (input.checkValidity() ? '' : input.validationMessage || 'Enter a number in the allowed range.');
            return {control: input, check, read: () => (input.value.trim() === '' ? '' : Number(input.value)), write: value => { input.value = value ?? ''; }};
        }
        const long = type === 'longstring';
        const input = long ? h('textarea', {id, disabled, rows: 4, spellcheck: 'true'}) : h('input', {type: type === 'url' ? 'url' : 'text', id, disabled});
        return {control: input, read: () => input.value, write: value => { input.value = value === null || value === undefined ? '' : String(value); }};
    };

    // Context Selections: one tick per prompt section. The value is the JSON text the classic page stores; the
    // server reads it through synthNormalizePromptContextOptions().
    const contextControl = id => {
        const catalog = contextOptions.catalog || {};
        const defaults = contextOptions.defaults || {};
        const boxes = {};
        const groups = Object.entries(catalog).map(([bucket, options]) => h('fieldset', {class: 'st-context-group'},
            h('legend', {text: BUCKETS[bucket] || bucket}),
            ...Object.entries(options).map(([option, meta]) => {
                const box = h('input', {type: 'checkbox', 'data-bucket': bucket, value: option});
                (boxes[bucket] ||= []).push(box);
                return h('label', {class: 'st-context-option', title: meta.description || ''}, box, h('code', {text: meta.label || option}),
                    h('span', {class: 'st-help', text: meta.description || ''}));
            })));
        const read = () => JSON.stringify(Object.fromEntries(Object.keys(catalog).map(bucket =>
            [bucket, (boxes[bucket] || []).filter(box => box.checked).map(box => box.value)])));
        const write = value => {
            let stored = {};
            try { stored = typeof value === 'string' && value.trim() ? JSON.parse(value) : (value && typeof value === 'object' ? value : {}); } catch { stored = {}; }
            for (const [bucket, list] of Object.entries(boxes)) {
                const on = Array.isArray(stored[bucket]) ? stored[bucket].map(String) : (defaults[bucket] || []);
                for (const box of list) box.checked = on.includes(box.value);
            }
        };
        return {control: h('div', {class: 'st-context', id}, ...groups), read, write, wide: true};
    };

    const render = (definitions, values, connectors) => {
        const byKey = Object.fromEntries(definitions.map(definition => [definition.key, definition]));
        const valueOf = Object.fromEntries(values.map(item => [item.key, item]));
        for (const [category, cards] of Object.entries(LAYOUT)) {
            const tab = tabs.find(item => item.dataset.tab === category);
            const panel = h('div', {class: 'st-panel', id: 'st-panel-' + category, role: 'tabpanel', 'aria-labelledby': tab.id, 'data-category': category, hidden: true});
            for (const [title, note, keys] of cards) {
                const list = h('div', {class: 'st-rows'});
                for (const entry of keys) {
                    const [key, extra] = Array.isArray(entry) ? entry : [entry, {}];
                    const definition = byKey[key];
                    if (!definition) continue;
                    const id = 'setting-global-' + key.replace(/[^A-Za-z0-9_-]/g, '-');
                    const made = key === CONTEXT ? contextControl(id) : controlFor(definition, extra, id, connectors);
                    const scope = definition.global_only ? 'Global only' : 'Profiles can override';
                    const node = h('div', {class: 'st-row' + (made.wide || definition.type === 'longstring' ? ' is-wide' : ''), 'data-key': key},
                        h('div', {class: 'st-row-head'},
                            h('label', {for: id, class: 'st-label', text: labels[key] || key}),
                            h('span', {class: 'st-tag' + (definition.global_only ? ' is-global' : ''), text: scope,
                                title: definition.global_only ? 'Profile and NPC overrides do not apply to this setting.'
                                    : 'A profile or an NPC may replace this value; clearing its override inherits it again.'})),
                        made.control,
                        definition.description ? h('p', {class: 'st-help', text: definition.description.replace(/<[^>]*>/g, ' ')}) : '',
                        h('p', {class: 'st-row-error', role: 'alert', hidden: true}));
                    made.write(valueOf[key]?.value ?? definition.default);
                    const row = {key, category, node, read: made.read, write: made.write, check: made.check || (() => ''), saved: made.read()};
                    rows.push(row);
                    list.append(node);
                }
                if (list.children.length) panel.append(h('section', {class: 'synth-card st-card'}, h('h2', {text: title}), h('p', {class: 'synth-muted st-note', text: note}), list));
            }
            panelsBox.append(panel);
        }
        panelsBox.addEventListener('input', refresh);
        panelsBox.addEventListener('change', refresh);
        activate(new URLSearchParams(window.location.search).get('settings_tab') || 'prompt-rechat');
        refresh();
    };

    saveAll.addEventListener('click', async () => {
        const dirty = dirtyRows();
        if (busy || !dirty.length) return;
        const invalid = dirty.filter(row => {
            const problem = row.check();
            const error = row.node.querySelector('.st-row-error');
            error.textContent = problem;
            error.hidden = problem === '';
            return problem !== '';
        });
        if (invalid.length) {
            status(statusLine, 'Nothing was saved. Fix the marked setting' + (invalid.length === 1 ? '' : 's') + ' first.', 'error');
            activate(invalid[0].category);
            invalid[0].node.scrollIntoView({block: 'center'});
            return;
        }
        busy = true;
        refresh();
        status(statusLine, `Saving ${dirty.length} setting${dirty.length === 1 ? '' : 's'}…`);
        let failed = 0;
        for (const row of dirty) {
            const error = row.node.querySelector('.st-row-error');
            const value = row.read();
            try {
                const answer = await api.json(url.edit('/config/' + encodeURIComponent(row.key)), {method: 'PATCH', body: {value}, purpose: api.EDIT, signal});
                row.write(answer.item?.value ?? value);
                row.saved = row.read();
                error.hidden = true;
            } catch (problem) {
                if (problem?.name === 'AbortError') return;
                failed += 1;
                error.textContent = problem.unknown ? 'The server did not confirm this change. Reload to see whether it was saved.' : problem.message;
                error.hidden = false;
            }
        }
        busy = false;
        refresh();
        if (failed) {
            status(statusLine, `${failed} setting${failed === 1 ? ' was' : 's were'} not saved. Each one says why.`, 'error');
            const first = rows.find(row => !row.node.querySelector('.st-row-error').hidden);
            if (first) { activate(first.category); first.node.scrollIntoView({block: 'center'}); }
        } else {
            status(statusLine, '');
            toast('Settings saved. Dialogue uses them from its next request.');
        }
    });
    discard.addEventListener('click', () => {
        for (const row of dirtyRows()) { row.write(row.saved); row.node.querySelector('.st-row-error').hidden = true; }
        status(statusLine, '');
        refresh();
    });

    (async () => {
        let schema, values, connectors;
        try {
            [schema, values, connectors] = await Promise.all([
                api.json(url.edit('/config/_schema'), {signal}),
                api.json(url.edit('/config'), {signal}),
                api.json(url.edit('/llm-connector') + '?limit=500&order=id', {signal}).catch(error => {
                    if (error?.name === 'AbortError') throw error;
                    return {items: []};
                }),
            ]);
        } catch (error) {
            if (error?.name !== 'AbortError') status(statusLine, error.message || 'The settings could not be read.', 'error');
            return;
        }
        status(statusLine, '');
        render(Array.isArray(schema.entity?.settings) ? schema.entity.settings : [], Array.isArray(values.items) ? values.items : [],
            Array.isArray(connectors.items) ? connectors.items : []);
    })();

    return release;
});
