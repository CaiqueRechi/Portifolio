<?php

return [
    'route_prefix' => env('PROSPECTING_ROUTE_PREFIX', 'api/prospecting/v1'),

    'middleware' => ['web', 'auth', 'active', 'verified'],

    'read_middleware' => ['access:prospecting.view'],

    'write_middleware' => ['access:prospecting.manage'],

    'user_model' => env('PROSPECTING_USER_MODEL', 'App\\Models\\User'),

    'enabled' => env('PROSPECTING_ENABLED', true),

    'limits' => [
        'daily_discovery' => (int) env('PROSPECTING_DAILY_DISCOVERY_LIMIT', 80),
        'batch_size' => (int) env('PROSPECTING_BATCH_SIZE', 20),
        'http_timeout_seconds' => 10,
        'max_links_per_audit' => 20,
    ],

    'thresholds' => [
        'minimum_ai_score' => (int) env('PROSPECTING_MIN_AI_SCORE', 65),
        'minimum_queue_score' => (int) env('PROSPECTING_MIN_QUEUE_SCORE', 45),
    ],

    'crawler' => [
        'user_agent' => env('PROSPECTING_USER_AGENT', 'RECHI Prospect Bot/1.0 (+https://rechi.net.br)'),
    ],

    'scheduler' => [
        'discovery_time' => env('PROSPECTING_DISCOVERY_TIME', '08:00'),
    ],

    'providers' => [
        'manual_seed' => [
            'enabled' => false,
        ],
        'openstreetmap' => [
            'enabled' => true,
            'nominatim_url' => env('OPENSTREETMAP_NOMINATIM_URL', 'https://nominatim.openstreetmap.org/search'),
            'overpass_url' => env('OPENSTREETMAP_OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
            'timeout_seconds' => (int) env('OPENSTREETMAP_TIMEOUT_SECONDS', 25),
            'tag_mappings' => [
                'logística' => [['key' => 'office', 'value' => 'logistics']],
                'logistica' => [['key' => 'office', 'value' => 'logistics']],
                'transportadora' => [['key' => 'office', 'value' => 'logistics']],
                'transporte' => [['key' => 'office', 'value' => 'logistics']],
                'indústria' => [['key' => 'industrial', 'value' => null], ['key' => 'man_made', 'value' => 'works']],
                'industria' => [['key' => 'industrial', 'value' => null], ['key' => 'man_made', 'value' => 'works']],
                'industrial' => [['key' => 'industrial', 'value' => null], ['key' => 'man_made', 'value' => 'works']],
            ],
        ],
        'google_places' => [
            'enabled' => false,
            'api_key' => env('GOOGLE_PLACES_API_KEY'),
            'fields' => ['places.id', 'places.displayName', 'places.formattedAddress', 'places.websiteUri', 'places.nationalPhoneNumber', 'places.types'],
        ],
    ],

    'score_rules' => [
        'site_offline' => ['weight' => 50, 'category' => 'technical'],
        'http_5xx' => ['weight' => 50, 'category' => 'technical'],
        'broken_contact_form' => ['weight' => 40, 'category' => 'technical'],
        'portal_or_login_detected' => ['weight' => 30, 'category' => 'commercial'],
        'low_mobile_performance' => ['weight' => 25, 'category' => 'technical'],
        'mobile_problem' => ['weight' => 25, 'category' => 'technical'],
        'digital_agency' => ['weight' => 25, 'category' => 'profile'],
        'b2b_industry_or_logistics' => ['weight' => 20, 'category' => 'profile'],
        'broken_links' => ['weight' => 15, 'category' => 'technical'],
        'pdf_catalog_or_process' => ['weight' => 15, 'category' => 'opportunity'],
        'owned_website' => ['weight' => 10, 'category' => 'profile'],
    ],
];
