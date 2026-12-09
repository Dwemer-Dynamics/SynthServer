<?php

namespace Synth;

use Synth\Core\CharacterRepository;
use Synth\Core\NarratorOutput;
use Synth\Core\PrivateNarratorRepository;
use Synth\Core\SaveRepository;
use Synth\Core\SettingsRepository;
use Synth\Core\TurnOutput;
use Synth\Core\UtteranceRepository;
use Synth\Drivers\Llm\LlmWrapper;
use Synth\Drivers\Llm\OpenAiCompatibleDriver;
use Synth\Drivers\Tts\NarratorSpeechDriver;
use Synth\Drivers\Tts\ProfileSpeechDriver;
use Synth\Drivers\Tts\TtsWrapper;
use Synth\Managers\CharacterManager\CharacterManager;
use Synth\Managers\ContextManager\ContextManager;
use Synth\Managers\DialogueManager\DialogueManager;
use Synth\Managers\Narrator\PrivateNarratorManager;
use Synth\Managers\PromptManager\PromptManager;
use Synth\Managers\ReceiptManager\ReceiptManager;
use Synth\Managers\SaveState\SaveState;
use Synth\Managers\SessionManager\SessionManager;
use Synth\Managers\SpeechManager\SpeechManager;
use Synth\Managers\WorldKnowledgeManager\WorldKnowledgeManager;

require_once __DIR__.'/lib/autoload.php';

// The one composition root: server configuration, the shared PostgreSQL connection and the dialogue services.
// boot() (native dialogue API) keeps configuration in this object and writes no runtime globals; runtime() (legacy
// pages, CLI and workers, via lib/runtime_bootstrap.php) also installs the compatibility globals legacy files read.
final class Bootstrap
{
    private static ?self $current = null;
    private static bool $loaded = false;

    private function __construct(public readonly string $root, public readonly array $config, public readonly \sql $db) {}

    // Legacy files the dialogue services still need and the autoloader cannot find; loaded on first use so the
    // legacy runtime session (lib/runtime_bootstrap.php) can start through this class without pulling them in.
    private static function load(): void
    {
        if (self::$loaded) return;
        self::$loaded = true;
        require_once __DIR__.'/lib/postgresql.class.php';
        require_once __DIR__.'/lib/settings.php';
        require_once __DIR__.'/lib/core/llm_connector.class.php';
        require_once __DIR__.'/core/dbmanager/repositories/CharacterRepository.php';
        require_once __DIR__.'/core/dbmanager/repositories/SettingsRepository.php';
    }

    /** The instance the legacy runtime session started (Bootstrap::runtime), or null before it ran. */
    public static function current(): ?self
    {
        return self::$current;
    }

    public static function boot(string $root): self
    {
        self::load();
        $config = self::readConfiguration($root);
        if (($config['DBDRIVER'] ?? '') !== 'postgresql') throw new \RuntimeException('PostgreSQL is not configured');
        return new self($root, $config, new \sql($config));
    }

    /**
     * The shared database handle (legacy `$GLOBALS['db']`), or null when none is installed. Legacy code and tests assign
     * that global, so it stays the one source of truth; reads behave exactly as `$GLOBALS['db'] ?? null` did.
     */
    public static function db(): ?object
    {
        $db = $GLOBALS['db'] ?? null;
        return is_object($db) ? $db : null;
    }

    /** The engine root with a trailing separator (legacy ENGINE_PATH), or null when the runtime session did not set it. */
    public static function enginePath(): ?string
    {
        $path = $GLOBALS['ENGINE_PATH'] ?? null;
        return is_string($path) && $path !== '' ? $path : null;
    }

    /** One configuration or runtime value: `$GLOBALS[$name] ?? $default`. */
    public static function config(string $name, mixed $default = null): mixed
    {
        return $GLOBALS[$name] ?? $default;
    }

