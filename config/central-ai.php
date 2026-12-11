<?php

return [
    // Base URL of your Central AI gateway, including /api/v1.
    'url' => env('CENTRAL_AI_URL'),

    // The API token of this client (cai_live_…, cai_stag_… or cai_dev_…).
    'token' => env('CENTRAL_AI_TOKEN'),

    // The client's webhook secret, used to verify X-CAI-Signature.
    'webhook_secret' => env('CENTRAL_AI_WEBHOOK_SECRET'),

    // Seconds per HTTP request. With "wait", the wait time is added on top.
    'timeout' => (int) env('CENTRAL_AI_TIMEOUT', 30),
];
