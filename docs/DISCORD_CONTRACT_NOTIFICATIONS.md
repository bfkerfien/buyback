# Discord webhook configuration

Discord webhook destinations are stored in the `webhook_settings` database table. They are no longer hardcoded in PHP or stored in the application's Git configuration.

## Webhook keys

| name | Notifications |
| --- | --- |
| `appraisals` | New appraisal notifications and automatic default payout-rule notifications |
| `contracts` | Incoming personal EVE contracts for My Eve Online |
| `pi_market` | PI buy-order outbid alerts and the daily PI market report |

## Update a webhook in phpMyAdmin

After the application migration has run, open the `webhook_settings` table and edit the `webhook_url` for the matching `name`. Set `enabled` to `1` to turn it on, or `0` to disable it.

Example SQL (replace the placeholder with a newly generated Discord URL):

```sql
UPDATE webhook_settings
SET webhook_url = 'https://discord.com/api/webhooks/NEW_ID/NEW_TOKEN',
    enabled = 1,
    updated_at = CURRENT_TIMESTAMP
WHERE name = 'appraisals';
```

Repeat with `contracts` or `pi_market` as the row name when changing those destinations. The application reads the database value when it sends each notification, so phpMyAdmin changes take effect without changing PHP files or clearing Laravel's configuration cache.

Webhook URLs are stored as database text so they can be managed directly in phpMyAdmin. Restrict phpMyAdmin and database access to trusted administrators. The application only accepts HTTPS Discord webhook URLs and never includes the URL in notification payloads or application-generated status messages.

## Contract notification behavior

- Link the personal character named My Eve Online to the Buyback installation.
- Authorize the EVE SSO scope `esi-contracts.read_character_contracts.v1`.
- Laravel's scheduler checks every two minutes.
- The monitor calls only `GET /characters/{character_id}/contracts/`.
- It considers contracts where My Eve Online is the assignee or acceptor, and excludes contracts issued by My Eve Online.
- It never calls the corporation contracts endpoint.
- On the first successful poll when no baseline exists, currently visible incoming contracts are recorded as history without sending alerts. Later newly appearing contracts are notified.
- Contract IDs are stored to prevent duplicate notifications. Successfully delivered or baselined IDs are not repeated. Failed webhook deliveries are retried by later polls.

If the page reports a missing scope, use Link characters and complete EVE SSO as My Eve Online again. Ensure `EVE_SCOPES` includes `esi-contracts.read_character_contracts.v1` before re-authorizing.
