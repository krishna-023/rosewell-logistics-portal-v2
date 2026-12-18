<?php

return [
    'attachments_disk' => env('MESSAGING_ATTACHMENTS_DISK', 'driver_messages'),
    'max_attachment_kb' => (int) env('MESSAGING_MAX_ATTACHMENT_KB', 20480),
];
