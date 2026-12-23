<?php

return [

    /*
    | Limits for form schemas. They keep a single form small enough to render,
    | validate and export quickly on shared hosting.
    */
    'max_fields' => 50,
    'max_options' => 50,
    'max_label_length' => 200,
    'max_help_length' => 500,
    'max_text_length' => 5000,
    'default_text_length' => 1000,

    /*
    | Public submissions. The nonce issued with the form is valid for this many
    | minutes; a visitor who waits longer is asked to reload.
    */
    'nonce_ttl_minutes' => 180,
    'submissions_per_minute' => 10,
    'max_payload_kilobytes' => 64,

    // Retention choices offered in form settings, in days. Null keeps responses until deleted.
    'retention_choices' => [null, 30, 90, 180, 365, 730],
    'max_embed_origins' => 10,

    /*
    | File upload fields. Visitors' files are stored privately and only
    | managers of the workspace can download them. The kinds below are the
    | only ones a form can accept; each extension must match the content.
    */
    'uploads' => [
        'max_file_fields' => 5,
        'default_megabytes' => 5,
        'max_megabytes' => 10,
        // Total size of all form files one workspace may hold.
        'workspace_quota_megabytes' => 1024,
        'kinds' => [
            'pdf' => ['label' => 'PDF', 'types' => ['pdf' => ['application/pdf']]],
            'image' => ['label' => 'Images (PNG, JPEG, GIF, WebP)', 'types' => [
                'png' => ['image/png'],
                'jpg' => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'gif' => ['image/gif'],
                'webp' => ['image/webp'],
            ]],
            'text' => ['label' => 'Plain text and CSV', 'types' => [
                'txt' => ['text/plain'],
                'csv' => ['text/plain', 'text/csv', 'application/csv'],
            ]],
        ],
    ],

    /*
    | Webhooks: a signed POST to each of a form's endpoints for every new
    | response. Failed deliveries are retried after these delays (minutes),
    | then marked failed and can be retried by hand.
    */
    'webhooks' => [
        'max_per_form' => 3,
        'timeout_seconds' => 5,
        'connect_timeout_seconds' => 3,
        'retry_minutes' => [1, 5, 15, 60, 180],
        'allowed_ports' => [443, 8443],
        // Plain http and private network addresses are refused unless turned on for local testing.
        'allow_http' => (bool) env('FORMKIT_WEBHOOKS_ALLOW_HTTP', false),
        'allow_private_networks' => (bool) env('FORMKIT_WEBHOOKS_ALLOW_PRIVATE', false),
        // Delivery log rows are removed after this many days.
        'log_days' => 30,
    ],

];
