# PromptManager

`Synth\Managers\PromptManager\PromptManager::messages()` is pure prompt assembly: the NPC profile fields, the
bounded context blocks the caller already rendered (World Knowledge, quest knowledge, latest diary, skills), the
situation JSON, the heard history and the player's text. It reads no database and calls no provider.

`lib/synth_prompt_manager.php` (a second, unused prompt builder with its own database reads) was removed; nothing
called it. The `synth_*_prompt` settings that name it in their descriptions are owned by the schema/config work.

`PromptTexts` is the Prompts Manager's door to `core_prompt` (P35): `list()` returns every prompt with its default and custom
wording, and `setCustom()` stores or clears the custom wording of an existing prompt (blank text clears it; at most 65536
characters). Defaults and descriptions are seeded by the server and never written here. `api/v1/prompts/texts.php` is its
HTTP face; the reads go through the `Prompt` system class.
