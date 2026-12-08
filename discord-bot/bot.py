import logging
import os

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
