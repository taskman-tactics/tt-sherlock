# App\OpenDice

PHP port of [opendice@2.0.0](https://github.com/SirDarcanos/opendice) (MIT © Nicola Mustone).

Rollful’s HTTP API (`api.rollful.dev`) was Cloudflare-challenged in production; this package
embeds the same formula grammar and result shape in-process so Attacks no longer depend on
that API.

## Public surface

| Entry | Role |
| --- | --- |
| `DiceRoller` | Injectable façade: `roll`, `parseFormula`, `totalDistribution`, `rollDie`, `rollBatch` |
| `Formula` | Grammar / `parse` / `assertRollable` |
| `Roll` | Evaluation / `resolve` / `selectKept` / `keptFlags` / `soleDieGroup` |
| `Rng` | Single-die entropy |
| `RollResult` | Result fields aligned with upstream / former Rollful JSON |
| `Distribution` | Exact, cached Roll Distribution over every Permutation; `combine` for sums of rolls (**not** upstream) |
| `RollDistribution` / `RollOutcome` | Distribution result: totals, Permutation counts, probabilities, `minRoll` (**not** upstream) |
| `RollMinimum` | Contest helper: `of` returns the distribution's `minRoll` (**not** upstream) |

## Roll Distribution

`Distribution` parses a formula once (context folded in via `Roll::resolve`), enumerates every
face tuple of each dice group through the same keep/bound logic as `Roll` (`selectKept`), and
combines groups by multiplying Permutation counts. Results are cached in the default cache
store under a hash of the resolved terms. Exploding dice and formulas over the
`config/open-dice.php` limits throw `OpenDiceException`.

## RNG divergence

Upstream draws uint32 CSPRNG words and rejection-samples to remove modulo bias. This port
uses PHP `random_int(1, $sides)` for production (already an unbiased CSPRNG) and accepts an
optional face generator `fn (int $sides): int` returning a value in `1..$sides` for tests.

Sequence compatibility with a seeded OpenDice JS word stream is intentionally not promised.

## Attribution

Ported from https://github.com/SirDarcanos/opendice — see SPDX headers on source files and
upstream `LICENSE`.
