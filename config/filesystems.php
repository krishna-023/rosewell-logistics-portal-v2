<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),
    'disks' => [
        'local' => ['driver' => 'local', 'root' => storage_path('app/private'), 'serve' => true, 'throw' => false, 'report' => false],
        'public' => ['driver' => 'local', 'root' => storage_path('app/public'), 'url' => env('APP_URL').'/storage', 'visibility' => 'public', 'throw' => false, 'report' => false],
        // Private driver-message attachments. On Render, mount a persistent disk and set MESSAGING_ATTACHMENTS_ROOT.
        'driver_messages' => ['driver' => 'local', 'root' => env('MESSAGING_ATTACHMENTS_ROOT', storage_path('app/private/messages')), 'visibility' => 'private', 'throw' => true, 'report' => false],
    ],
    'links' => [public_path('storage') => storage_path('app/public')],
];
