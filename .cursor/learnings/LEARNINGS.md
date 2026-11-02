# Learnings

Findings from agent work. Status: `pending` until promoted or dismissed.

## Format

```
### YYYY-MM-DD — short title
Action: pending
Source: <feedback / incident>
Finding: <what went wrong or what to remember>
Why structural: <how this generalizes>
```

### 2026-10-17 — PowerShell cannot use bash HEREDOC for git commit -m
Action: pending
Source: incident
Finding: `git commit -m "$(cat <<'EOF' ...)"` fails on PowerShell (`Missing file specification after redirection operator`). On Windows shells, pass the message with PowerShell quoting (e.g. `"title``n``nbody"`) or write the message to a temp file and use `git commit -F`.
Why structural: The commit protocol assumes a bash HEREDOC; this environment uses PowerShell, so the commit-message step must be shell-aware.

### 2026-10-17 — Lint/format only before commit, not after every change
Action: applied
Source: feedback
Finding: Running `pint --dirty` (and similar) after each edit wastes time and can touch unrelated dirty files; the standing preference is to lint only when preparing a commit (or when explicitly asked).
Why structural: Formatter runs are commit-gate hygiene, not a per-edit step. Recorded as always-applied rule `.cursor/rules/lint-before-commit.mdc`.

### 2026-10-17 — Do not git-checkout in-progress conversation files when cleaning Pint
Action: pending
Source: incident
Finding: After `pint --dirty` reformatted many unrelated working-tree files, a broad `git checkout --` to undo that also reverted intentional edits from earlier in the same conversation (MentionWatch → DiscordUtil).
Why structural: Cleanup of formatter noise must be scoped to files the formatter changed that we did not mean to touch — never reset paths that carry uncommitted task work from the current session.

### 2026-10-17 — Laracord registerEvents runs inside init; do not re-listen for init
Action: pending
Source: feedback
Finding: `SyncAdminsOnReady` bound `$discord->on('init', …)` from `register()`, but Laracord only calls `registerEvents()` from inside its own `init` callback — so the emit has already started and late listeners never fire. Role watchers worked because they listen for later gateway events.
Why structural: Boot-time Laracord “events” that need to run on ready/init must invoke work directly in `register()` (or hook something that fires after registration), not subscribe to `init` again.

### 2026-10-17 — Ordered boot syncs belong in one OnReady handler
Action: pending
Source: feedback
Finding: Separate `Sync*OnReady` events cannot guarantee order — Laracord discovers them by class scan, not dependency. Teams must exist before players.
Why structural: When boot-time sync steps have prerequisites, put them in a single ready handler in explicit order rather than relying on multiple auto-loaded events.

### 2026-10-18 — Prefer periodic Laracord Service for Discord entity sync
Action: pending
Source: feedback
Finding: Syncing teams/players/admins via `init` plus role/member gateway watchers was too much complexity for little benefit. Prefer a single Laracord `Service` (e.g. `EntitySync`) that runs a full guild sync pass on an interval (every minute), including an eager first run on boot.
Why structural: When near-realtime Discord→DB sync is not required, a periodic full pass is simpler and more reliable than many incremental event handlers.

### 2026-10-20 — JetBrains MCP renames to PhpStorm after worktree root switch
Action: pending
Source: incident
Finding: After `move_agent_to_root` into a new worktree, the JetBrains MCP namespace changed from `project-0-tt-sherlock-jetbrains` to `project-0-tt-sherlock-v3-phpstorm`. With both projects open, every tool call also requires an explicit `projectPath`.
Why structural: Worktree / multi-root switches invalidate hard-coded JetBrains MCP namespace names; rediscover the catalog and pass `projectPath` when more than one IDE project is open.

