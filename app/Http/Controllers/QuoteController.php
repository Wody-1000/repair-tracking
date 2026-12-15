<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Flow: draft -> sent -> approved or declined. A sent or declined quote can be reopened as a draft.
class QuoteController extends Controller
{
    public function show(Ticket $ticket)
    {
        $ticket->load(['customer', 'quote.items.part']);

        return view('quotes.show', [
            'ticket' => $ticket,
            'quote' => $ticket->quote,
            'parts' => Part::orderBy('name')->get(), // includes out-of-stock parts: they can still be quoted
        ]);
    }

    /** Create the quote, or update its labor cost and note while it is a draft. */
    public function save(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'labor_cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $quote = $ticket->quote;

        if ($quote && ! $quote->isDraft()) {
            return back()->withErrors(['quote' => 'Only a draft quote can be edited.']);
        }

        if ($quote) {
            $quote->update($data);
        } else {
            Quote::create($data + ['ticket_id' => $ticket->id, 'created_by' => $request->user()->id]);
        }

        return back()->with('success', 'Quote saved.');
    }

    public function addItem(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $quote = $ticket->quote;

        if (! $quote || ! $quote->isDraft()) {
            return back()->withErrors(['quote' => 'Parts can only be added to a draft quote.']);
        }

        if ($quote->items()->where('part_id', $data['part_id'])->exists()) {
            return back()->withErrors(['part_id' => 'That part is already on the quote. Remove it first to change the quantity.']);
        }

        // The price comes from the inventory, never from the form
        $quote->items()->create($data + ['unit_price' => Part::findOrFail($data['part_id'])->unit_price]);

        return back()->with('success', 'Part added to the quote. Stock is not changed.');
    }

    public function removeItem(Ticket $ticket, QuoteItem $item): RedirectResponse
    {
        $quote = $ticket->quote;
        abort_unless($quote && $item->quote_id === $quote->id, 404);

        if (! $quote->isDraft()) {
            return back()->withErrors(['quote' => 'Only a draft quote can be edited.']);
        }

        $item->delete();

        return back()->with('success', 'Part removed from the quote.');
    }

    public function status(Request $request, Ticket $ticket): RedirectResponse
    {
        $to = $request->validate(['status' => ['required', 'in:draft,sent,approved,declined']])['status'];
        $quote = $ticket->quote;
        abort_unless($quote !== null, 404);

        $allowed = [
            Quote::DRAFT => [Quote::SENT],
            Quote::SENT => [Quote::APPROVED, Quote::DECLINED, Quote::DRAFT],
            Quote::DECLINED => [Quote::DRAFT],
            Quote::APPROVED => [],
        ];

        if (! in_array($to, $allowed[$quote->status], true)) {
            return back()->withErrors(['quote' => "A {$quote->status} quote cannot be changed to {$to}."]);
        }

        if ($to === Quote::SENT && $quote->total() <= 0) {
            return back()->withErrors(['quote' => 'Add parts or a labor cost before sending the quote.']);
        }

        DB::transaction(function () use ($quote, $ticket, $request, $to) {
            $decided = in_array($to, [Quote::APPROVED, Quote::DECLINED], true);
            $quote->status = $to;
            $quote->decided_by_customer = false;
            $quote->decided_by = $decided ? $request->user()->id : null;
            $quote->decided_at = $decided ? now() : null;
            $quote->save();

            // The approved labor cost becomes the ticket's labor cost
            if ($to === Quote::APPROVED) {
                $ticket->update(['labor_cost' => $quote->labor_cost]);
            }
        });

        return back()->with('success', "Quote marked as {$to}.");
    }
}
