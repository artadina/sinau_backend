<?php

// FR-L31-FR-L35, FR-L38: central limits for Learner forum input, pagination, and writes.
return [
    'content_max_length' => 1000,
    'per_page_default' => 15,
    'per_page_max' => 50,
    'rate_limits' => [
        'topics_per_minute' => 5,
        'replies_per_minute' => 5,
        'reports_per_minute' => 5,
    ],
];
