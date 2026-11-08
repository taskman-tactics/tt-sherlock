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
A Discord text channel that belongs to exactly one Territory via that Territory's `discord_channel_id`. Territory-scoped slash commands (such as Contestant `/submit`) may only run here. A kind of Guarded channel.
_Avoid_: region channel, drop channel

**Territory channel visibility**:
Whether a Team's Discord role may View a Territory channel. A Team has visibility when it holds that Territory, holds any Territory adjacent to it, or has at least one pending Submission for a Task in that Territory.
_Avoid_: channel access, channel permissions (when meaning this eligibility), see the channel

**Territory channel visibility grace**:
A short keep-alive after a Team still has Territory channel visibility on Discord but no longer meets any visibility criterion. Distinct from Reinforcement grace.
_Avoid_: grace period, reinforcement grace (when meaning channel View keep-alive)

**Tasker submissions channel**:
A Discord text channel that belongs to exactly one Team via that Team's `tasker_submissions_discord_channel_id`. Taskers use `/submit` here to create Tasker Submissions. A kind of Guarded channel.
_Avoid_: territory channel, team channel, bank screenshots channel (when meaning this specific channel)

**Bank screenshots channel**:
A Discord text channel that belongs to exactly one Team via that Team's `bank_screenshots_discord_channel_id`. Contestants use `/bank` here to create Bank Screenshots. A kind of Guarded channel.
_Avoid_: tasker submissions channel, territory channel, team channel (when meaning this specific channel)

**Guarded channel**:
A Discord text channel restricted to contest interactions rather than free chat. Exactly the Territory channels, the Tasker submissions channels, and the Bank screenshots channels.
_Avoid_: submission channel (ambiguous with Submission vs Tasker Submission)

**Defence**:
A Territory's defensive strength. Spoken as Defence; stored as hitpoints (`base_hitpoints`, `current_hitpoints`, `max_hitpoints`).
_Avoid_: HP, health (in domain talk)

**Team**:
A competing faction of Players that can own Territories and accumulate Points and Troops. Each Team has a Discord section for team-specific channels.
_Avoid_: faction, side, guild (when meaning the contest competitor)

**Capture**:
A Team taking ownership of a Territory when an Attack beats its current Defence outright, or when a failed Attack's Defence chip still reduces current Defence to zero. Each Capture is also a recorded occurrence for that Team and Territory.
_Avoid_: claim territory, conquer (unless casual speech)

**Capture number**:
The 1-based count of times a given Team has Captured a given Territory over the contest, including the Capture just completed.
_Avoid_: capture count, times captured (when meaning this ordinal)

**Points**:
A Team's contest score. Changed by Capture awards, Holding awards, and Manual awards.
_Avoid_: score, XP, credits, Troops

**Troops**:
A Team resource earned when a Tasker Submission is approved, and also changed by Manual awards. Distinct from Points; spent by Captains and Lieutenants to dispatch Reinforcements, and spent when an Admin approves a Submission whose Modifiers carry a troop cost.
_Avoid_: Points, soldiers, Reinforcement (when meaning the Team balance itself)

**Manual award**:
An Admin grant of Points or Troops to a Team outside Capture, Holding, or Tasker Submission approval. The amount may be negative to remove Points or Troops; a Team's balance cannot go below zero.
_Avoid_: adjust, admin grant, correction (when meaning this award)

**Reinforcement**:
A shipment of Troops spent by a Captain or Lieutenant to raise a held Territory's Defence. Created as Dispatched (Troops deducted immediately); on arrival becomes Reinforced (Defence raised, clamped to Max) if the Team still holds the Territory, or Returned (Troops refunded) if ownership changed. Arrives on the next six-hour event threshold, or immediately if it is the first Reinforcement created for that Territory since its current Capture and Reinforcement grace still applies.
_Avoid_: Fortify, heal, repair, Troops (when meaning the shipment)

**Reinforcement grace**:
A fifteen-minute window after a Territory's Capture for the holding Team during which the first Reinforcement for that Capture may arrive immediately; later Reinforcements in the same window wait for the next six-hour event threshold. Unused grace expires with the clock. Distinct from Territory channel visibility grace.
_Avoid_: grace period, capture grace, visibility grace (when meaning this window)

**Desertion**:
A one-Defence loss on a held Territory at a six-hour Reinforcement threshold when current Defence is above Base and no Submission against that Territory has been approved since the previous threshold. Happens before Reinforcements arrive that threshold; deserted Troops are not returned to the Team. Missed thresholds are resolved in chronological order (each Desertion before Reinforcements due that threshold). Signaled by the TroopsDeserted Game Event.
_Avoid_: boredom, decay, attrition, max Defence (when meaning this mechanic — the floor trigger is Base, not Max)

**Captain**:
A Player rank that leads a Team. Captains (with Lieutenants) may dispatch Reinforcements.
_Avoid_: leader, commander (when meaning this rank)

**Lieutenant**:
A Player rank that is second-in-command on a Team. Lieutenants (with Captains) may dispatch Reinforcements.
_Avoid_: second, officer (when meaning this rank)

**Holding award**:
A Points award for a Team that has continuously owned a Territory through a completed holding period since Capture (or since the previous Holding award on that Territory). May include a Region monopoly bonus when that Team owns every Territory in the Region at award time.
_Avoid_: hold points, occupancy points, tick points

