<?php

return [
    'minimum_score' => (int) env('BUYER_MATCHING_MINIMUM_SCORE', 70),
    'batch_size' => (int) env('BUYER_MATCHING_BATCH_SIZE', 40),
    'property_batch_size' => (int) env('BUYER_MATCHING_PROPERTY_BATCH_SIZE', 30),
    'github_label' => env('BUYER_MATCHING_GITHUB_LABEL', 'buyer-data-entry'),
];
