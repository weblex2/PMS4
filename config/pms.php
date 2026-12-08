<?php

return [
    'house_db_prefix' => env('PMS_HOUSE_DB_PREFIX', 'pms_house_'),
    'auto_provision' => (bool) env('PMS_AUTO_PROVISION', true),
    // Aufrufe je Token und Minute (REST und MCP gemeinsam).
    'api_rate_limit' => (int) env('PMS_API_RATE_LIMIT', 120),
];
