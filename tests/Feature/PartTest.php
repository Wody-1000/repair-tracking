<?php

namespace Tests\Feature;

use App\Models\Part;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartTest extends TestCase
{
    use RefreshDatabase, CreatesShopData;

    protected $seed = true;

    public function test_admin_can_create_read_update_and_delete_a_part(): void
    {
        $data = ['sku' => 'FAN-CPU', 'name' => 'CPU Fan', 'category_id' => $this->part('THM-PASTE')->category_id,
            'quantity' => 5, 'reorder_level' => 2, 'unit_price' => 350];
        $this->actingAs($this->user('admin'));

        $this->post('/parts', $data)->assertSessionHasNoErrors();
        $part = Part::where('sku', 'FAN-CPU')->firstOrFail();
        $this->get('/parts?q=FAN-CPU')->assertSee('CPU Fan');

        $this->put("/parts/{$part->id}", ['unit_price' => 400] + $data)->assertSessionHasNoErrors();
        $this->assertSame('400.00', $part->fresh()->unit_price);

        $this->delete("/parts/{$part->id}");
        $this->assertModelMissing($part);
    }

    public function test_negative_stock_and_duplicate_sku_are_rejected(): void
    {
        $this->actingAs($this->user('admin'))
            ->post('/parts', ['sku' => 'THM-PASTE', 'name' => 'x', 'category_id' => 1, 'quantity' => -1, 'reorder_level' => 0, 'unit_price' => 1])
            ->assertSessionHasErrors(['sku', 'quantity']);
    }

    public function test_front_desk_cannot_add_parts(): void
    {
        $this->actingAs($this->user('front_desk'))->post('/parts', [])->assertForbidden();
    }
}
