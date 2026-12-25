<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An account deleted on the server can be opened again under the same name while the item of
 * its cancelled service keeps the link, so `server_id` + `remote_key` is no longer unique.
 * Only one active service may hold an account; the Actions keep that rule.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_service_items', function (Blueprint $table) {
            // Added first: the `server_id` foreign key needs an index at every moment.
            $table->index(['server_id', 'remote_key']);
            $table->dropUnique(['server_id', 'remote_key']);
        });
    }

    /**
     * Reverse the migrations. Fails while an account is linked to more than one item.
     */
    public function down(): void
    {
        Schema::table('customer_service_items', function (Blueprint $table) {
            $table->unique(['server_id', 'remote_key']);
            $table->dropIndex(['server_id', 'remote_key']);
        });
    }
};