### 2026-10-20 — Copy-Item of a folder into an existing same-named folder nests it
Action: pending
Source: incident
Finding: `Copy-Item -Recurse Models dest\app\Models` created `app/Models/Models/...` because the destination directory already existed. Contents must be copied into the target (`...\Models\*`) or the destination cleared first.
Why structural: PowerShell’s Copy-Item nests source directories when the destination path already exists — easy to miss when bulk-porting app trees.

### 2026-10-20 — Early-bootstrap "Target class [log]" often masks a PHP deprecation
Action: pending
Source: incident
Finding: On PHP 8.5, `package:discover` failed with `Target class [log] does not exist`, but the real trigger was a deprecation for `PDO::MYSQL_ATTR_SSL_CA` while Laracord merged `config/database.php` during provider registration. `HandleExceptions::shouldIgnoreDeprecationErrors()` touches `$app['log']` before Log is bound, so the deprecation surfaces as a container error.
Why structural: When a new PHP version fails bootstrap with a missing `log` binding, unwrap the previous exception / look for E_DEPRECATED in config load — do not chase LogServiceProvider first.

### 2026-10-20 — Mirror upstream fixes exactly, not a “better” variant
Action: applied
Source: feedback
Finding: For the PHP 8.5 `PDO::MYSQL_ATTR_SSL_CA` fix, a `defined('Pdo\Mysql::ATTR_SSL_CA')` check was proposed, but the user required matching Laravel / Laravel Zero’s `PHP_VERSION_ID >= 80500` form exactly.
Why structural: When porting a known upstream patch into a related project/PR, copy their conditional/API choice unless there is an explicit reason to diverge. Recorded as user rule “Mirror upstream fixes exactly”.

### 2026-10-27 — Do not invent alternate UX when a requested channel is unavailable
Action: pending
Source: feedback
Finding: For territory channel message deletion, an “ephemeral reply” was requested; Discord only supports ephemerals on interactions, so a DM via `sendTo` was substituted. The user then asked to remove the DM entirely.
Why structural: When the exact delivery channel (ephemeral, reply, etc.) is impossible, do not silently substitute another user-facing channel (e.g. DM). Omit that part, use the closest in-context option only if clearly equivalent, or ask — don’t invent a new surface.

### 2026-10-27 — Cache DB lookups on hot Discord gateway handlers
Action: pending
Source: feedback
Finding: `TerritoryChannelGuard` queried `territories` on every `MESSAGE_CREATE`; the preferred approach is caching the channel ID list (e.g. 5m TTL) and membership-checking that list.
Why structural: High-frequency Discord events (`MESSAGE_CREATE`, etc.) should not hit the DB per event for slowly changing membership sets — prefer a short-TTL cached snapshot.

### 2026-10-27 — Use Herd MySQL, not local sqlite, for schema/data
Action: pending
Source: feedback
Finding: Inspected `database/database.sqlite` for territories/adjacencies, but this app’s real data is on Herd MySQL (`DB_CONNECTION=mysql`, database `laravel`). The sqlite file is stale/incomplete.
Why structural: For schema or data questions in this repo, start from Herd site info / the configured MySQL connection — do not treat `database.sqlite` as authoritative.

### 2026-10-29 — Discord channel topics need a leading "." before a newline
Action: pending
Source: feedback
Finding: Territory channel topic templates must start with a lone `.` on the first line so Discord processes the following newline; removing it collapses the topic formatting.
Why structural: Discord channel-topic markdown/newline handling is quirky — preserve intentional leading punctuation when building multi-line topics.

### 2026-10-29 — DiscordPHP Collection::first() ignores callbacks
Action: pending
Source: feedback
Finding: `/submit` notes never appeared on the thread message because `componentByCustomId()` used `$components->first(fn ...)`. DiscordPHP’s `Collection::first()` takes no callback and always returns the first item (the Task select); Notes’ `value` was therefore always empty. Screenshot worked only because it used `resolved.attachments`.
Why structural: Never pass a predicate to DiscordPHP `Collection::first()` — use `find()` / `filter()`. Do not assume Laravel Collection semantics on DiscordPHP collections.

