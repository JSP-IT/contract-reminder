<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The demo data of the JSP Business Suite (POST /api/suite/demo) is marked, so that it can be removed again without
 * touching real data. In the settings row the flag means that the demo filled the organisation name, which was empty.
 */
return new class extends Migration
{
    private const TABLES = ['users', 'categories', 'partners', 'contracts', 'contract_documents', 'reminder_deliveries', 'settings'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('demo')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('demo');
            });
        }
    }
};
