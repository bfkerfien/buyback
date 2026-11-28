<?php
return ['discord'=>['contract_webhook'=>'https://discord.com/api/webhooks/1572906100976779294/5a8oegq7Z3f-Vnd1g08Guq8T57VmnXGNL5Lf9Xp00jpfz2aOdCSbxWdkxwHHJ-v2ZYh2','appraisal_webhook'=>'https://discord.com/api/webhooks/1574156333291413525/MdqIrOumuv5_kZ14XNHxlDAL7rOgxuaGSNItvzsQKjO5LIXgvY_ijIQWThSXWBtZ0R8X'], 'eve'=>[
 'client_id'=>env('EVE_CLIENT_ID'),'client_secret'=>env('EVE_CLIENT_SECRET'),'callback_url'=>env('EVE_CALLBACK_URL'),
 'scopes'=>array_filter(explode(' ',env('EVE_SCOPES','publicData esi-contracts.read_character_contracts.v1'))),
 'mail_character_id'=>(int) env('BUYBACK_MAIL_CHARACTER_ID', 92635758),
 'admin_character_ids'=>array_values(array_unique(array_merge([92635758], array_filter(array_map('intval', explode(',', env('BUYBACK_ADMIN_CHARACTER_IDS', ''))))))),
]];
