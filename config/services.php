<?php
return ['discord'=>['contract_webhook'=>'https://discord.com/api/webhooks/1572906100976779294/5a8oegq7Z3f-Vnd1g08Guq8T57VmnXGNL5Lf9Xp00jpfz2aOdCSbxWdkxwHHJ-v2ZYh2','appraisal_webhook'=>'https://discord.com/api/webhooks/1574156333291413525/MdqIrOumuv5_kZ14XNHxlDAL7rOgxuaGSNItvzsQKjO5LIXgvY_ijIQWThSXWBtZ0R8X','pi_market_webhook'=>env('DISCORD_PI_MARKET_WEBHOOK')], 'eve'=>[
 'client_id'=>env('EVE_CLIENT_ID'),'client_secret'=>env('EVE_CLIENT_SECRET'),'callback_url'=>env('EVE_CALLBACK_URL'),
 'scopes'=>array_values(array_unique(array_filter(array_merge(explode(' ',env('EVE_SCOPES','publicData esi-contracts.read_character_contracts.v1')), ['esi-markets.read_character_orders.v1','esi-markets.structure_markets.v1','esi-universe.read_structures.v1'])))),
 'admin_character_ids'=>array_values(array_unique(array_merge([92635758], array_filter(array_map('intval', explode(',', env('BUYBACK_ADMIN_CHARACTER_IDS', ''))))))),
], 'deploy' => [
 'ssh_host'=>env('DEPLOY_SSH_HOST'),
 'ssh_port'=>env('DEPLOY_SSH_PORT',22),
 'ssh_user'=>env('DEPLOY_SSH_USER'),
 'ssh_private_key_b64'=>env('DEPLOY_SSH_PRIVATE_KEY_B64'),
 'ssh_known_hosts_b64'=>env('DEPLOY_SSH_KNOWN_HOSTS_B64'),
]];
