<?php
return [
    'dispatch_schedule_fallback'=>env('NOTIFICATION_DISPATCH_SCHEDULE_FALLBACK',true),
    'pusher' => [
        'enabled' => env('NOTIFICATION_PUSHER_ENABLED', false),
        'app_id' => env('PUSHER_APP_ID'), 'key' => env('PUSHER_APP_KEY'),
        'secret' => env('PUSHER_APP_SECRET'), 'cluster' => env('PUSHER_APP_CLUSTER', 'ap2'),
    ],
    'web_push' => [
        'enabled' => env('NOTIFICATION_WEB_PUSH_ENABLED', false),
        'public_key' => env('VAPID_PUBLIC_KEY'), 'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT'),
    ],
    'email' => ['enabled' => env('NOTIFICATION_EMAIL_ENABLED', false)],
    'mobile_push' => ['enabled'=>env('NOTIFICATION_MOBILE_PUSH_ENABLED',false),'project_id'=>env('FCM_PROJECT_ID'),'credentials'=>env('GOOGLE_APPLICATION_CREDENTIALS')],
    'phone'=>[
        'optout_webhook_enabled'=>env('NOTIFICATION_TWILIO_OPTOUT_ENABLED',false),
        'optout_webhook_url'=>env('NOTIFICATION_TWILIO_OPTOUT_URL'),
        'auth_token'=>env('TWILIO_AUTH_TOKEN'),
        'status_monitor_enabled'=>env('NOTIFICATION_PROVIDER_STATUS_ENABLED',false),
        'verify_enabled'=>env('NOTIFICATION_PHONE_VERIFY_ENABLED',false),
        'sms_enabled'=>env('NOTIFICATION_SMS_ENABLED',false),
        'whatsapp_enabled'=>env('NOTIFICATION_WHATSAPP_ENABLED',false),
        'account_sid'=>env('TWILIO_ACCOUNT_SID'), 'api_key_sid'=>env('TWILIO_API_KEY_SID'), 'api_key_secret'=>env('TWILIO_API_KEY_SECRET'),
        'verify_service_sid'=>env('TWILIO_VERIFY_SERVICE_SID'), 'sms_service_sid'=>env('TWILIO_SMS_MESSAGING_SERVICE_SID'),
        'whatsapp_service_sid'=>env('TWILIO_WHATSAPP_MESSAGING_SERVICE_SID'),'whatsapp_from'=>env('TWILIO_WHATSAPP_FROM'),'whatsapp_content_sid'=>env('TWILIO_WHATSAPP_CONTENT_SID'),
        'allowed_prefixes'=>env('NOTIFICATION_PHONE_ALLOWED_PREFIXES','+8801'),
        'daily_verification_limit'=>env('NOTIFICATION_PHONE_DAILY_OTP_LIMIT',100),'daily_message_limit'=>env('NOTIFICATION_PHONE_DAILY_MESSAGE_LIMIT',500),
    ],
];
