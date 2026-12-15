<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lets a customer approve or decline a sent quote from the status page.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->boolean('decided_by_customer')->default(false);
        });

        DB::unprepared(file_get_contents(database_path('sql/customer_quote_decision.sql')));
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS fn_customer_decide_quote(bigint, text)');

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn('decided_by_customer');
        });
    }
};
