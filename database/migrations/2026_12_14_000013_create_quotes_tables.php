<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Repair quotation: the parts and labor the shop expects to charge, before the repair is done.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->unique()->constrained()->cascadeOnDelete(); // one quote per ticket
            $table->string('status', 10)->default('draft');
            $table->decimal('labor_cost', 10, 2)->default(0);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2); // price when quoted
            $table->timestamps();

            $table->unique(['quote_id', 'part_id']);
        });

        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_status_check CHECK (status IN ('draft','sent','approved','declined'))");
        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_labor_cost_check CHECK (labor_cost >= 0)');
        DB::statement('ALTER TABLE quote_items ADD CONSTRAINT quote_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE quote_items ADD CONSTRAINT quote_items_unit_price_check CHECK (unit_price >= 0)');

        DB::unprepared(file_get_contents(database_path('sql/quotes_security.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_quote_item_names');
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
    }
};
