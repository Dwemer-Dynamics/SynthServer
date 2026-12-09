# ContextManager

`Synth\Managers\ContextManager\ContextManager` builds the bounded turn context: situation, heard history,
latest diary and quest knowledge. `managers/ContextManager.php` is a legacy alias hook.

## Actor condition

Turn context helpers beside it.

- `ActorConditionValidator` validates the optional v2 `actor_states[].actor_condition` object
  (capability `context.actor_condition`, acknowledged by init status `actor_condition: true`). It is called
  from the protocol ingress hook in `lib/synth_ingress.php`.
- `ConditionProjector` turns the player's and the exact responder's snapshot rows into one bounded condition
  line: radiation tier, addictions, active chems and effects, crippled limbs, low health and power armor.
  Low health and power armor come from the existing `health_percent` and `in_power_armor` fields, so a client
  without the capability still gets them.

Rules: rows match by exact form, origin plugin and playthrough, never a name; names are untrusted, normalised to
64 characters, deduplicated case-insensitively and capped; the line is at most 700 characters. Nothing is stored
and there are no tables. The general setting `CONDITION_CONTEXT_ENABLED` (default on) removes the line.
See `protocol/v2/README.md` for the wire shape.

## NpcActionOutcomes

Reads the responding NPC's recent action receipts (`core_action_receipt`, see `managers/ActionsManager/README.md`) for
the request's own session and writes them as `<action_outcomes>` in its next prompt: the last 10 minutes, at most 4,
oldest first, closed codes only, never the game's detail text. Nothing is written to history or memory.
