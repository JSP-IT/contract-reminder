<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a contract's value means for the cash flow (GET /api/suite/cashflow, for Cashflow Planner of JSP-IT Business
 * Suite): whether it is a cost that the organisation pays (a supplier, a lease, a licence) or income that it is paid (a
 * customer contract), and the VAT rate that is added to the value, which is entered without VAT. Existing contracts are
 * costs, as nearly every contract kept here is, and their VAT is not known.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('value_direction', 10)->default('cost');
            // Per cent, for example 25.50; null when not known.
            $table->decimal('value_vat_rate', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['value_direction', 'value_vat_rate']);
        });
    }
};
