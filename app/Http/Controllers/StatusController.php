<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Public page: customers check their repair by ticket number. No login, and no personal or cost data is shown.
class StatusController extends Controller
{
    private const VERIFIED_MINUTES = 10;

    public function index(Request $request)
    {
        $ticket = null;
        $quote = null;
        $names = collect();
        $searched = false;

        if ($request->filled('ticket')) {
            $request->validate(['ticket' => ['string', 'max:20']]);
            $searched = true;
            $ticket = Ticket::with(['status', 'histories.status'])
                ->where('ticket_number', strtoupper(trim($request->string('ticket'))))
                ->first();
        }

        // Prices show only after the phone number was checked in this browser
        if ($ticket && $this->isVerified($request, $ticket)) {
            $quote = $ticket->load('quote.items')->quote;
            // The public cannot read the parts table (row-level security), so names come from a view
            $names = DB::table('v_quote_item_names')->where('quote_id', $quote?->id)->pluck('name', 'id');
        }

        return view('status', compact('ticket', 'searched', 'quote', 'names'));
    }

    /** Check the ticket number against the customer's registered phone number. */
    public function quote(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ticket' => ['required', 'string', 'max:20'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $ticket = Ticket::with(['customer', 'quote'])
            ->where('ticket_number', strtoupper(trim($data['ticket'])))
            ->first();

        $registered = $this->normalizePhone($ticket?->customer->phone);
        $back = redirect()->route('status', ['ticket' => $data['ticket']]);

        // Same message for every failure, so it does not reveal which part was wrong
        if (! $ticket?->quote || strlen($registered) < 7 || $registered !== $this->normalizePhone($data['phone'])) {
            return $back->withErrors(['phone' => 'No quote to show. Check the number, or ask the shop if your quote is ready.']);
        }

        $request->session()->put("quote_verified.{$ticket->id}", now()->addMinutes(self::VERIFIED_MINUTES)->timestamp);

        return $back;
    }

    /** The customer approves or declines a sent quote. */
    public function decide(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ticket' => ['required', 'string', 'max:20'],
            'decision' => ['required', 'in:approved,declined'],
        ]);

        $ticket = Ticket::where('ticket_number', strtoupper(trim($data['ticket'])))->first();
        $back = redirect()->route('status', ['ticket' => $data['ticket']]);

        if (! $ticket || ! $this->isVerified($request, $ticket)) {
            return $back->withErrors(['phone' => 'Please enter your phone number again.']);
        }

        // Database function: only a SENT quote can change (database/sql/customer_quote_decision.sql)
        $done = DB::selectOne('SELECT fn_customer_decide_quote(?, ?) AS done', [$ticket->id, $data['decision']])->done;

        return $done
            ? $back->with('success', "Thank you. You {$data['decision']} the quote.")
            : $back->withErrors(['quote' => 'This quote can no longer be answered. Please contact the shop.']);
    }

    private function isVerified(Request $request, Ticket $ticket): bool
    {
        return $request->session()->get("quote_verified.{$ticket->id}", 0) > now()->timestamp;
    }

    /** Digits only, with the Philippine country code turned into a leading 0: +63 917... = 0917... */
    private function normalizePhone(?string $phone): string
    {
        return preg_replace('/^63(?=9\d{9}$)/', '0', preg_replace('/\D/', '', $phone ?? ''));
    }
}
