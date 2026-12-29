<?php

return [
    'priority' => env('PRIORITY_QUEUES', false),
    'cache_seconds' => max(0, min(300, (int) env('ADMIN_INSIGHTS_CACHE_SECONDS', 0))),
    'backups' => [
        'enabled' => env('DATABASE_BACKUPS_ENABLED', false),
        'credentials' => env('BACKUP_MYSQL_OPTIONS'),
        'certificate' => env('BACKUP_PUBLIC_CERTIFICATE'),
        'directory' => env('BACKUP_DIRECTORY'),
    ],
];
