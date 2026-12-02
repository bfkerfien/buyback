<?php

namespace App\\Http\\Controllers;

use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class SiteBannerController extends Controller
{
    public function update(Request $request, int $banner): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:500'],
            'live' => ['required', 'boolean'],
        ]);

        $updated = DB::table('site_banners')
            ->where('id', $banner)
            ->update([
                'message' => $validated['message'],
                'live' => (bool) $validated['live'],
                'updated_at' => now(),
            ]);

        abort_unless($updated > 0, 404);

        return back()->with('status', 'Header banner ' . $banner . ' saved.');
    }
}