    /** Writer for one runtime value (legacy `$GLOBALS[$name] = $value`); the one place writers go through. */
    public static function set(string $name, mixed $value): void
    {
        $GLOBALS[$name] = $value;
    }

    /** `$GLOBALS[$name][] = $value`. */
    public static function append(string $name, mixed $value): void
    {
        $GLOBALS[$name][] = $value;
    }

    /** `$GLOBALS[$name][$key] = $value` (one array level). */
    public static function setAt(string $name, mixed $key, mixed $value): void
    {
        $GLOBALS[$name][$key] = $value;
    }

    /** `$GLOBALS[$name][$k1][$k2]... = $value` for any depth. */
    public static function setPath(string $name, array $path, mixed $value): void
    {
        $ref = &$GLOBALS[$name];
        foreach ($path as $key) {
            $ref = &$ref[$key];
        }
        $ref = $value;
    }

    /** `$GLOBALS[$name][$k1]...[] = $value`. */
    public static function appendPath(string $name, array $path, mixed $value): void
    {
        $ref = &$GLOBALS[$name];
        foreach ($path as $key) {
            $ref = &$ref[$key];
        }
        $ref[] = $value;
    }

    /** `unset($GLOBALS[$name][$k1]...[$kn])`; a missing branch is a no-op, as for the legacy unset. */
    public static function unsetPath(string $name, array $path): void
    {
        if (!array_key_exists($name, $GLOBALS)) {
            return;
        }
        $last = array_pop($path);
        $ref = &$GLOBALS[$name];
        foreach ($path as $key) {
            if (!is_array($ref) || !array_key_exists($key, $ref)) {
                return;
            }
            $ref = &$ref[$key];
        }
        if (is_array($ref)) {
            unset($ref[$last]);
        }
    }

    /**
     * A reference to the runtime value (and to `$path` inside it): the replacement for `global $x;` (`$x = &ref('x')`),
     * `&$GLOBALS['x']` and by-reference arguments such as `shuffle($GLOBALS['x'])`.
     */
    public static function &ref(string $name, array $path = []): mixed
    {
        $ref = &$GLOBALS[$name];
        foreach ($path as $key) {
            $ref = &$ref[$key];
        }
        return $ref;
    }

    /** `$GLOBALS[$name] = &$source`: the runtime value becomes a reference to the caller's variable. */
    public static function bind(string $name, mixed &$source): void
    {
        $GLOBALS[$name] = &$source;
    }

    /** `$GLOBALS[$name][$k1]... ??= $default` as an expression: sets the default when missing or null, returns the value. */
    public static function coalescePath(string $name, array $path, mixed $default): mixed
    {
        $ref = &$GLOBALS[$name];
        foreach ($path as $key) {
            $ref = &$ref[$key];
        }
        return $ref ??= $default;
    }

    /** `array_key_exists($name, $GLOBALS)`: the name exists, even with a null value. */
    public static function exists(string $name): bool
    {
        return array_key_exists($name, $GLOBALS);
    }

    /** `isset($GLOBALS[$name])`: the value exists and is not null. */
    public static function has(string $name): bool
    {
        return ($GLOBALS[$name] ?? null) !== null;
    }

    /** `unset($GLOBALS[$name])`. */
    public static function forget(string $name): void
    {
        unset($GLOBALS[$name]);
    }

    /** The legacy ENGINE_ROOT (set by service entries), or null. */
    public static function engineRoot(): ?string
    {
        $root = $GLOBALS['ENGINE_ROOT'] ?? null;
        return is_string($root) && $root !== '' ? $root : null;
    }

    /** The validated request event of this request (legacy SYNTH_REQUEST_EVENT), or null outside a request. */
    public static function requestEvent(): mixed
    {
        return $GLOBALS['SYNTH_REQUEST_EVENT'] ?? null;
    }

    /** The claimed protocol request this process owns (legacy SYNTH_PROTOCOL_REQUEST_CLAIMED), or null. */
    public static function claimedRequest(): mixed
    {
        return $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED'] ?? null;
    }

