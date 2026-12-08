# Deployment

Target path: `/opt/buyback`. The production stack uses separate application, web-server, and worker images. All services continue to share the existing MariaDB, Redis, and persistent storage volumes.

## Website-only deployment

Run `bash deploy-website.sh` or use **Deploy Website** in Site Admin.

- Pulls the latest `main`.
- Builds only `app` and `web`.
- Runs Laravel database migrations and worker-list synchronization using the application image.
- Restarts only the website application and Nginx containers.
- Does not rebuild or restart workers.
- Does not recreate the database or Redis volumes.

## Worker-only deployment

Run `bash deploy-workers.sh all` or use **Deploy All Workers** in Site Admin.

To update one worker, pass its Compose service name, for example:

```bash
bash deploy-workers.sh worker_pi
bash deploy-workers.sh worker_general
bash deploy-workers.sh worker_ore
bash deploy-workers.sh worker_npc_price
bash deploy-workers.sh worker_pi_market
```

Supported targets are `worker`, `worker_pi`, `worker_general`, `worker_ore`, `worker_npc_price`, `worker_4`, `worker_pi_market`, and `scheduler`.

- Builds the isolated `buyback-worker` image.
- Restarts only the selected worker service(s).
- Does not rebuild or restart the website.
- Does not run migrations; deploy website/database changes first when a worker change depends on a new schema.

All worker services use the same worker image, but targeted deployment only recreates the selected service. Other worker containers continue running their existing image until they are selected for deployment.

## Discord moderation bot

The bot runs as its own `discord_bot` Compose service. It does not restart the website or existing workers.

1. Create a Discord application in the Discord Developer Portal, add a Bot user, and copy its token directly into the server's `/opt/buyback/.env` as `DISCORD_BOT_TOKEN=...`. Never commit the token or paste it into chat.
2. Invite the bot to the server with the `bot` and `applications.commands` scopes. Grant it **View Channels**, **Read Message History**, and **Manage Messages** in channels it should moderate. Administrator permission is required for the moderation slash commands.
3. Use **Deploy Discord Bot** in Site Admin, or run `bash deploy-discord-bot.sh`.

Commands:
- `/clear amount:` deletes up to 1,000 recent messages.
- `/clear_user member: amount:` deletes recent messages from one member.
- `/clear_all` asks for an explicit confirmation before clearing the current channel's history. Messages older than 14 days are deleted individually; large channels may take time and remain subject to Discord rate limits.
- `/price item:` looks up the exact published item name and returns the current Buyback per-unit payout and payout percentage. The returned Buyback price applies the existing market source, item-specific payout rule, and the 350 ISK/m³ shipping deduction for one unit. An unrecognized name returns **Please revise item name.**

The bot reads the Buyback MariaDB catalog, payout rules, market depth settings, and current price snapshots. Its code performs lookup queries only; it does not write to Buyback tables. Existing webhook notifications remain unchanged.

## Full deployment

Run `bash deploy.sh` or use **Full Deployment** in Site Admin. This remains available for coordinated changes that affect both website and workers.

## Data safety

The database and Redis are separate Compose services with persistent named volumes. These deployment scripts do not delete volumes or reset application data. Database schema updates are applied through Laravel migrations.

## First-time setup

1. Clone `https://github.com/bfkerfien/buyback.git` into `/opt/buyback`.
2. Create `.env` from `.env.example` and configure unique application/session secrets and strong database passwords.
3. Set `BUYBACK_DOMAIN` and `APP_URL` to the chosen hostname.
4. Confirm the external Docker network used by Traefik is named `traefik`.
5. Configure the EVE developer application callback to the exact public callback URL and keep credentials only in `.env`.
6. Run the full `deploy.sh` once to build the images, initialize services, apply migrations, and configure the restricted deployment-button SSH connection.
