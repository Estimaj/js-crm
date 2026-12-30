<?php

return [
    // Whether each Staff request is recorded as an Activity entry (ADR 0012). On unless the server's .env says false.
    'enabled' => (bool) env('ACTIVITY_LOG_ENABLED', true),
];
