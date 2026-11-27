<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rcsa_templates', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('approved')->after('is_active');
            $table->foreignId('proposed_by_user_id')->nullable()->after('approval_status')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('proposed_by_branch_id')->nullable()->after('proposed_by_user_id')
                ->constrained('branches')->nullOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->after('proposed_by_branch_id')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by_user_id');
            $table->text('review_notes')->nullable()->after('reviewed_at');
            $table->index('approval_status');
        });
    }

    public function down(): void
    {
        Schema::table('rcsa_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proposed_by_user_id');
            $table->dropConstrainedForeignId('proposed_by_branch_id');
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropColumn([
                'approval_status',
                'reviewed_at',
                'review_notes',
            ]);
        });
    }
};
