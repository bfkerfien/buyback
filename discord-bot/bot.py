import asyncio
import logging
import os

import pymysql

import discord
from discord import app_commands
from discord.ext import commands


logging.basicConfig(
    level=os.getenv("LOG_LEVEL", "INFO").upper(),
    format="%(asctime)s %(levelname)s %(name)s: %(message)s",
)
log = logging.getLogger("buyback-discord-bot")

TOKEN = os.getenv("DISCORD_BOT_TOKEN", "").strip()
if not TOKEN:
    raise SystemExit("DISCORD_BOT_TOKEN is required. Set it in the server .env file.")

intents = discord.Intents.none()
intents.guilds = True
bot = commands.Bot(command_prefix=commands.when_mentioned, intents=intents)


def require_admin():
    return app_commands.checks.has_permissions(administrator=True)


async def ensure_bot_channel_permissions(interaction: discord.Interaction) -> bool:
    if interaction.guild is None or not isinstance(interaction.channel, discord.TextChannel):
        await interaction.response.send_message(
            "This command can only be used in a server text channel.",
            ephemeral=True,
        )
        return False

    permissions = interaction.channel.permissions_for(interaction.guild.me)
    if not permissions.manage_messages or not permissions.read_message_history:
        await interaction.response.send_message(
            "I need **Manage Messages** and **Read Message History** in this channel.",
            ephemeral=True,
        )
        return False
    return True


async def purge_messages(
    interaction: discord.Interaction,
    *,
    limit: int | None,
    author: discord.abc.User | None = None,
) -> int:
    channel = interaction.channel
    if not isinstance(channel, discord.TextChannel):
        raise RuntimeError("This command requires a server text channel.")

    def matches(message: discord.Message) -> bool:
        return author is None or message.author.id == author.id

    deleted = await channel.purge(
        limit=limit,
        check=matches,
        bulk=True,
        reason=f"Discord moderation command by {interaction.user} ({interaction.user.id})",
    )
    return len(deleted)


class ClearAllConfirmation(discord.ui.View):
    def __init__(self, requester_id: int, channel_id: int):
        super().__init__(timeout=60)
        self.requester_id = requester_id
        self.channel_id = channel_id
        self.message: discord.InteractionMessage | None = None

    async def interaction_check(self, interaction: discord.Interaction) -> bool:
        if interaction.user.id != self.requester_id or interaction.channel_id != self.channel_id:
            await interaction.response.send_message(
                "Only the administrator who requested this confirmation can use it.",
                ephemeral=True,
            )
            return False
        if not interaction.user.guild_permissions.administrator:
            await interaction.response.send_message(
                "Administrator permission is required.",
                ephemeral=True,
            )
            return False
        return True

    @discord.ui.button(
        label="Permanently clear channel history",
        style=discord.ButtonStyle.danger,
        custom_id="buyback:confirm_clear_all",
    )
    async def confirm(
        self,
        interaction: discord.Interaction,
        button: discord.ui.Button,
    ) -> None:
        if not await ensure_bot_channel_permissions(interaction):
            return

        button.disabled = True
        self.stop()
        await interaction.response.edit_message(
            content="Clearing channel history. This may take a while for large channels…",
            view=self,
        )
        try:
            count = await purge_messages(interaction, limit=None)
            await interaction.followup.send(
                f"Finished. Deleted **{count:,}** messages from this channel.",
                ephemeral=True,
            )
        except discord.Forbidden:
            await interaction.followup.send(
                "I do not have permission to delete all messages in this channel.",
                ephemeral=True,
            )
        except discord.HTTPException as exc:
            log.exception("Discord API error while clearing channel history")
            await interaction.followup.send(
                f"Discord stopped the cleanup before it finished (HTTP {exc.status}). "
                "Check my channel permissions and try again.",
                ephemeral=True,
            )


@bot.event
async def on_ready() -> None:
    try:
        synced = await bot.tree.sync()
        log.info("Logged in as %s; synced %d slash commands", bot.user, len(synced))
    except discord.HTTPException:
        log.exception("Could not synchronize Discord slash commands")


@bot.tree.command(name="clear", description="Delete a number of recent messages in this channel.")
@app_commands.describe(amount="Number of recent messages to delete (1–1000)")
@app_commands.checks.guild_only()
@require_admin()
async def clear(interaction: discord.Interaction, amount: app_commands.Range[int, 1, 1000]) -> None:
    if not await ensure_bot_channel_permissions(interaction):
        return
    await interaction.response.defer(ephemeral=True, thinking=True)
    try:
        count = await purge_messages(interaction, limit=int(amount))
        await interaction.followup.send(f"Deleted **{count:,}** messages.", ephemeral=True)
    except discord.Forbidden:
        await interaction.followup.send("I do not have permission to delete messages in this channel.", ephemeral=True)
    except discord.HTTPException as exc:
        log.exception("Discord API error while clearing messages")
        await interaction.followup.send(f"Discord returned HTTP {exc.status}; the cleanup may be incomplete.", ephemeral=True)


