@extends('layouts.app')
@section('title', 'Quote '.$ticket->ticket_number)
@section('content')
@php $canEdit = auth()->user()->hasRole('admin', 'front_desk'); $draft = ! $quote || $quote->isDraft(); @endphp
<style>
@media print {
    header, .no-print, .flash { display:none !important; }
    body, .card { background:#fff !important; color:#000 !important; border:0; }
    h1, h2, th, td, .muted { color:#000 !important; }
}
</style>
<div class="actions" style="justify-content:space-between;margin-bottom:12px">
    <h1 style="margin:0">Repair quote {{ $ticket->ticket_number }}
        @if ($quote)<span class="badge" style="font-size:14px">{{ ucfirst($quote->status) }}</span>@endif</h1>
    <div class="actions no-print">
        <a class="btn sec" href="{{ route('tickets.show', $ticket) }}">Back to ticket</a>
        @if ($quote)<button type="button" class="btn sec" onclick="window.print()">Print</button>@endif
    </div>
</div>

<div class="card">
    <p><strong>{{ $ticket->customer->name }}</strong> · {{ $ticket->customer->phone }}<br>
       {{ $ticket->brand }} {{ $ticket->model }} ({{ $ticket->device_type }})<br>
       <span class="muted">{{ $ticket->problem_description }}</span></p>

    @if (! $quote)
        <p class="muted">No quote yet for this ticket.</p>
    @else
    <table>
        <thead><tr><th>Part</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Subtotal</th><th class="no-print"></th></tr></thead>
        <tbody>
        @forelse ($quote->items as $item)
            <tr>
                <td>{{ $item->part->name }}</td>
                <td class="num">{{ $item->quantity }}</td>
                <td class="num">{{ number_format($item->unit_price, 2) }}</td>
                <td class="num">{{ number_format($item->subtotal(), 2) }}</td>
                <td class="num no-print">
                    @if ($canEdit && $quote->isDraft())
                        <form method="POST" action="{{ route('tickets.quote.items.destroy', [$ticket, $item]) }}" class="inline">
                            @csrf @method('DELETE') <button class="btn red sm">Remove</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No parts on this quote.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
            <tr><td colspan="3" class="num">Parts</td><td class="num">{{ number_format($quote->partsTotal(), 2) }}</td><td class="no-print"></td></tr>
            <tr><td colspan="3" class="num">Labor</td><td class="num">{{ number_format($quote->labor_cost, 2) }}</td><td class="no-print"></td></tr>
            <tr><td colspan="3" class="num"><strong>Estimated total</strong></td><td class="num"><strong>₱{{ number_format($quote->total(), 2) }}</strong></td><td class="no-print"></td></tr>
        </tfoot>
    </table>
    @if ($quote->decided_at)
        <p class="muted">{{ ucfirst($quote->status) }} {{ $quote->decided_by_customer ? 'online by the customer' : '(recorded by staff)' }} on {{ $quote->decided_at->format('M d, Y h:i A') }}</p>
    @endif
    @if ($quote->note)<p>Note: {{ $quote->note }}</p>@endif
    @endif
</div>

@if ($canEdit)
<div class="no-print">
    @if ($quote && $quote->isDraft())
    <div class="card">
        <h2>Add part</h2>
        <form method="POST" action="{{ route('tickets.quote.items.store', $ticket) }}" class="row" style="align-items:end">
            @csrf
            <div><label for="part_id">Part</label>
                <select id="part_id" name="part_id" required>
                    <option value="">Select a part</option>
                    @foreach ($parts as $p)
                        <option value="{{ $p->id }}">{{ $p->name }} · ₱{{ number_format($p->unit_price, 2) }} ({{ $p->quantity }} in stock)</option>
                    @endforeach
                </select></div>
            <div><label for="quantity">Quantity</label><input id="quantity" name="quantity" type="number" min="1" value="1" required></div>
            <div><button class="btn">Add to quote</button></div>
        </form>
    </div>
    @endif

    @if ($draft)
    <div class="card">
        <h2>{{ $quote ? 'Labor and note' : 'Start a quote' }}</h2>
        <form method="POST" action="{{ route('tickets.quote.save', $ticket) }}">
            @csrf @method('PUT')
            <div class="row">
                <div><label for="labor_cost">Labor cost (₱)</label>
                    <input id="labor_cost" name="labor_cost" type="number" step="0.01" min="0" value="{{ old('labor_cost', $quote?->labor_cost ?? 0) }}" required></div>
                <div><label for="note">Note (optional)</label>
                    <input id="note" name="note" maxlength="255" value="{{ old('note', $quote?->note) }}"></div>
            </div>
            <p><button class="btn">Save quote</button></p>
        </form>
    </div>
    @endif

    @if ($quote && $quote->status !== 'approved')
    <div class="card actions">
        @php
            $next = ['draft' => ['sent' => 'Mark as sent'], 'sent' => ['approved' => 'Customer approved', 'declined' => 'Customer declined', 'draft' => 'Revise'], 'declined' => ['draft' => 'Revise']][$quote->status];
        @endphp
        @foreach ($next as $value => $label)
            <form method="POST" action="{{ route('tickets.quote.status', $ticket) }}" class="inline">
                @csrf @method('PUT') <input type="hidden" name="status" value="{{ $value }}">
                <button class="btn {{ $value === 'declined' ? 'red' : ($value === 'draft' ? 'sec' : '') }}">{{ $label }}</button>
            </form>
        @endforeach
    </div>
    @endif
</div>
@endif
@endsection
