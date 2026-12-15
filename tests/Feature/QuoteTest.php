<?php

namespace Tests\Feature;

use App\Models\Quote;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteTest extends TestCase
{
    use RefreshDatabase, CreatesShopData;

    protected $seed = true;

    private function draft(Ticket $ticket): Quote
    {
        $this->actingAs($this->user('front_desk'));
        $this->put("/tickets/{$ticket->id}/quote", ['labor_cost' => 300])->assertSessionHasNoErrors();
        $this->post("/tickets/{$ticket->id}/quote/items", ['part_id' => $this->part('THM-PASTE')->id, 'quantity' => 2])->assertSessionHasNoErrors();

        return $ticket->quote()->firstOrFail();
    }

    private function mark(Ticket $ticket, string $status)
    {
        return $this->put("/tickets/{$ticket->id}/quote/status", ['status' => $status]);
    }

    public function test_quote_totals_parts_and_labor_without_touching_stock(): void
    {
        $before = $this->part('THM-PASTE')->quantity;

        $quote = $this->draft($this->openTicket());

        $this->assertSame(660.0, $quote->total());
        $this->assertSame($before, $this->part('THM-PASTE')->quantity);
    }

    public function test_quoted_price_does_not_change_when_the_inventory_price_changes(): void
    {
        $quote = $this->draft($this->openTicket());

        $this->part('THM-PASTE')->update(['unit_price' => 999]);

        $this->assertSame(660.0, $quote->fresh()->total());
    }

    public function test_approval_copies_labor_to_the_ticket_and_locks_the_quote(): void
    {
        $ticket = $this->openTicket();
        $quote = $this->draft($ticket);

        $this->mark($ticket, 'sent')->assertSessionHasNoErrors();
        $this->mark($ticket, 'approved')->assertSessionHasNoErrors();

        $this->assertSame('300.00', $ticket->fresh()->labor_cost);
        $this->assertNotNull($quote->fresh()->decided_by);
        $this->mark($ticket, 'draft')->assertSessionHasErrors('quote');
        $this->put("/tickets/{$ticket->id}/quote", ['labor_cost' => 1])->assertSessionHasErrors('quote');
    }

    public function test_a_draft_cannot_be_approved_directly(): void
    {
        $ticket = $this->openTicket();
        $this->draft($ticket);

        $this->mark($ticket, 'approved')->assertSessionHasErrors('quote');
    }

    public function test_technician_can_view_but_not_edit_a_quote(): void
    {
        $ticket = $this->openTicket();
        $this->actingAs($this->user('technician'));

        $this->get("/tickets/{$ticket->id}/quote")->assertOk();
        $this->put("/tickets/{$ticket->id}/quote", ['labor_cost' => 1])->assertForbidden();
    }

    private function sentTicket(): Ticket
    {
        return Ticket::where('problem_description', 'Cracked screen')->firstOrFail();
    }

    public function test_customer_sees_prices_only_with_the_registered_phone(): void
    {
        $number = $this->sentTicket()->ticket_number;

        $this->get('/?ticket='.$number)->assertDontSee('3,800.00');
        $this->post('/quote', ['ticket' => $number, 'phone' => '0918-222-0000'])->assertSessionHasErrors('phone');
        $this->followingRedirects()->post('/quote', ['ticket' => $number, 'phone' => '+63 918 222 3333'])
            ->assertSee('Laptop LCD 15.6 inch')->assertSee('3,800.00')->assertSee('Approve quote');
    }

    public function test_customer_can_approve_a_sent_quote_once(): void
    {
        $ticket = $this->sentTicket();
        $number = $ticket->ticket_number;
        $this->post('/quote', ['ticket' => $number, 'phone' => '09182223333']);

        $this->post('/quote/decision', ['ticket' => $number, 'decision' => 'approved'])->assertSessionHas('success');

        $quote = $ticket->quote()->firstOrFail();
        $this->assertSame('approved', $quote->status);
        $this->assertTrue($quote->decided_by_customer);
        $this->assertSame('600.00', $ticket->fresh()->labor_cost);
        $this->post('/quote/decision', ['ticket' => $number, 'decision' => 'declined'])->assertSessionHasErrors('quote');
    }

    public function test_customer_cannot_answer_without_checking_the_phone(): void
    {
        $ticket = $this->sentTicket();

        $this->post('/quote/decision', ['ticket' => $ticket->ticket_number, 'decision' => 'approved'])->assertSessionHasErrors('phone');
        $this->assertSame('sent', $ticket->quote()->firstOrFail()->status);
    }
}
