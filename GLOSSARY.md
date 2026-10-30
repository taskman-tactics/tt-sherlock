# Taskman Tactics

Domain language for the territory-control competition bot and its Discord surfaces.

## Language

**Region**:
A named group of Territories on the contest map (for example Morytania). Discord category sections correspond to Regions.
_Avoid_: area, zone, map section (when meaning the Region entity)

**Territory**:
A controllable location on the map with Defence and optional ownership by a Team. Belongs to exactly one Region.
_Avoid_: zone, area, tile, region (when meaning a single Territory)

**Territory channel**:
A Discord text channel that belongs to exactly one Territory via that Territory's `discord_channel_id`. Slash commands that are territory-scoped may only run here.
_Avoid_: region channel, drop channel

**Defence**:
A Territory's defensive strength. Spoken as Defence; stored as hitpoints (`base_hitpoints`, `current_hitpoints`, `max_hitpoints`).
_Avoid_: HP, health (in domain talk)

**Team**:
A competing faction of Players that can own Territories and accumulate Points.
_Avoid_: faction, side, guild (when meaning the contest competitor)

**Capture**:
A Team taking ownership of a Territory when an Attack beats its current Defence outright, or when a failed Attack's Defence chip still reduces current Defence to zero. Each Capture is also a recorded occurrence for that Team and Territory.
_Avoid_: claim territory, conquer (unless casual speech)

**Capture number**:
The 1-based count of times a given Team has Captured a given Territory over the contest, including the Capture just completed.
_Avoid_: capture count, times captured (when meaning this ordinal)

**Points**:
A Team's contest score. Increased by awards such as Capture awards and holding awards.
_Avoid_: score, XP, credits

**Holding award**:
A Points award for a Team that has continuously owned a Territory through a completed holding period since Capture (or since the previous Holding award on that Territory). May include a Region monopoly bonus when that Team owns every Territory in the Region at award time.
_Avoid_: hold points, occupancy points, tick points

**Attack**:
The combat resolution of an approved Submission against a Territory's Defence, using the Task's attack roll plus any Modifier rolls on that Submission.
_Avoid_: hit, strike, damage roll (unless describing a chip to Defence)

**Modifier**:
A named bonus that can be attached to a Submission; when the Submission is approved, each attached Modifier’s additional roll is included in the Attack.
_Avoid_: buff, bonus, perk (when meaning this entity)

**Task**:
A completable objective tied to an Activity in a Territory, with an attack roll and a strategy that shapes failed-Attack Defence reduction.
_Avoid_: drop (the Task itself; drops are probabilistic in simulation only)

**Submission**:
A player's claim that they completed a Task in a Territory their Team does not currently hold, backed by screenshot evidence and reviewed by an Admin.
_Avoid_: drop, submit drop, claim

**Submission status**:
One of pending, approved, rejected, or failed. Pending means awaiting Admin review; approved and rejected are terminal review outcomes; failed means Review thread setup did not succeed and the Submission is not reviewable.
_Avoid_: denied (prefer rejected for the status itself)

**Player**:
A registered contest participant identified by their Discord user id. Only Players may create Submissions.
_Avoid_: user, member (when meaning the registered participant)

**Admin**:
A staff reviewer synced from the Discord Admin role, identified by Discord user id. Admins approve or reject Submissions.
_Avoid_: moderator, reviewer (unless speaking generically)

**Review**:
An approve or reject outcome on a pending Submission. Admin-driven Reviews record who reviewed it; automatic rejects after a Team Captures a Territory leave the reviewer unset. Both record when.
_Avoid_: audit, moderation pass, deny (prefer reject for the Review outcome)

**Review thread**:
The Discord thread used for Admin Review of one Submission. Created when the Submission is created; updated and closed when it is reviewed.
_Avoid_: submission thread, drop thread

**Game Event**:
A domain notification that something happened in the game (submission creation, submission review, Capture, failed Attack, Points award). Distinct from Discord gateway listeners.
_Avoid_: Discord event, Laracord event (when meaning game resolution)

