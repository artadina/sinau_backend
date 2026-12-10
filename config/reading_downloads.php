<?php

// FR-L39, AC-69: central limits for reading PDF access and rendering.
return [
    'rate_limits' => [
        'unit_per_minute' => 5,
        'module_per_minute' => 2,
    ],
    'max_execution_seconds' => 20,
    'max_active_units_per_module' => 50,
    'max_document_characters' => 250000,
    'max_embedded_image_bytes' => 20 * 1024 * 1024,
];
