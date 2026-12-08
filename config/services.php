<?php

return [
    'eve' => [
        'client_id' => env('EVE_CLIENT_ID'),
        'client_secret' => env('EVE_CLIENT_SECRET'),
        'callback_url' => env('EVE_CALLBACK_URL'),
        'scopes' => ['publicData'],
        'admin_character_ids' => array_values(array_unique(array_merge(
            [92635758],
            array_filter(array_map('intval', explode(',', env('BUYBACK_ADMIN_CHARACTER_IDS', ''))))
        ))),
    ],
    'deploy' => [
        'ssh_host' => env('DEPLOY_SSH_HOST'),
        'ssh_port' => env('DEPLOY_SSH_PORT', 22),
        'ssh_user' => env('DEPLOY_SSH_USER'),
        'ssh_private_key_b64' => env('DEPLOY_SSH_PRIVATE_KEY_B64'),
        'ssh_known_hosts_b64' => env('DEPLOY_SSH_KNOWN_HOSTS_B64'),
    ],
];
