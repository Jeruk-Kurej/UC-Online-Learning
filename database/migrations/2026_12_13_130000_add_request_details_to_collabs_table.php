<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collabs', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('recipient_id')->constrained('businesses')->nullOnDelete();
            $table->text('message')->nullable()->after('status');
            $table->string('reject_reason')->nullable()->after('message');
            $table->string('reject_note', 300)->nullable()->after('reject_reason');
            $table->timestamp('rejected_at')->nullable()->after('reject_note');
            $table->unsignedTinyInteger('reject_count')->default(0)->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('collabs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['message', 'reject_reason', 'reject_note', 'rejected_at', 'reject_count']);
        });
    }
};
