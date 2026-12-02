<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HeaderMessageController extends Controller
{
    public function update(Request $request, int $message): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:500'],
            'live' => ['required', 'boolean'],
        ]);

        abort_unless(DB::table('header_messages')->where('id', $message)->exists(), 404);

        DB::table('header_messages')
            ->where('id', $message)
            ->update([
                'message' => $validated['message'],
                'live' => (bool) $validated['live'],
                'updated_at' => now(),
            ]);

        return back()->with('status', 'Scrolling header line ' . $message . ' saved.');
    }
}
