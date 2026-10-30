# Embed a PHP port of OpenDice; drop Rollful HTTP

Rollful’s HTTP dice API started failing in production under Cloudflare challenges. We
considered keeping HTTP (different host / bypass), shelling out to the upstream TypeScript
`opendice` package, or embedding a PHP port. We chose an in-process PHP port under
`App\OpenDice` matching OpenDice 2.0’s grammar and result shape so Attacks stay inside the
Laracord process with no Node sidecar and no external dice dependency.

Entropy uses PHP `random_int(1, n)` (plus an optional face injectable) instead of upstream’s
uint32 rejection buffer — fair dice without sequence parity to JS. `RollMinimum` lives beside
the port as a contest helper, not as upstream API. Flat non-die formulas such as `"1"` still
throw, same as OpenDice.
