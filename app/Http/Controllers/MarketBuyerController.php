<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class MarketBuyerController extends Controller
{
    public function index(): View
    {
        return view('admin.market-buyers');
    }

    public function extract(Request $request)
    {
        $validated = $request->validate([
            'transactions' => ['required', 'string', 'max:2000000'],
        ]);

        $names = [];
        foreach (preg_split('/\\r\\n|\\r|\\n/', $validated['transactions']) as $line) {
            $line = trim($line);
            if ($line === '') continue;

            $buyer = null;
            $columns = preg_split('/\\t+/', $line);
            if (count($columns) >= 7) {
                // EVE transaction clipboard columns: date, quantity, item,
                // unit price, total, buyer, location.
                $buyer = trim($columns[5]);
            } else {
                // Fallback for text pasted with tabs converted to spaces.
                if (preg_match('/^\\d{4}\\.\\d{2}\\.\\d{2}\\s+\\d{2}:\\d{2}\\s+[\\d,]+\\s+.+?\\s+[\\d,]+(?:\\.\\d+)?\\s+ISK\\s+[\\d,]+(?:\\.\\d+)?\\s+ISK\\s+(.+?)\\s+.+$/i', $line, $match)) {
                    $buyer = trim($match[1]);
                }
            }

            if ($buyer !== null && $buyer !== '' && !in_array(mb_strtolower($buyer), ['buyer', 'client', 'character'], true)) {
                $names[mb_strtolower($buyer)] = $buyer;
            }
        }

        return response()->json([
            'names' => implode(', ', array_values($names)),
            'count' => count($names),
        ]);
    }
}
