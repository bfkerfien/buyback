<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class DiscordWebhookSettings
{
    /**
     * Return an enabled Discord webhook URL from the database.
     *
     * URLs are deliberately read on every call so phpMyAdmin updates take
     * effect immediately without a config-cache refresh.
     */
    public function url(string $name): ?string
    {
        $storedUrl = DB::table('webhook_settings')
            ->where('name', $name)
            ->where('enabled', true)
            ->value('webhook_url');

        $url = is_string($storedUrl) ? trim($storedUrl) : '';
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (
            ($parts['scheme'] ?? '') !== 'https'
            || !in_array($host, ['discord.com', 'discordapp.com'], true)
            || !str_starts_with($path, '/api/webhooks/')
        ) {
            return null;
        }

        return $url;
    }
}
