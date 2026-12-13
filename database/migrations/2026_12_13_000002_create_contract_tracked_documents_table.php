<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents that a contract requires, such as an insurance certificate or a licence, added to another app of JSP-IT
 * Business Suite that tracks their expiry (POST /api/suite/documents), normally Document Expiry Tracker: the document's
 * id, title and address there, and its expiry status as that app last told it (GET /api/suite/documents?ids=).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_tracked_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            // The other app's id (e.g. document-expiry-tracker) and the document's id there.
            $table->string('app', 40);
            $table->string('document_id', 80);
            $table->string('title', 200);
            $table->string('url', 500)->nullable();
            // valid, expiring, expired, no_expiry or archived; null until the app has told it.
            $table->string('status', 20)->nullable();
            $table->date('expiry_on')->nullable();
            $table->date('renewed_on')->nullable();
            // When the app was last asked; each document is asked at most once a minute.
            $table->timestamp('status_checked_at')->nullable();
            // The Idempotency-Key of the request that added it, so that sending the form again gives the same document.
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('added_at');
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
            $table->unique(['contract_id', 'app', 'document_id'], 'contract_tracked_documents_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_tracked_documents');
    }
};
