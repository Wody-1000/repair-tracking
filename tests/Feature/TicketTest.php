<?php

namespace Tests\Feature;

use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase, CreatesShopData;

    protected $seed = true;

    public function test_front_desk_can_create_read_and_update_a_ticket(): void
    {
        $this->actingAs($this->user('front_desk'))->post('/tickets', $this->ticketData())->assertSessionHasNoErrors();
        $ticket = Ticket::latest('id')->firstOrFail();

        $this->get("/tickets/{$ticket->id}")->assertOk()->assertSee($ticket->ticket_number);

        $this->put("/tickets/{$ticket->id}", $this->ticketData(['brand' => 'Lenovo']))->assertSessionHasNoErrors();
        $this->assertSame('Lenovo', $ticket->fresh()->brand);
    }

    public function test_admin_can_delete_a_ticket_and_its_parts_return_to_stock(): void
    {
        $ticket = Ticket::whereHas('parts')->firstOrFail();
        $used = $ticket->parts()->firstOrFail();
        $before = $used->part->quantity;

        $this->actingAs($this->user('admin'))->delete("/tickets/{$ticket->id}")->assertRedirect('/tickets');

        $this->assertModelMissing($ticket);
        $this->assertSame($before + $used->quantity, $used->part->fresh()->quantity);
    }

    public function test_ticket_needs_a_customer_and_a_problem(): void
    {
        $this->actingAs($this->user('front_desk'))->post('/tickets', [])
            ->assertSessionHasErrors(['customer_name', 'customer_phone', 'problem_description']);
    }

    public function test_technician_cannot_create_a_ticket(): void
    {
        $this->actingAs($this->user('technician'))->post('/tickets', $this->ticketData())->assertForbidden();
    }

    public function test_using_a_part_deducts_stock_and_too_many_is_refused(): void
    {
        $ticket = $this->openTicket();
        $part = $this->part('SATA-CABLE');
        $this->actingAs($this->user('technician'));

        $this->post("/tickets/{$ticket->id}/parts", ['part_id' => $part->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->assertSame($part->quantity - 2, $part->fresh()->quantity);

        $this->post("/tickets/{$ticket->id}/parts", ['part_id' => $part->id, 'quantity' => 999])->assertSessionHasErrors('quantity');
    }

    public function test_parts_cannot_be_removed_from_a_released_ticket(): void
    {
        $ticket = Ticket::whereHas('parts')->whereHas('status', fn ($q) => $q->where('name', 'Released'))->firstOrFail();
        $used = $ticket->parts()->firstOrFail();

        $this->actingAs($this->user('admin'))->delete("/tickets/{$ticket->id}/parts/{$used->id}")->assertSessionHasErrors('part_id');
        $this->assertModelExists($used);
    }

    public function test_status_page_shows_a_ticket(): void
    {
        $this->get('/?ticket='.$this->openTicket()->ticket_number)->assertOk()->assertSee('Current status');
    }
}
