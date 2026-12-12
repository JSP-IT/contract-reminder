<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contract drafts made from another app of JSP-IT Business Suite (POST /api/suite/contract-drafts), for example from an
 * accepted quotation in Quotation Calculator, remember where they came from (the app, the title of the record there and
 * its address) and the caller's idempotency key with a fingerprint of the request, so that the same key from the same
 * person gives the same draft again and never a second one. The draft itself is the new status `draft`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('source_app', 40)->nullable();
            $table->string('source_title', 200)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('idempotency_key', 80)->nullable();
            $table->foreignId('idempotency_user_id')->nullable()->constrained('users')->nullOnDelete();
            // SHA-256 (hex) of the request, so that the key with another request is refused.
            $table->string('idempotency_fingerprint', 64)->nullable();
            $table->unique(['idempotency_user_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropUnique(['idempotency_user_id', 'idempotency_key']);
            $table->dropConstrainedForeignId('idempotency_user_id');
            $table->dropColumn(['source_app', 'source_title', 'source_url', 'idempotency_key', 'idempotency_fingerprint']);
        });
    }
};
