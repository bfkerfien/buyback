# EveBuyback

Standalone EVE Online buyback platform. Independent of SeAT and /opt/rigauth. LP Exchange is explicitly excluded.

## Included in this release

- EVE SSO login, secure state validation, multi-character linking, and encrypted access/refresh tokens.
- Member/admin roles, active-account enforcement, and administrator bootstrap by EVE character ID.
- Public inventory appraisal with shareable quotes and current Jita market prices.
- Audit log, PHP-FPM, Nginx, MariaDB 11.4, Redis 7, Docker Compose, and Traefik deployment.

## Configure EVE SSO

Create an EVE application and register this exact callback URL:

\`https://evebb.icu/auth/eve/callback\`

Configure these values in \`.env\`:
- \`EVE_CLIENT_ID\` and \`EVE_CLIENT_SECRET\`
- \`EVE_CALLBACK_URL\` matching the registered callback exactly
- \`EVE_SCOPES="publicData esi-contracts.read_character_contracts.v1"\`
- \`BUYBACK_ADMIN_CHARACTER_IDS\` as comma-separated EVE character IDs that you control
- \`EVE_USER_AGENT\` with a real contact address

The configured administrator character receives the admin role when it first signs in. A signed-in user can link additional characters by selecting **Link another character** on the dashboard. A character already linked to a different account cannot be claimed.

## Server deployment

Prerequisites: Docker Engine with Compose v2, an existing external Docker network named \`traefik\`, DNS pointing your hostname at the server, and a Traefik HTTPS entrypoint named \`websecure\` with certificate resolver \`letsencrypt\`.

1. Clone \`https://github.com/bfkerfien/buyback.git\` into \`/opt/buyback\`.
2. Copy \`.env.example\` to \`.env\`.
3. Set \`APP_URL\`, \`BUYBACK_DOMAIN\`, \`DB_PASSWORD\`, \`DB_ROOT_PASSWORD\`, EVE SSO values, admin character ID, and EVE User-Agent contact. Use unique random database passwords. Leave \`APP_KEY=\` blank; the deployment script generates and saves it.
4. Ensure the EVE developer application callback matches \`EVE_CALLBACK_URL\`.
5. Run the deployment script. It switches to main and fast-forward pulls its configured upstream before deploying:

\`\`\`bash
bash /opt/buyback/deploy.sh
\`\`\`

The script validates required production settings, checks the Traefik network, builds the PHP-FPM and Nginx images, starts MariaDB and Redis, generates an APP_KEY if missing, starts the services with **one general queue worker**, a dedicated **worker_pi** that reads enabled type IDs from `worker_pi` every 10 minutes, a dedicated **worker_general** that reads enabled type IDs from `worker_general` every 20 minutes, a dedicated **worker_ore** that reads asteroid ore, moon ore, ice, mineral, and ice-refining product IDs from `worker_ore` every 5 minutes, a dedicated **worker_4** for on-demand PI Lucrativity lookups, and the separate Laravel scheduler. worker_ore refreshes depth-specific Jita buy prices for refining inputs, calculates per-unit refined ore/ice values using the 90.628% maximum-yield refining profile, and writes them to `market_price_current` under the separate `worker-ore-refined-value` source. Refining-input mineral and ice-product prices use depth-specific ESI Jita buy observations. The appraisal engine reads the worker-produced ore/ice value, applies `appraisal_payout_rules`, deducts shipping at 350 ISK/m³, and multiplies by the appraised quantity; it performs no refining calculations. All workers use `market_order_depth` for their market-price refreshes. The deployment script applies migrations and synchronizes worker lists before starting services; it does not delete volumes or reset the database. Verify `worker_pi`, `worker_general`, `worker_ore`, `worker_4`, and `scheduler` with `docker compose ps`.

The admin **Admin Tools → Deploy from main** button starts this same deployment script over SSH and reports its progress. You can leave the page; the host-side process continues while the app restarts. During the first normal deployment after this feature is added, `deploy.sh` creates a dedicated Ed25519 key, adds it to the current deployment user's `authorized_keys` with a forced command that permits only deployment start/status requests, and writes the private key and pinned host key to the ignored, mode-600 `.deploy.env` file. Only the app container receives those credentials. The Compose host-gateway address must be able to reach the server's SSH service on the detected port. If SSH setup is unavailable, the normal deployment still completes and the button reports that it is not configured; it never opens a general shell or accepts a command from the webpage.

## Discord notifications for My Eve Online contracts

The admin-only Discord Alerts page configures an incoming-contract webhook for the linked personal EVE character named exactly My Eve Online. Link that character to the Buyback account and authorize the ESI scope esi-contracts.read_character_contracts.v1. The scheduler checks the character contracts ESI endpoint every two minutes and notifies only for contracts assigned directly to that character. Corporation contract endpoints are not used. Existing contracts issued before the webhook was enabled are treated as baseline history and do not generate a burst of old notifications. The webhook URL is encrypted in the database; it is never written to Git or displayed after saving.

Create a Discord channel incoming webhook, save its URL on the Discord Alerts page, and use Send test notification to verify delivery. Re-authorize My Eve Online through Link characters if the page reports that the contracts scope is missing.

## Load EVE item types and Jita prices

Place the CCP SDE JSONL \`types.jsonl\` file at \`/opt/buyback/data/types.jsonl\` on the server. The \`data/\` directory is deliberately excluded from Git and Docker build context. Then run:

\`\`\`bash
cd /opt/buyback
docker compose exec app php artisan buyback:repair-catalog /var/www/html/data
docker compose exec app php artisan buyback:import-type-materials /var/www/html/data/typeMaterials.jsonl
docker compose exec app php artisan buyback:refresh-jita-prices --all
\`\`\`

All ESI calls send the configured \`X-Compatibility-Date\` and \`User-Agent\` headers. Update the compatibility date only after reviewing and testing ESI changes.

The admin-only Ore Refining page at `/ore-values` compares regular asteroid ore Jita 4-4 buy prices against CCP SDE mineral outputs using the fixed Tatara profile shown on the page. Mission/NPE-only ore variants are excluded. The page also values 1,000 units of every published Planetary Commodity and adds that PI basket to the ore basket total. Its admin-only PI profitability section has P2, P3, and P4 tabs, using the CCP `planetSchematics.jsonl` recipes and Jita buy prices for each recipe input and output. Import and export tax percentages are configurable and saved in the database.

The admin-only **PI Lucrativity** page lists every published P1 commodity and its best Jita IV - Moon 4 buy and sell prices, total remaining buy and sell order volume at that station, and the latest Forge region-wide daily traded volume reported by ESI. Color-coded planet initials show which planet types can produce each P1 commodity; the mapping follows the [planet resource distribution table](https://wiki.eveuniversity.org/Planets#Resource_distribution_by_planet_type). Press **Refresh P1 market data** to queue a fresh lookup on `worker_4`; the table updates in place and sorts by highest buy price first. Click a P1 row to see its P1 recipe ingredients, P2 output quantity, and a per-run comparison of selling the selected P1 versus buying the other P1 ingredients at Jita sell prices and selling the finished P2 at Jita buy prices. The comparison shows its market-price assumptions and excludes taxes and fees. Verify `worker_4` with `docker compose ps` if a refresh remains queued.

The bulk market refresh reads The Forge market order pages and only uses orders located at Jita IV - Moon 4 - Caldari Navy Assembly Plant (station ID 60003760). It stores the best buy and sell observations for each item found there. You can refresh prices again with the same command when needed. The app will report an item as unpriced if there is no current Jita 4-4 buy/sell order for it.

**Automatic refresh:** `worker_pi` reads enabled rows from `worker_pi` every 10 minutes. `worker_general` reads enabled rows from `worker_general` every 20 minutes; newly appraised types are added unless assigned to `worker_pi` or `worker_ore`. `worker_ore` reads published asteroid ores, moon ores, ice, compressed variants, the eight minerals, all four isotopes, Liquid Ozone, Heavy Water, and Strontium Clathrates from `worker_ore` every 5 minutes. It refreshes depth-specific Jita buy prices for recipe outputs and calculates per-unit refined ore/ice values using the 90.628% maximum-yield refining profile, and writes those values to `market_price_current` under the separate `worker-ore-refined-value` source. Mineral and ice-product inputs retain their depth-specific ESI Jita buy-price rows. The appraisal engine reads the worker-produced ore/ice value, applies `appraisal_payout_rules`, deducts shipping at 350 ISK/m³, and multiplies by the appraised quantity; it does not calculate refining yields or mineral values. All workers use `market_order_depth` for their market-price refreshes. PI Lucrativity queries run on `worker_4` only when an admin presses its refresh button. The Laravel `scheduler` continues to handle the separate two-hour ship-price refresh and two-minute personal-contract notification check. Confirm `worker_pi`, `worker_general`, `worker_ore`, `worker_4`, and `scheduler` with `docker compose ps`.

To refresh only selected types manually:

\`\`\`bash
docker compose exec app php artisan buyback:refresh-jita-prices 34 35 36
\`\`\`

Check the service at \`https://YOUR-BUYBACK-HOST/health\`. Sign in using the configured admin EVE character, then manage buyback settings from the dashboard.

For code updates after initial deployment:

\`\`\`bash
bash /opt/buyback/deploy.sh
\`\`\`

## Operational boundaries

The app does not create EVE contracts or transfer ISK. Corporation asset verification, automated wallet transfers, and public payout publication are not implemented.

All OAuth tokens are encrypted at rest using Laravel \`APP_KEY\`. Keep \`.env\`, EVE client secrets, database passwords, and tokens off GitHub. The repository may be public.


## PI Market monitor

The admin **PI Market** page monitors P1–P4 planetary commodities in BKG-Q2, AH-B84, and 3T7-M8. It displays the best buy and sell prices for each system; clicking a price opens the matching side of the order book with order locations, volumes, and timestamps.

The monitor uses its own `worker_pi_market` queue worker and scans every five minutes. It does not run on or consume jobs from the existing PI price worker, general worker, ore worker, or Worker 4. The daily missing-buy-order Discord report is scheduled for 09:00 UTC. Outbid alerts are transition-based: an unchanged outbid state is not repeatedly sent.

### EVE SSO authorization

Both **My Eve Online** and **Turaneau** must be linked to the same Buyback account and re-authorized with these scopes:

- `esi-markets.read_character_orders.v1`
- `esi-markets.structure_markets.v1`
- `esi-universe.read_structures.v1`

The EVE scope configuration always adds these scopes to the existing `EVE_SCOPES` value. After deployment, use **Link characters** while signed into the Buyback admin account and authorize each character again.

CCP does not expose a public endpoint that enumerates every player structure in a solar system. Structure order books can only be read for structures visible to at least one of the linked characters. The monitor labels a system partial when either character, its required scopes, or any accessible structure market cannot be read. Partial/stale data is not used to claim that an item has no buy order or to send an outbid alert.

### Discord

Set `DISCORD_PI_MARKET_WEBHOOK` to use a separate Discord channel for PI market alerts. If it is unset, the existing contract-notification webhook is used. The daily report is sent once per UTC date.

### Deployment

After deploying the branch:

1. Run `php artisan migrate --force`.
2. Run `php artisan buyback:sync-worker-type-lists` so `worker_pi` contains the current PI schematic inputs and outputs.
3. Re-authorize **My Eve Online** and **Turaneau** through EVE SSO.
4. Ensure the `worker_pi_market` and `scheduler` Compose services are running.
5. Queue an initial scan with `php artisan buyback:monitor-pi-markets` and open `/admin/pi-market` after the queue finishes.

The scan is subject to CCP ESI cache intervals and API access. An order book may therefore be several minutes behind the live client market.
