<?php

namespace Tests\Unit;

use App\Models\Quote;
use App\Models\QuoteItem;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class QuoteTotalTest extends TestCase
{
    public function test_total_is_parts_plus_labor(): void
    {
        $quote = new Quote(['labor_cost' => 500]);
        $quote->setRelation('items', new Collection([
            new QuoteItem(['quantity' => 2, 'unit_price' => 1250]),
            new QuoteItem(['quantity' => 1, 'unit_price' => 180]),
        ]));

        $this->assertSame(2680.0, $quote->partsTotal());
        $this->assertSame(3180.0, $quote->total());
    }
}
