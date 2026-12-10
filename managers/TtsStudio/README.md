# TtsStudio (voice samples and preview)

Inspects the stored voice samples under `data/voices` and previews an NPC's saved voice.

| Class | Role |
| --- | --- |
| `VoiceSampleStore` | Read-only: lists samples (metadata only), reads WAV headers, tells silent audio from audible, validates voice ids and reference text. Writes nothing. |
| `VoicePreviewManager` | Speaks one short line with an NPC's saved voice through the connector dialogue would use, or (TTS Studio's Audition) one voice ID through one chosen connector. Saves nothing; one preview at a time. |
| `VoicePreviewException` | A failure with the HTTP status and fixed client-facing text the route answers with. |
| `VoiceSampleImport` | Stores a voice sample the plugin sent (`vsx.php`, through `GameEndpoints\VoiceSample`) under its voice lock, or probes one, and syncs it to the voice clone backend. |
| `TtsStatusRead` | The speech delivery state behind `tts_status.php`: the cached status, the worker job and the ready media checked against the registry. |

Routes: `api/v1/voice/samples.php` (list), `api/v1/voice/preview.php` (preview and audition) and
`api/v1/tts/voice-sample-audio.php` (one stored sample as WAV, for Play sample). All three are dashboard routes behind
the management guard and the dashboard session token. `api/v1/tts/pronunciations.php` lists and edits the pronunciation
rules through `Native/tts_pronunciation.php` (`SynthTtsPronunciationDictionary`), with the edit API's write gate. Imports
(`vsx.php`, `VoiceSampleImport`) call `VoiceSampleStore::assertAudible()` so a silent decode is refused before storage.

`VoicePreviewManager` reads NPC, profile and connector rows through the legacy `NpcMaster`, `CoreProfile` and
`TTSConnector` classes, and runs one `core_npc_master` query for the Studio picker. They move to the NPC and
connector system entities with the schema redesign. See `docs/VOICE-CLONING.md` for the endpoint contract.
