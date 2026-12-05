<?php

namespace App\Http\Controllers;

use App\Models\EveCharacter;
use App\Services\Eve\CharacterMarketBuyers;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Throwable;

class MarketBuyerController extends Controller
{
    public function index(): View
    {
        $character = EveCharacter::query()
            ->whereRaw('LOWER(name) = ?', ['my eve online'])
            ->first();

        $authorized = $character
            && is_array($character->scopes)
            && in_array(CharacterMarketBuyers::WALLET_SCOPE, $character->scopes, true);

        $names = '';
        $status = $character ? 'ready' : 'missing_character';
        $message = $character ? null : 'The linked My Eve Online character was not found.';

        if ($authorized) {
            try {
                $names = Cache::remember(
                    'buyback:market-buyers:last-24-hours:' . $character->id,
                    now()->addMinutes(5),
                    fn () => app(CharacterMarketBuyers::class)->namesFromLast24Hours($character)
                );
            } catch (Throwable $exception) {
                report($exception);
                $status = 'error';
                $message = 'Could not retrieve wallet transactions from EVE. Try refreshing in a few minutes.';
            }
        } elseif ($character) {
            $status = 'authorization_required';
            $message = 'Authorize wallet transaction access for My Eve Online to generate this list.';
        }

        return view('admin.market-buyers', compact('character', 'authorized', 'names', 'status', 'message'));
    }
}