**Attack**:
The combat resolution of an approved Submission against a Territory's Defence, using the Task's attack roll plus any Modifier rolls on that Submission.
_Avoid_: hit, strike, damage roll (unless describing a chip to Defence)

**Attack Statistics**:
An exact read-only forecast of Attack outcomes for a chosen Task and optional Modifiers against a Territory's current Defence, computed over every Permutation of the Task's attack roll and the Modifier rolls together. Produced by `/simulate` in a Territory channel; creates no Submission and has no side effects.
_Avoid_: Attack (when meaning the preview), simulation results, combat preview, samples (Attack Statistics are exact, not sampled)

**Permutation**:
One ordered assignment of a face to every die a roll throws, including dice later dropped by a keep rule. `2d6` has 36 Permutations; `3d12kh` has 1,728. Every Permutation is equally likely.
_Avoid_: combination, sample, outcome (when meaning one face assignment)

**Roll Distribution**:
Every distinct total a roll can produce, each with how many Permutations land on it and the resulting probability, plus the total number of Permutations and the Minimum roll.
_Avoid_: histogram, odds table, simulation

**Minimum roll**:
The lowest total among all Permutations of a roll. An Attack's fail-chip floor (for non–machine-gun Tasks) is the Task's Minimum roll plus the Minimum roll of each Modifier that raises the minimum.
_Avoid_: structural minimum, floor roll

**Modifier**:
A named bonus that can be attached to a Submission; when the Submission is approved, each attached Modifier’s additional roll is included in the Attack. A Modifier may optionally cost Troops (deducted from the Team at approval) and/or raise the Attack’s minimum roll for non–machine-gun Tasks.
_Avoid_: buff, bonus, perk (when meaning this entity)

**Task**:
A completable objective tied to an Activity in a Territory, with an attack roll and a strategy that shapes failed-Attack Defence reduction.
_Avoid_: drop (the Task itself; drops are probabilistic in simulation only)

**Submission**:
A Contestant's claim that they completed a Task in a Territory their Team does not currently hold, backed by screenshot evidence and reviewed by an Admin. Approval triggers an Attack. Distinct from a Tasker Submission.
_Avoid_: drop, submit drop, claim, Tasker Submission

**Tasker Submission**:
A Tasker's claim that they completed a task of a given Task Tier, backed by screenshot evidence and reviewed by an Admin. Approval awards Troops. Has no Attack, Modifiers, or dice roll. Distinct from a Submission.
_Avoid_: Submission, drop, tasker drop

**Task Tier**:
The difficulty band of a Tasker Submission: Easy, Medium, Hard, Elite, Passive, Extra, or Pets. Determines how many Troops an approved Tasker Submission awards (with a lower amount when marked passive on Easy–Elite).
_Avoid_: difficulty, rank (when meaning this enum)

**Submission status**:
One of pending, approved, rejected, or failed. Applies to both Submissions and Tasker Submissions. Pending means awaiting Admin review; approved and rejected are terminal review outcomes; failed means Review thread setup did not succeed and the record is not reviewable.
_Avoid_: denied (prefer rejected for the status itself)

**Player**:
A registered contest participant identified by their Discord user id. A Player is either a Contestant or a Tasker. Only Players may create Submissions, Tasker Submissions, or Bank Screenshots.
_Avoid_: user, member (when meaning the registered participant)

**Contestant**:
A Player type that completes Territory Tasks and creates Submissions to Attack, and submits Bank Screenshots in their Team's Bank screenshots channel.
_Avoid_: Tasker, soldier (when meaning this type)

**Tasker**:
A Player type that completes tasks for Troops and creates Tasker Submissions in their Team's Tasker submissions channel.
_Avoid_: Contestant, troop (when meaning this type)

**Bank Screenshot Type**:
A named kind of bank evidence with instructions Contestants follow when submitting a Bank Screenshot of that kind.
_Avoid_: screenshot category, bank type (when meaning this entity)

**Bank Screenshot**:
A Contestant's uploaded screenshot of a given Bank Screenshot Type, posted into their Player bank thread. Archival evidence — not Reviewed and not a Submission or Tasker Submission.
_Avoid_: Submission, Tasker Submission, bank drop

**Player bank thread**:
The Discord thread on a Team's Bank screenshots channel that holds one Player's Bank Screenshots. Created on that Player's first `/bank` and reused afterward.
_Avoid_: Review thread, submission thread


**Admin**:
A staff reviewer synced from the Discord Admin role, identified by Discord user id. Admins approve or reject Submissions and Tasker Submissions, and may issue Manual awards of Points or Troops.
_Avoid_: moderator, reviewer (unless speaking generically)

**Review**:
An approve or reject outcome on a pending Submission or Tasker Submission. Admin-driven Reviews record who reviewed it; automatic rejects after a Team Captures a Territory leave the reviewer unset (Submissions only). Both record when.
_Avoid_: audit, moderation pass, deny (prefer reject for the Review outcome)

**Review thread**:
The Discord thread used for Admin Review of one Submission or Tasker Submission. Created when the record is created; updated and closed when it is reviewed.
_Avoid_: submission thread, drop thread

**Game Event**:
A domain notification that something happened in the game (submission creation, submission review, Capture, failed Attack, Points award, Troops award, Reinforcement dispatch/arrival, Desertion). Distinct from Discord gateway listeners.
_Avoid_: Discord event, Laracord event (when meaning game resolution)
