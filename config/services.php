<?php

return [
    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'sms_from' => env('TWILIO_SMS_FROM'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
        'whatsapp_content_sid' => env('TWILIO_WHATSAPP_CONTENT_SID'),
    ],
    'google_sheets' => [
        'spreadsheet_id' => env('GOOGLE_SHEETS_SPREADSHEET_ID'),
        'range' => env('GOOGLE_SHEETS_RANGE', 'Dispatch!A1:O'),
        'credentials' => env('GOOGLE_SHEETS_CREDENTIALS', 'storage/app/google/service-account.json'),
        'url' => env('GOOGLE_SHEETS_URL'),
    ],
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'service_account_base64' => env('FIREBASE_SERVICE_ACCOUNT_BASE64'),
        'web' => [
            'api_key' => env('FIREBASE_WEB_API_KEY'),
            'auth_domain' => env('FIREBASE_AUTH_DOMAIN'),
            'project_id' => env('FIREBASE_PROJECT_ID'),
            'messaging_sender_id' => env('FIREBASE_MESSAGING_SENDER_ID'),
            'app_id' => env('FIREBASE_APP_ID'),
            'vapid_key' => env('FIREBASE_VAPID_KEY'),
        ],
    ],
];