@bot.tree.command(name="clear_user", description="Delete recent messages from one member in this channel.")
@app_commands.describe(
    member="Member whose messages should be deleted",
    amount="Maximum number of recent messages to scan (1–1000)",
)
@app_commands.checks.guild_only()
@require_admin()
async def clear_user(
    interaction: discord.Interaction,
    member: discord.Member,
    amount: app_commands.Range[int, 1, 1000] = 1000,
) -> None:
    if not await ensure_bot_channel_permissions(interaction):
        return
    await interaction.response.defer(ephemeral=True, thinking=True)
    try:
        count = await purge_messages(interaction, limit=int(amount), author=member)
        await interaction.followup.send(
            f"Deleted **{count:,}** messages from {member.mention}.",
            ephemeral=True,
        )
    except discord.Forbidden:
        await interaction.followup.send("I do not have permission to delete messages in this channel.", ephemeral=True)
    except discord.HTTPException as exc:
        log.exception("Discord API error while clearing member messages")
        await interaction.followup.send(f"Discord returned HTTP {exc.status}; the cleanup may be incomplete.", ephemeral=True)


@bot.tree.command(name="clear_all", description="Request confirmation to delete all messages in this channel.")
@app_commands.checks.guild_only()
@require_admin()
async def clear_all(interaction: discord.Interaction) -> None:
    if not await ensure_bot_channel_permissions(interaction):
        return
    view = ClearAllConfirmation(interaction.user.id, interaction.channel_id or 0)
    await interaction.response.send_message(
        "⚠️ **This permanently deletes the channel's message history.** "
        "Messages older than 14 days are deleted individually and may take longer. "
        "Press the red button within 60 seconds to continue.",
        view=view,
        ephemeral=True,
    )
    view.message = await interaction.original_response()


def lookup_buyback_price(item_name: str) -> dict | None:
    """Read the same current market source and payout settings used by the Buyback calculator."""
    connection = pymysql.connect(
        host=os.getenv("DB_HOST", "db"),
        port=int(os.getenv("DB_PORT", "3306")),
        user=os.environ["DB_USERNAME"],
        password=os.environ["DB_PASSWORD"],
        database=os.environ["DB_DATABASE"],
        connect_timeout=5,
        read_timeout=10,
        write_timeout=5,
        cursorclass=pymysql.cursors.DictCursor,
        autocommit=True,
    )
    try:
        with connection.cursor() as cursor:
            cursor.execute(
                """
                SELECT t.type_id, t.type_name, t.volume,
                       g.category_id, g.category_name
                FROM eve_item_types AS t
                LEFT JOIN eve_item_groups AS g ON g.group_id = t.group_id
                WHERE t.published = 1 AND LOWER(t.type_name) = LOWER(%s)
                LIMIT 1
                """,
                (item_name.strip(),),
            )
            item = cursor.fetchone()
            if not item:
                return None

            type_id = int(item["type_id"])
            cursor.execute(
                "SELECT payout_percent FROM appraisal_payout_rules WHERE type_id = %s LIMIT 1",
                (type_id,),
            )
            payout = cursor.fetchone()
            if payout:
                payout_percent = float(payout["payout_percent"])
            else:
                name = item["type_name"]
                payout_percent = 93.0 if "overseer" in name.lower() and "personal effects" in name.lower() else (
                    92.0 if "filament" in name.lower() else 80.0
                )

            cursor.execute(
                "SELECT buy_depth FROM market_order_depth WHERE type_id = %s LIMIT 1",
                (type_id,),
            )
            depth_row = cursor.fetchone()
            depth = max(1, int(depth_row["buy_depth"])) if depth_row else 2000

            cursor.execute(
                "SELECT item_name FROM worker_npc_price WHERE type_id = %s AND enabled = 1 LIMIT 1",
                (type_id,),
            )
            npc_item = cursor.fetchone()

            region_id = os.getenv("BUYBACK_REGION_ID", "10000002")
            source_label = "Jita buy"
            price = None
            observed_at = None

            if npc_item:
                npc_name = (npc_item.get("item_name") or item["type_name"]).lower()
                npc_depth = 100 if npc_name in {
                    "neural network analyzer",
                    "sleeper data library",
                    "ancient coordinates database",
                    "sleeper drone ai nexus",
                } else 1
                npc_region = os.getenv("BUYBACK_NPC_PRICE_REGION_ID", "10000016")
                npc_source = os.getenv(
                    "BUYBACK_NPC_PRICE_SOURCE", "esi-vellaine-5-2-concord-bureau"
                ) + f"-depth-{npc_depth}"
                cursor.execute(
                    """
                    SELECT buy_price, buy_observed_at
                    FROM market_price_current
                    WHERE type_id = %s AND region_id = %s AND source = %s
                      AND buy_price > 0
                      AND (buy_depth_null_count IS NULL OR buy_depth_null_count = 0)
                    ORDER BY buy_observed_at DESC LIMIT 1
                    """,
                    (type_id, npc_region, npc_source),
                )
                row = cursor.fetchone()
                source_label = "Vellaine NPC buy"
            elif int(item.get("category_id") or 0) == 25:
                cursor.execute(
                    """
                    SELECT buy_price, buy_observed_at
                    FROM market_price_current
                    WHERE type_id = %s AND region_id = %s
                      AND source = 'worker-ore-refined-value' AND buy_price > 0
                    ORDER BY buy_observed_at DESC LIMIT 1
                    """,
                    (type_id, region_id),
                )
                row = cursor.fetchone()
                source_label = "Worker ore refined value"
            else:
                market_type_id = type_id
                market_depth = depth
                # Gas appraisals use the corresponding compressed-gas price.
                compressed_name = item["type_name"] if item["type_name"].lower().startswith("compressed ") else "Compressed " + item["type_name"]
                cursor.execute(
                    """
                    SELECT t.type_id
                    FROM eve_item_types AS t
                    JOIN eve_item_groups AS g ON g.group_id = t.group_id
                    WHERE t.published = 1 AND g.group_name = 'Compressed Gas'
                      AND LOWER(t.type_name) = LOWER(%s)
                    LIMIT 1
                    """,
                    (compressed_name,),
                )
                gas = cursor.fetchone()
                if gas:
                    market_type_id = int(gas["type_id"])
                    cursor.execute(
                        "SELECT buy_depth FROM market_order_depth WHERE type_id = %s LIMIT 1",
                        (market_type_id,),
                    )
                    gas_depth = cursor.fetchone()
                    market_depth = max(1, int(gas_depth["buy_depth"])) if gas_depth else 2000
                    source_label = "Jita buy (compressed gas reference)"
                source = f"esi-jita-4-4-depth-{market_depth}"
                cursor.execute(
                    """
                    SELECT buy_price, buy_observed_at
                    FROM market_price_current
                    WHERE type_id = %s AND region_id = %s AND source = %s
                      AND buy_price > 0
                      AND (buy_depth_null_count IS NULL OR buy_depth_null_count = 0)
                    ORDER BY buy_observed_at DESC LIMIT 1
                    """,
                    (market_type_id, region_id, source),
                )
                row = cursor.fetchone()

            if not row:
                return {
                    "name": item["type_name"],
                    "payout_percent": payout_percent,
                    "market_price": None,
                    "buyback_price": None,
                    "source": source_label,
                    "observed_at": None,
                }

            market_price = float(row["buy_price"])
            shipping_per_unit = max(0.0, float(item.get("volume") or 0.0)) * 350.0
            buyback_price = max(0.0, market_price * payout_percent / 100.0 - shipping_per_unit)
            return {
                "name": item["type_name"],
                "payout_percent": payout_percent,
                "market_price": market_price,
                "buyback_price": buyback_price,
                "source": source_label,
                "observed_at": row.get("buy_observed_at"),
            }
    finally:
        connection.close()