    /** The decoded game request of the legacy pipeline (legacy gameRequest), or null. */
    public static function gameRequest(): mixed
    {
        return $GLOBALS['gameRequest'] ?? null;
    }

    // conf.sample.php then conf.php in one isolated scope, without writing runtime globals. Only upper-case
    // configuration names are kept, and anything the files print is discarded so it cannot corrupt a JSON answer.
    public static function readConfiguration(string $root): array
    {
        $files = array_values(array_filter([$root.'/conf/conf.sample.php', $root.'/conf/conf.php'], 'is_file'));
        ob_start();
        try {
            $config = (static function (array $__files): array {
                foreach ($__files as $__file) require $__file;
                unset($__files, $__file);
                return get_defined_vars();
            })($files);
        } finally {
            ob_end_clean();
        }
        return array_filter($config, static fn($name) => is_string($name) && preg_match('/^[A-Z0-9_]+$/', $name) === 1,
            ARRAY_FILTER_USE_KEY);
    }

    /**
     * The legacy runtime session (the one composition root behind lib/runtime_bootstrap.php): configuration, the
     * compatibility globals legacy files still read, the shared database handle, then the requested settings loads.
     * $options as documented on synthRuntimeBootstrap().
     */
    public static function runtime(string $enginePath, array $options = []): void
    {
        $enginePath = rtrim($enginePath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $GLOBALS['ENGINE_PATH'] = $enginePath;
        \Logger::bootstrapRequestId('rt');
        // rotate_logs (default true, false for web GET/HEAD): viewing a page never renames logs; an explicit option wins.
        if ($options['rotate_logs'] ?? !synthRuntimeIsReadOnlyWebRequest()) {
            \Logger::rotateKnownLogs($enginePath);
        }

        $config = self::readConfiguration($enginePath);
        synthRuntimeImportConfigVariables($config);
        if (empty($GLOBALS['DBDRIVER'])) {
            throw new \RuntimeException('DBDRIVER is not configured during runtime bootstrap.');
        }

        require_once $enginePath.'lib'.DIRECTORY_SEPARATOR."{$GLOBALS['DBDRIVER']}.class.php";
        $needsDbConnection = !isset($GLOBALS['db']) || !($GLOBALS['db'] instanceof \sql);
        if (!$needsDbConnection) {
            try {
                $needsDbConnection = !$GLOBALS['db']->query('SELECT 1');
            } catch (\Throwable $e) {
                $needsDbConnection = true;
            }
        }
        if ($needsDbConnection && !empty($options['throw_db_connection_errors'])) {
            // Opt-in for setup entries: connect with only the SYNTH_DB_* values so an unreachable PostgreSQL throws
            // instead of the legacy constructor's plaintext exit.
            if ($GLOBALS['DBDRIVER'] !== 'postgresql') {
                throw new \RuntimeException('PostgreSQL is not configured.');
            }
            $settings = [];
            foreach ($GLOBALS as $name => $value) {
                if (is_string($name) && str_starts_with($name, 'SYNTH_DB_')) {
                    $settings[$name] = $value;
                }
            }
            $GLOBALS['db'] = new \sql($settings);
        } elseif ($needsDbConnection) {
            $GLOBALS['db'] = new \sql();
        }
        if ($GLOBALS['db'] instanceof \sql) {
            self::$current = new self($enginePath, $config, $GLOBALS['db']);
        }

        synthRuntimeApplyBootstrapOptions($enginePath, $options);
    }

    /** @param \Closure $legacy scoped legacy adapter call (see \Synth\Api\V2\Dispatcher::legacyScope) */
    public function dialogue(TurnOutput $output, \SYNTHClaimedRequest $owner, \Closure $legacy): DialogueManager
    {
        self::load();
        $saves = new SaveState(new SaveRepository($this->db));
        // Shared connector normalization and API badge lookup; credentials stay inside the driver call.
        $connectors = new \LLMConnector();
        return new DialogueManager(new SessionManager($saves), new CharacterManager(new CharacterRepository($this->db)),
            new ContextManager($saves, $this->db, $owner), new PromptManager(),
            new LlmWrapper([new OpenAiCompatibleDriver($output->assertActive(...),
                static fn(array $row): array => $legacy(fn() => $connectors->dialogueProviderConfig($row)))]),
            new SpeechManager(new TtsWrapper(new ProfileSpeechDriver($this->db, $this->root, $this->speechConfig(), $owner, $legacy))),
            new UtteranceRepository($this->db, $owner, UtteranceRepository::DELIVERY_RECEIPTS), $output,
            new WorldKnowledgeManager($this->db, $this->config, new SettingsRepository($this->db)));
    }

    /** Speech receipts: only the claimed snapshot binding and the owned receipt write; no turn services. */
    public function sessions(): SessionManager
    {
        self::load();
        return new SessionManager(new SaveState(new SaveRepository($this->db)));
    }

    public function receipts(\SYNTHClaimedRequest $owner): ReceiptManager
    {
        self::load();
        return new ReceiptManager(new SessionManager(new SaveState(new SaveRepository($this->db))),
            new UtteranceRepository($this->db, $owner, UtteranceRepository::DELIVERY_RECEIPTS));
    }

    /** Private narrator requests: the same claimed owner, LLM driver family and legacy adapter scope. */
    public function privateNarrator(NarratorOutput $output, \SYNTHClaimedRequest $owner, \Closure $legacy): PrivateNarratorManager
    {
        self::load();
        $connectors = new \LLMConnector();
        $event = $owner->event;
        return new PrivateNarratorManager(new PrivateNarratorRepository($this->db, $owner),
            new LlmWrapper([new OpenAiCompatibleDriver($output->assertActive(...),
                static fn(array $row): array => $legacy(fn() => $connectors->dialogueProviderConfig($row)))]),
            new TtsWrapper(new NarratorSpeechDriver($this->db, $this->root, $this->speechConfig(), $legacy)),
            $output, fn(array $media): string => $legacy(fn() => $this->transcribe($media)),
            fn(): array => synth_protocol_original_context($this->db, $event) ?? []);
    }

    // The configured STT connector reads its legacy globals; they are installed for this one call and restored.
    private function transcribe(array $media): string
    {
        require_once __DIR__.'/drivers/stt/Native/synth_stt_pipeline.php';
        $keys = ['STTFUNCTION', 'STT'];
        $previous = array_intersect_key($GLOBALS, array_flip($keys));
        try {
            foreach ($keys as $key) {
                unset($GLOBALS[$key]);
                if (array_key_exists($key, $this->config)) $GLOBALS[$key] = $this->config[$key];
            }
            synthLoadActiveSttConnectorIntoGlobals();
            return synth_protocol_transcribe_media($media);
        } finally {
            foreach ($keys as $key) {
                unset($GLOBALS[$key]);
                if (array_key_exists($key, $previous)) $GLOBALS[$key] = $previous[$key];
            }
        }
    }

    // Server-wide speech language and filter inputs only. A stored general setting overrides configuration, as
    // in the legacy runtime; a turn's audio filters always start empty.
    private function speechConfig(): array
    {
        $config = ['TTS_FFMPEG_FILTERS' => []];
        $language = (new SettingsRepository($this->db))->value('LANG_LLM_XTTS');
        if ($language !== null) {
            $config['LANG_LLM_XTTS'] = synthSettingsNormalizeScalar($language, synthGetSchemaDefinition('LANG_LLM_XTTS'));
        } elseif (array_key_exists('LANG_LLM_XTTS', $this->config)) {
            $config['LANG_LLM_XTTS'] = $this->config['LANG_LLM_XTTS'];
        }
        return $config;
    }
}
