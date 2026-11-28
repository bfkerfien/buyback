<?php

namespace App\Services\Eve;

use App\Models\EveCharacter;
use Illuminate\Support\Facades\Http;
use Throwable;

class CharacterMail
{
    private const MAIL_SCOPE = 'esi-mail.read_mail.v1';

    /** @return array{status:string,message:?string,mails:array<int,array<string,mixed>>,page:int,pages:int} */
    public function headers(EveCharacter $character, int $page = 1): array
    {
        if (!$this->hasMailScope($character)) {
            return $this->emptyResult('reauthorize', 'Authorize My Eve Online to read its EVE Mail.');
        }
        if ((!$character->access_token || !$character->token_expires_at || !$character->token_expires_at->isFuture()) && !$character->refresh_token) {
            return $this->emptyResult('reauthorize', 'My Eve Online needs to be reauthorized with EVE SSO.');
        }

        try {
            $response = $this->client($character)->get(
                "https://esi.evetech.net/latest/characters/{$character->eve_character_id}/mail/",
                ['page' => max(1, $page)]
            )->throw();

            return [
                'status' => 'ready',
                'message' => null,
                'mails' => $response->json() ?? [],
                'page' => max(1, $page),
                'pages' => max(1, (int) $response->header('X-Pages', 1)),
            ];
        } catch (Throwable) {
            return $this->emptyResult('error', 'EVE could not load the mailbox right now. Please try again shortly.');
        }
    }

    /** @return array{status:string,message:?string,mail:?array<string,mixed>} */
    public function message(EveCharacter $character, int $mailId): array
    {
        if (!$this->hasMailScope($character)) {
            return ['status' => 'reauthorize', 'message' => 'Authorize My Eve Online to read its EVE Mail.', 'mail' => null];
        }
        if ((!$character->access_token || !$character->token_expires_at || !$character->token_expires_at->isFuture()) && !$character->refresh_token) {
            return ['status' => 'reauthorize', 'message' => 'My Eve Online needs to be reauthorized with EVE SSO.', 'mail' => null];
        }

        try {
            $response = $this->client($character)->get(
                "https://esi.evetech.net/latest/characters/{$character->eve_character_id}/mail/{$mailId}/"
            )->throw();

            return ['status' => 'ready', 'message' => null, 'mail' => $response->json()];
        } catch (Throwable) {
            return ['status' => 'error', 'message' => 'EVE could not load this message. It may have been deleted; please return to the inbox and try again.', 'mail' => null];
        }
    }

    private function hasMailScope(EveCharacter $character): bool
    {
        $scopes = $character->scopes ?? [];
        if (is_string($scopes)) {
            $scopes = preg_split('/\s+/', $scopes, -1, PREG_SPLIT_NO_EMPTY);
        }

        return is_array($scopes) && in_array(self::MAIL_SCOPE, $scopes, true);
    }

    private function client(EveCharacter $character)
    {
        $token = $character->access_token;
        if (!$token || !$character->token_expires_at || !$character->token_expires_at->isFuture()) {
            abort_unless($character->refresh_token, 403, 'My Eve Online needs to be reauthorized with EVE SSO.');
            $response = Http::asForm()
                ->withBasicAuth((string) config('services.eve.client_id'), (string) config('services.eve.client_secret'))
                ->post('https://login.eveonline.com/v2/oauth/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $character->refresh_token,
                ])->throw()->json();

            $character->forceFill([
                'access_token' => $response['access_token'],
                'refresh_token' => $response['refresh_token'] ?? $character->refresh_token,
                'token_expires_at' => now()->addSeconds((int) ($response['expires_in'] ?? 1200)),
            ])->save();
            $token = $response['access_token'];
        }

        return Http::withToken($token)
            ->withHeaders([
                'User-Agent' => config('buyback.eve_user_agent'),
                'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
            ])
            ->acceptJson()
            ->timeout(30)
            ->retry(2, 500);
    }

    private function emptyResult(string $status, string $message): array
    {
        return ['status' => $status, 'message' => $message, 'mails' => [], 'page' => 1, 'pages' => 1];
    }
}
