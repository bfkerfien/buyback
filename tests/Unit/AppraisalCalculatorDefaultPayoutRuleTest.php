<?php

namespace Tests\Unit;

use App\Jobs\SendDiscordDefaultPayoutRuleNotification;
use App\Services\Appraisal\AppraisalCalculator;
use App\Services\DiscordDefaultPayoutRuleNotifier;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class AppraisalCalculatorDefaultPayoutRuleTest extends TestCase
{
    public function test_missing_payout_rule_is_created_at_80_percent_without_changing_depth(): void
    {
        $typeId = 9876543210;
        DB::table('appraisal_payout_rules')->where('type_id', $typeId)->delete();
        DB::table('market_order_depth')->where('type_id', $typeId)->delete();
        Bus::fake();

        try {
            $method = new ReflectionMethod(AppraisalCalculator::class, 'createDefaultPayoutRule');
            $method->setAccessible(true);

            $rule = $method->invoke(new AppraisalCalculator(), $typeId, 'Default Payout Rule Test Item');
            $method->invoke(new AppraisalCalculator(), $typeId, 'Default Payout Rule Test Item');

            $this->assertSame(80.0, (float) $rule->payout_percent);
            $this->assertDatabaseHas('appraisal_payout_rules', [
                'type_id' => $typeId,
                'type_name' => 'Default Payout Rule Test Item',
                'payout_percent' => 80.00,
            ]);
            $this->assertDatabaseMissing('market_order_depth', ['type_id' => $typeId]);
            Bus::assertDispatchedTimes(SendDiscordDefaultPayoutRuleNotification::class, 1);
            Bus::assertDispatched(SendDiscordDefaultPayoutRuleNotification::class, fn ($job) =>
                $job->typeId === $typeId && $job->typeName === 'Default Payout Rule Test Item'
            );
        } finally {
            DB::table('appraisal_payout_rules')->where('type_id', $typeId)->delete();
            DB::table('market_order_depth')->where('type_id', $typeId)->delete();
        }
    }

    public function test_discord_alert_identifies_server_created_item_and_rate(): void
    {
        Http::fake();
        $url = 'https://discord.com/api/webhooks/123456789/test-token';
        DB::table('webhook_settings')->where('name', 'appraisals')->update([
            'webhook_url' => $url,
            'enabled' => true,
        ]);

        try {
            app(DiscordDefaultPayoutRuleNotifier::class)->send(62508, 'Test Item');

            Http::assertSent(fn ($request) =>
                $request->url() === $url
                && $request['content'] === 'The server automatically created an 80% appraisal payout rule for Test Item (type ID 62508).'
                && $request['allowed_mentions'] === ['parse' => []]
            );
        } finally {
            DB::table('webhook_settings')->where('name', 'appraisals')->update([
                'webhook_url' => null,
                'enabled' => true,
            ]);
        }
    }
}
