<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A partner whose details were copied from another app of JSP-IT Business Suite (the directory of Quotation Calculator,
 * GET /api/suite/directory) remembers where they came from: the app, the name of the record there and its address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('source_app', 40)->nullable();
            $table->string('source_title', 200)->nullable();
            $table->string('source_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['source_app', 'source_title', 'source_url']);
        });
    }
};
