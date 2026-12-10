# ContextManager

`Synth\Managers\ContextManager\ContextManager` builds the bounded turn context: situation, heard history,
latest diary and quest knowledge.

## Actor condition

Turn context helpers beside it.

- `ActorConditionValidator` validates the optional v2 `actor_states[].actor_condition` object
  (capability `context.actor_condition`, acknowledged by init status `actor_condition: true`). It is called
  from the protocol ingress hook in `managers/ListenerManager/Native/synth_ingress.php`.
- `ConditionProjector` turns the player's and the exact responder's snapshot rows into one bounded condition
  line: radiation tier, addictions, active chems and effects, crippled limbs, low health and power armor.
  Low health and power armor come from the existing `health_percent` and `in_power_armor` fields, so a client
  without the capability still gets them.

Rules: rows match by exact form, origin plugin and playthrough, never a name; names are untrusted, normalised to
64 characters, deduplicated case-insensitively and capped; the line is at most 700 characters. Nothing is stored
and there are no tables. The general setting `CONDITION_CONTEXT_ENABLED` (default on) removes the line.
See `protocol/v2/README.md` for the wire shape.

## WorldEvent and WorldEventHistory

`WorldEvent` validates the optional v2 `context.world_events` list (capability `context.world_events`, acknowledged by
init status `world_events: true`) and writes each event's prompt sentence. `WorldEventHistory` stores one history row
per event inside context admission. See `docs/WORLD-EVENTS.md`.

## NpcActionOutcomes

Reads the responding NPC's recent action receipts (`core_action_receipt`, see `managers/ActionsManager/README.md`) for
the request's own session and writes them as `<action_outcomes>` in its next prompt: the last 10 minutes, at most 4,
oldest first, closed codes only, never the game's detail text. Nothing is written to history or memory.

## Event comments

`EventCommentCatalog` is the one table of game events a nearby NPC may comment on: label, rank, audience (`party` =
followers only, `nearby` = any registered NPC), cooldown and the Fallout 4 fact the line is about. The `RPG_COMMENTS`
keys `levelup`, `sleep` and `location_changed` are aliases of `level_up`, `woke_up` and `location_entered`. The v2
player-reaction facts (`managers/ContextManager/Native/player_reaction.php`) are filled from it.

`EventCommentSpeaker` admits a v2 `player_reaction` or `companion_combat_comment` in place of the old shared RPG
window (`managers/ActionsManager/Native/rpg_comment.php`). Checks, in order: a 30-second gap after any unprompted line
(player reaction, post-combat remark, bored line), at most 3 such lines per 10 minutes, the event's catalog cooldown,
the NPC's `RPG_COMMENTS` list (and a follower for a party event), and a 90-second per-NPC cooldown. The candidates are
scored (follower +3, last unprompted speaker -2, up to -2 for distance, +0.5 for line of sight). History is the
session's triggers that produced a dialogue line (`ProtocolEventDao::unpromptedLinesSince`), so a declined or failed
request never counts; a `core_config_setting` gap claim stops two concurrent requests both speaking.

The chance roll stays `RPG_COMMENTS_CHANCE` (`prompts.php`).

A client with `dialogue.event_comments` (flat, granted by init status `event_comments: true`) offers up to 8 idle NPCs
as `candidates` on a `player_reaction` or `world_reaction`. `EventCommentSpeaker::pick()` keeps the offered NPCs the
captured context heard and holds as alive, calm, free and registered, reads each one's own `RPG_COMMENTS` and runs the
same checks and scoring; nothing is claimed yet. The picked NPC becomes the request's target
(`synth_protocol_current_context()`), so its profile, prompt and dialogue `speaker` follow, and `admit()` checks it
again and claims the gap. The history takes the speaker from the recorded dialogue route, not the asked actor.

`WorldEventComment` binds a `world_reaction` to a world event this session stored (`WorldEventHistory`): `downed`,
`container_exchange`, `item_picked_up` or `furniture_used`, at most 60 seconds old, first claim only, with the Sole
Survivor alive and out of combat. Its catalog fact is built from the stored event, never from client text. These four
events are listed in the profile `RPG_COMMENTS` choices; a saved list does not contain them until it is edited.
