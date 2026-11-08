<?php

use App\OpenDice\Formula;

return [

    /*
    |--------------------------------------------------------------------------
    | Roll Distribution Limits
    |--------------------------------------------------------------------------
    |
    | A Roll Distribution enumerates every face tuple within each dice group,
    | so a group may hold at most `max_group_permutations` Permutations
    | (sides ^ count). `max_total_permutations` caps the product across a
    | formula's groups and across combined distributions (such as an Attack's
    | main roll plus Modifier rolls); the default keeps counts and
    | probabilities exact.
    |
    */

    'max_group_permutations' => (int) env('OPEN_DICE_MAX_GROUP_PERMUTATIONS', 1_000_000),

    'max_total_permutations' => (int) env('OPEN_DICE_MAX_TOTAL_PERMUTATIONS', Formula::MAX_SAFE_INTEGER),

    /*
    |--------------------------------------------------------------------------
    | Roll Distribution Cache
    |--------------------------------------------------------------------------
    |
    | Seconds a computed Roll Distribution stays in the default cache store.
    |
    */

    'distribution_cache_ttl' => (int) env('OPEN_DICE_DISTRIBUTION_CACHE_TTL', 604_800),

];
