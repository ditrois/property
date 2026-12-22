<?php

return [
    // Explicit account IDs only; never infer a campaign from names or tokens.
    'property_daily_pools' => json_decode(env('BUFFER_PROPERTY_DAILY_POOLS', '{}'), true),
];
