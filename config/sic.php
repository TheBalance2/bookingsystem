<?php

return [
    'default_admin_email' => env('SIC_DEFAULT_ADMIN_EMAIL', 'admin@sic.edu.ph'),
    'default_admin_password' => env('SIC_DEFAULT_ADMIN_PASSWORD', 'Admin@1234'),
    'default_fic_email' => env('SIC_DEFAULT_FIC_EMAIL', 'fic@sic.edu.ph'),
    'default_fic_password' => env('SIC_DEFAULT_FIC_PASSWORD', 'Fic@1234'),
    'default_requester_internal_email' => env('SIC_DEFAULT_INTERNAL_REQUESTER_EMAIL', 'requester.internal@sic.edu.ph'),
    'default_requester_internal_password' => env(
        'SIC_DEFAULT_INTERNAL_REQUESTER_PASSWORD',
        env('SIC_DEFAULT_REQUESTER_PASSWORD', 'Requester@1234')
    ),
    'default_requester_external_email' => env('SIC_DEFAULT_EXTERNAL_REQUESTER_EMAIL', 'requester.external@example.com'),
    'default_requester_external_password' => env(
        'SIC_DEFAULT_EXTERNAL_REQUESTER_PASSWORD',
        env('SIC_DEFAULT_REQUESTER_PASSWORD', 'Requester@1234')
    ),
    'default_requester_password' => env('SIC_DEFAULT_REQUESTER_PASSWORD', 'Requester@1234'),
];
