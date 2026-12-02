<?php

namespace App\\Http\\Controllers;

use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class BannerController extends Controller
{
    public function update(Request $request, int $position): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'active' => ['required', 'boolean'],
        ]);

        $updated = DB::table('banners')
            ->where('position', $position)
            ->update([
                'message' => $validated['message'],
                'active' => (bool) $validated['active'],
            ]);

        abort_unless($updated > 0 || DB::table('banners')->where('position', $position)->exists(), 404);

        return back()->with('status', 'Banner position ' . $position . ' saved.');
    }
}
