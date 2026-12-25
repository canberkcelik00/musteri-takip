<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The digest e-mail is replaced by one-time alerts (U-45): what was e-mailed is remembered
     * here, and the digest settings go away.
     */
    public function up(): void
    {
        Schema::create('sent_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32);
            $table->unsignedBigInteger('subject_id');
            $table->date('on_date');
            $table->timestamp('sent_at');
            $table->unique(['kind', 'subject_id', 'on_date']);
        });

        DB::table('settings')
            ->whereIn('key', ['digest_frequency', 'digest_day_of_month', 'digest_time', 'digest_last_run_at'])
            ->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_alerts');
    }
};
