# ListenerManager

Decides who a reply line is addressed to.

`ListenerRouter::parse()` turns the model's `listener` field ("Piper, Nick and Preston") into a list of names with the
same rules as legacy `parseDialogueListenerNames()` in `lib/chat_helper_functions.php`; `ListenerRouter::pick()` selects
the listener of line N (rotation clamped to the last name, as `SCRIPTLINE_LISTENER_CYCLE` does).

It is pure and not yet called: the legacy functions stay the live path (they also read `PLAYER_NAME` and narrator
globals) and become thin hooks over this class when the reply pipeline moves. Chevo's name matching against present
actors, per-sentence segmentation and player aliases are not implemented because SYNTH has no such behaviour today.

## Turn admission

`TurnAdmission::admit()` admits the v2 turn family (`input_text` without conversation intent, `input_audio`, `trigger`,
`profile_refresh`, `action_result`) after the request claim: speech-to-text for `input_audio`, the claimed-context
binding that fills the legacy `$gameRequest`, the social task directive shortcut, and the suppressed-trigger and
refusal answers. An admitted turn returns to `main_synth_pipeline.php` for the dialogue itself. api/v2 `PipelineRouter`
calls it.

## Turn input

`TurnInput::prepare()` readies an admitted turn's player input before the MAIN lock: it captures the original dialogue
policy, runs the Auto Chat rewrite, applies the structured input and PipVision adapters, echoes the transcript,
converts the speaking-mode tags and writes the `user_input` mark. `TurnInput::rewritePlayerSpeech()` runs the optional
`PLAYER_RESPEECH` rewrite of a `**` line. Both take the turn's `DialogueManager\TurnContext` and were moved unchanged
from `main_synth_pipeline.php` (R07a); the `user_input` mark still writes through the legacy `sql` helper until R08.