### 2026-10-29 — Confirm tt-tooling math against live schema before porting
Action: pending
Source: grill / design session (GameCoordinator)
Finding: `tt-tooling` is a Monte Carlo sim, not the live engine. It uses `normal` vs DB `regular`, speaks defence while columns are `*_hitpoints`, has no modifiers/events/points, and allows negative defence — live rules (chip-to-zero Capture, reset to base, modifier aggregation) diverge and must be confirmed, not copied blindly.
Why structural: Sibling “reference” projects encode intent imperfectly; always diff their formulas/names against the live schema and product rules before porting.

### 2026-10-29 — Game Events live in App\Game\Events, not App\Events
Action: applied
Source: feedback
Finding: `App\Events` is reserved for Laracord Discord event listeners. Domain “Game Events” (`SubmissionApproved`, `TerritoryCaptured`, …) belong under `App\Game\Events`.
Why structural: Sharing a namespace with framework-discovered listeners is the wrong convention even if discovery filters by base class — keep Game Events with the game module. Recorded as always-applied rule `.cursor/rules/game-events-namespace.mdc`.

### 2026-10-29 — Laracord button routes need command routePrefix outside commands
Action: pending
Source: incident
Finding: Moving submission thread/message creation out of `SubmitDropCommand` into a Game listener broke Approve/Deny unless `message()->routePrefix('submit')` was set. `AbstractCommand::message()` sets the prefix automatically; `HasLaracord::message()` does not, so `route: 'approve:…'` becomes a bare custom_id that never matches registered `submit@approve:{id}` interactions.
Why structural: Any Laracord interaction button built outside the owning command must explicitly `routePrefix()` that command’s name.

### 2026-10-29 — Do not parallelize git commits across sibling repos
Action: pending
Source: incident
Finding: Parallel Shell calls committing `tt-sherlock` and `tt-admin` raced on shared cwd; the sherlock `git add` ran against admin and failed (`GLOSSARY.md` missing) while admin still committed.
Why structural: Git mutations that depend on working directory must be sequential (or always pass an absolute `-C`/working_directory and never assume isolation under parallel shell reuse).

### 2026-10-29 — Acknowledge Discord interactions before GameCoordinator when listeners do Discord I/O
Action: pending
Source: grill / design session (CloseThreadOnSubmissionReviewed)
Finding: `ShouldDispatchAfterCommit` Game Event listeners that touch Discord run (and start HTTP) before `GameCoordinator` returns to the slash/button handler. Acknowledging the interaction only after the domain call can blow Discord’s ~3s window. Ack/defer first, then call the coordinator; use ephemeral follow-ups for domain errors.
Why structural: Any Discord component/modal path that triggers after-commit Discord side-effect listeners must acknowledge before the domain call.

### 2026-10-29 — Game Event order does not serialize DiscordPHP promises
Action: pending
Source: grill / design session (AttackFailed / TerritoryCaptured announcements)
Finding: Reordering `event()` so combat announcements fire before `SubmissionApproved` only orders when listener `handle()` starts. Existing Discord listeners return after kicking off React promises (`sendMessage`, `archive`), so archive can still race ahead of combat posts.
Why structural: Do not treat Laravel Game Event dispatch order as a happens-before guarantee for Discord side effects unless promises are explicitly chained (or work is otherwise synchronized).

