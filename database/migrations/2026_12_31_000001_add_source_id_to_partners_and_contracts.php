<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A partner copied from another app of Business Suite and a contract draft made from one keep the id of the record there
 * (such as `customer:12` or `quote:42`) beside its app, name and address. Earlier records have no id, and need none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('source_id', 80)->nullable();
            $table->index(['source_app', 'source_id']);
        });
        Schema::table('contracts', fn (Blueprint $table) => $table->string('source_id', 80)->nullable());
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropIndex(['source_app', 'source_id']);
            $table->dropColumn('source_id');
        });
        Schema::table('contracts', fn (Blueprint $table) => $table->dropColumn('source_id'));
    }
};