@bot.tree.command(name="price", description="Check the current Buyback price and payout percentage for an item.")
@app_commands.describe(item="Exact published EVE item name")
@app_commands.checks.guild_only()
async def price(interaction: discord.Interaction, item: str) -> None:
    await interaction.response.defer(ephemeral=True, thinking=True)
    try:
        result = await asyncio.to_thread(lookup_buyback_price, item)
    except (KeyError, pymysql.MySQLError, ValueError):
        log.exception("Buyback price lookup failed")
        await interaction.followup.send(
            "Buyback price lookup is temporarily unavailable. Please try again later.",
            ephemeral=True,
        )
        return

    if result is None:
        await interaction.followup.send("Please revise item name.", ephemeral=True)
        return

    if result["market_price"] is None:
        await interaction.followup.send(
            f"**{result['name']}** — payout: **{result['payout_percent']:.2f}%**\\n"
            f"Current Buyback price is unavailable. Source: {result['source']}.",
            ephemeral=True,
        )
        return

    observed = result["observed_at"]
    observed_text = observed.strftime("%Y-%m-%d %H:%M UTC") if observed else "unknown"
    await interaction.followup.send(
        f"**{result['name']}**\\n"
        f"Buyback price (per unit): **{result['buyback_price']:,.2f} ISK**\\n"
        f"Payout percentage: **{result['payout_percent']:.2f}%**\\n"
        f"Market buy reference: {result['market_price']:,.2f} ISK ({result['source']})\\n"
        f"Price updated: {observed_text}\\n"
        "_Buyback price includes the 350 ISK/m³ shipping deduction for one unit._",
        ephemeral=True,
    )


@bot.tree.error
async def on_app_command_error(
    interaction: discord.Interaction,
    error: app_commands.AppCommandError,
) -> None:
    if isinstance(error, app_commands.errors.MissingPermissions):
        message = "Only server administrators can use this command."
    elif isinstance(error, app_commands.errors.NoPrivateMessage):
        message = "This command can only be used inside a server."
    else:
        log.exception("Unhandled slash-command error", exc_info=error)
        message = "The command failed. Check the bot logs for details."

    if interaction.response.is_done():
        await interaction.followup.send(message, ephemeral=True)
    else:
        await interaction.response.send_message(message, ephemeral=True)


bot.run(TOKEN, log_handler=None)
