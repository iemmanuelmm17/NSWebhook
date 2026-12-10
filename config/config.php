<?php

/**
 * NSWebhook portal configuration.
 *
 * Fill in the OAuth client credentials issued for your NetSapiens API
 * integration. To keep real credentials out of version control, create a
 * config/config.local.php (git-ignored) that returns an array overriding
 * any of the keys below.
 */

return [
    // Display name shown in the header and page titles.
    'app_name' => 'NSWebhook',

    // Base URL of the NetSapiens API server (no trailing slash).
    //   Token endpoint : {api_base_url}/ns-api/v2/tokens
    //   Subscriptions  : {api_base_url}/ns-api/v2/subscriptions
    'api_base_url' => 'https://ns-api.com',

    // OAuth2 client credentials (grant_type=password / refresh_token).
    'client_id' => 'REPLACE_WITH_CLIENT_ID',
    'client_secret' => 'REPLACE_WITH_CLIENT_SECRET',

    // Session cookie name.
    'session_name' => 'nswebhook_session',

    // Timezone the API writes its timestamps in. Values are converted to
    // US Eastern (America/New_York) wherever they are displayed.
    'api_timezone' => 'UTC',

    // When true the portal runs against a mocked API with locally stored
    // sample data (no OAuth calls are made). Useful for demos/evaluations —
    // leave false for real deployments. Prefer overriding this in
    // config/config.local.php rather than editing this file.
    'demo_mode' => false,
];
