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

];
