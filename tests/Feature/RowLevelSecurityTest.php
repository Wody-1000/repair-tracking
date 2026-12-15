<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Asks PostgreSQL directly, as the limited app role, without going through any controller
class RowLevelSecurityTest extends TestCase
{
    use RefreshDatabase, CreatesShopData;

    protected $seed = true;

    private function asRole(string $appRole): void
    {
        if (! DB::selectOne("SELECT 1 AS ok FROM pg_roles WHERE rolname = 'repair_app'")) {
            $this->markTestSkipped('Run database/sql/roles.sql once to create repair_app.');
        }

        // Rolled back with the test transaction
        DB::statement('GRANT USAGE ON SCHEMA public TO repair_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO repair_app');
        DB::statement('GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO repair_app');
        DB::statement('SET LOCAL ROLE repair_app');
        DB::select("SELECT set_config('app.role', ?, true), set_config('app.user_id', '', true)", [$appRole]);
    }

    public function test_public_cannot_read_parts_or_draft_quotes(): void
    {
        DB::table('quotes')->update(['status' => 'draft']);
        $this->asRole('public');

        $this->assertSame(0, DB::table('parts')->count());
        $this->assertSame(0, DB::table('quotes')->count());
        $this->assertSame(0, DB::table('quote_items')->count());
        $this->assertSame(0, DB::table('v_quote_item_names')->count());
    }

    public function test_public_can_read_a_sent_quote(): void
    {
        $this->asRole('public');

        $this->assertSame(1, DB::table('quotes')->count());
        $this->assertSame(1, DB::table('v_quote_item_names')->count());
    }

    public function test_database_refuses_new_items_on_a_sent_quote(): void
    {
        $quote = DB::table('quotes')->first();
        $part = $this->part('THM-PASTE');
        $this->asRole('admin');

        $this->expectException(QueryException::class);
        DB::table('quote_items')->insert(['quote_id' => $quote->id, 'part_id' => $part->id, 'quantity' => 1, 'unit_price' => 1]);
    }
}
