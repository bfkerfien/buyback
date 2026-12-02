<?php

namespace Tests\Unit\Services;

use App\Models\EveCharacter;
use App\Services\Eve\CharacterContracts;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CharacterContractsTest extends TestCase
{
    public function test_it_returns_all_outstanding_contracts_assigned_to_the_character_across_pages(): void
    {
        $character = new EveCharacter([
            'eve_character_id' => 123,
            'name' => 'My Eve Online',
            'scopes' => ['esi-contracts.read_character_contracts.v1'],
            'access_token' => 'test-access-token',
            'token_expires_at' => now()->addHour(),
        ]);

        $page = 0;
        Http::fake([
            'https://esi.evetech.net/latest/characters/123/contracts*' => function () use (&$page) {
                $page++;

                return Http::response($page === 1 ? [
                    [
                        'contract_id' => 100,
                        'issuer_id' => 501,
                        'assignee_id' => 123,
                        'status' => 'outstanding',
                        'type' => 'item_exchange',
                        'title' => 'First contract',
                        'description' => 'Ore delivery',
                        'date_issued' => '2026-12-01T10:00:00Z',
                        'date_expired' => '2026-12-08T10:00:00Z',
                        'price' => 1000,
                        'reward' => 0,
                        'collateral' => 0,
                    ],
                    [
                        'contract_id' => 101,
                        'issuer_id' => 502,
                        'assignee_id' => 456,
                        'status' => 'outstanding',
                        'type' => 'item_exchange',
                    ],
                    [
                        'contract_id' => 102,
                        'issuer_id' => 503,
                        'assignee_id' => 123,
                        'status' => 'in_progress',
                        'type' => 'item_exchange',
                    ],
                ] : [
                    [
                        'contract_id' => 103,
                        'issuer_id' => 504,
                        'assignee_id' => 123,
                        'status' => 'outstanding',
                        'type' => 'courier',
                        'title' => 'Second contract',
                        'description' => 'PI shipment',
                        'date_issued' => '2026-12-02T10:00:00Z',
                        'date_expired' => '2026-12-09T10:00:00Z',
                        'price' => 2000,
                        'reward' => 300,
                        'collateral' => 400,
                    ],
                ], 200, ['X-Pages' => '2']);
            },
            'https://esi.evetech.net/latest/universe/names/' => Http::response([
                ['id' => 501, 'name' => 'Issuer One'],
                ['id' => 504, 'name' => 'Issuer Two'],
            ], 200),
        ]);

        $result = app(CharacterContracts::class)->outstandingForAssignee($character);

        $this->assertSame('ready', $result['status']);
        $this->assertCount(2, $result['contracts']);
        $this->assertSame([103, 100], array_column($result['contracts'], 'contract_id'));
        $this->assertSame('Issuer Two', $result['contracts'][0]['issuer_name']);
        $this->assertSame('Issuer One', $result['contracts'][1]['issuer_name']);
        $this->assertSame('outstanding', 'outstanding');
        Http::assertSentCount(3);
    }

    public function test_it_requires_the_character_contract_scope(): void
    {
        $character = new EveCharacter([
            'eve_character_id' => 123,
            'name' => 'My Eve Online',
            'scopes' => ['publicData'],
        ]);

        Http::fake();

        $result = app(CharacterContracts::class)->outstandingForAssignee($character);

        $this->assertSame('reauthorize', $result['status']);
        $this->assertSame([], $result['contracts']);
        Http::assertNothingSent();
    }
}