### 2026-10-30 — Do not junction vendor into a git worktree
Action: pending
Source: incident
Finding: `mklink /J vendor ../tt-sherlock/vendor` made Composer’s `$baseDir` resolve to the main checkout (`dirname(real vendor path)`), so PSR-4 `App\` loaded classes from the wrong tree and new worktree models were “not found.”
Why structural: Composer autoload paths are relative to the vendor directory’s parent; a junction/symlink to another checkout’s vendor steals that parent. Run `composer install` (and copy `.env`) in each worktree instead.

### 2026-10-30 — Schema/Filament live in tt-admin; dual-commit with tt-sherlock
Action: pending
Source: feedback
Finding: Shared DB schema, Eloquent models (source of truth), and Filament resources are owned by `tt-admin`. `tt-sherlock` ports models (and implements bot behavior) but not migrations/Filament. A feature that adds tables must land commits in both repos when shipping.
Why structural: Split admin/bot repos sharing one database means every schema change is a two-repo change unless explicitly bot-only.

### 2026-10-30 — Commit every affected repo when asked to commit
Action: applied
Source: feedback (standing expectation)
Finding: When a task touches multiple repositories (e.g. `tt-sherlock` + `tt-admin` for a shared-DB feature), a “commit” request means commit each affected repo — not only the workspace root. Track which repos changed during the work and include them all at commit time.
Why structural: Multi-project work is invisible to a single `git status` in the current workspace; without an explicit habit, sibling-repo changes get left uncommitted. Recorded as always-applied rule `.cursor/rules/commit-all-affected-repos.mdc`.

### 2026-10-30 — MySQL may refuse dropUnique when an FK rides that index
Action: pending
Source: incident (modifier_submission migration)
Finding: Dropping `unique(modifier_id, submission_id)` failed with errno 1553 because `modifier_id`’s FK used that unique index. Drop both FKs, drop the unique, then re-add FKs with explicit `->references('id')->on('…')` (bare `constrained()` after drops inferred an empty table in this Blueprint context). MySQL DDL auto-commits per statement, so a failed mid-Blueprint leave the table partially migrated.
Why structural: Composite unique indexes that also back FK columns need an FK dance; never assume `dropUnique` alone is enough on MySQL.

### 2026-10-30 — Discord message edits clear components unless resent
Action: pending
Source: feedback (add-modifier Review message lost Approve/Deny)
Finding: Editing a Review-thread message with only `setContent(...)` dropped the Approve/Deny buttons. Discord (via this edit path) does not preserve omitted components — rebuild them on every content edit (same `routePrefix('submit')` + Approve/Deny as `CreateThreadOnSubmissionCreated`).
Why structural: Any listener that edits an interactive Discord message must explicitly re-attach components it intends to keep.

### 2026-10-30 — “Only notify X” means AllowedMentions, not stripping mention markup
Action: pending
Source: feedback (MentionWatch)
Finding: Asked to notify only Keltic (not the watched user), the reply content was rewritten to drop Alan’s `<@id>` instead of keeping both mentions and restricting pings with `AllowedMentions::none()->addUser($kelticUserId)` (same pattern as `AnnounceOnTroopsAwarded`).
Why structural: In Discord, visible `@user` markup and who gets a notification are separate; selective notify always goes through `AllowedMentions`, not content edits.

### 2026-10-30 — Discord `<t:…:R>` already includes a preposition
Action: pending
Source: feedback (reinforcement dispatched announcement)
Finding: Wrote “Those troops will arrive at `<t:…:R>`”, which reads as “arrive at in 3 hours”. Relative timestamp markup already supplies “in …” / “… ago”; surrounding copy must not add “at”/“in” before it.
Why structural: Any Discord relative-time announcement must treat `<t:unix:R>` as a full time phrase, not a bare clock value.

### 2026-10-30 — MySQL-only MODIFY COLUMN migrations break SQLite Pest runs
Action: pending
Source: incident (bank screenshot tests)
Finding: `ALTER TABLE … MODIFY COLUMN … ENUM(...)` in `2026_10_29_233501_add_failed_status_to_submissions_table` fails on phpunit’s sqlite `:memory:` driver and blocks every RefreshDatabase test. Skip the raw statement when the driver is `sqlite` (SQLite does not enforce MySQL ENUM membership the same way).
Why structural: Raw MySQL DDL in migrations must be driver-gated when the suite uses SQLite, or tests cannot migrate at all.

### 2026-10-30 — Filament Resource::canDelete alone may not hide Edit DeleteAction
Action: pending
Source: incident (BankScreenshotType delete-when-used)
Finding: Overriding `BankScreenshotTypeResource::canDelete()` was not enough for `assertActionHidden(DeleteAction::class)` on the Edit page; the header `DeleteAction` stayed visible. Explicit `->visible(fn (): bool => …::canDelete($this->getRecord()))` on the page action (and table row action) was required.
Why structural: Conditional delete UX in Filament should set `visible`/`disabled` on the DeleteAction, not assume Resource `canDelete` alone hides header actions.

### 2026-10-30 — Discord modal “readonly” text uses Text Display, not Text Input
Action: pending
Source: feedback (`/bank` Instructions field)
Finding: Discord Text Inputs have no disabled/readonly flag. For display-only modal copy (e.g. bank screenshot instructions), use a top-level Text Display component (`Modal::textDisplay`), not a pre-filled paragraph Text Input.
Why structural: Any modal that should show non-editable content must use Text Display; editable fields stay as Label-wrapped Text Inputs.

### 2026-10-31 — Falsify diagnosis against predicted log evidence
Action: pending
Source: feedback (orphan territory channel; missing recreating warning)
Finding: Locked onto DiscordStructureSyncTask recreate-on-cache-miss because it fit the orphan + DB-still-original symptoms, without checking whether the predicted warning (`channel missing; recreating`) appeared in the production window. The saved debug log showed POST guilds/.../channels with no such warning, falsifying that path. Correct theory required the HTTP create line + absence of the recreate warning.
Why structural: Before treating a code path as root cause, name the log line(s) that path must emit and verify they exist (or their absence) in the incident window; symptom fit alone is not enough when the path has distinctive logging.

### 2026-11-01 — Separate armed-state probes from detonation probes
Action: pending
Source: feedback (channel-bug.log; “happening a lot more often” after DUPE-CH deploy)
Finding: Logged `territory resolve update` whenever `created=false`, even with all dirty flags clear and no `save()`. Production showed created=0 on all 45 territories every minute (424 warnings) with zero `update-save` / intentional-create lines — the bomb was armed, not firing. That steady-state warning flood looked like the bug accelerating and drowned the detonation signal.
Why structural: For sticky bad state that only hurts when another condition trips, log arming once (or sample) and log separately at the action that detonates (here: `save()` with `created=false`).

### 2026-11-02 — Grill questions must not be wrapped in a fenced code block
Action: applied
Source: feedback (`/grill-with-docs` /simulate)
Finding: Presenting a grilling round inside a markdown ` ``` ` fence made the questions awkward to read and answer; the user had to ask for them “outside markdown.” Grill rounds belong in normal chat message body (headings/bold/emoji OK), never as a single fenced code/pre block. Do **not** edit the upstream `grilling` skill (external updates overwrite it); enforce via an always-applied workspace rule instead.
Why structural: Standing communication preference for interview/grill UX — fenced blocks are for code, not for questions the user must reply to; local rules survive skill updates. Recorded as always-applied rule `.cursor/rules/grill-questions-outside-fences.mdc`.

### 2026-11-02 — Discord modal optional selects need required:false; DiscordPHP cannot emit it
Action: pending
Source: incident (`/simulate` COMPONENT_REQUIRED_ZERO_MIN_VALUES on Karamja)
Finding: Discord modal string selects default `required` to true, so `min_values: 0` requires an explicit `required: false`. DiscordPHP `SelectMenu::jsonSerialize()` only ever emits `required: true` (via `isset`) and never false. Use `App\Laracord\Discord\StringSelect`, which adds `required: false` when optional; `Modal::stringSelect` infers optional from `minValues === 0`.
Why structural: Optional modal multi-selects need a serialization workaround until DiscordPHP emits `required: false`.
