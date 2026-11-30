<?php

use App\Enums\IntakeSubmissionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When an admin clicked "Generate Documents" on the submission page. AI document generation no
 * longer starts on its own when the client submits: it waits for this. Submissions already past
 * Submitted had generation started automatically under the old flow, so they're backfilled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intake_submissions', function (Blueprint $table) {
            $table->timestamp('documents_generation_started_at')->nullable()->after('under_review_started_at');
            $table->foreignId('documents_generation_started_by')->nullable()->after('documents_generation_started_at')->constrained('users')->nullOnDelete();
        });

        DB::table('intake_submissions')
            ->whereNotIn('status', [IntakeSubmissionStatus::Draft->value, IntakeSubmissionStatus::Pending->value, IntakeSubmissionStatus::Submitted->value])
            ->update(['documents_generation_started_at' => DB::raw('COALESCE(under_review_started_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('intake_submissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('documents_generation_started_by');
            $table->dropColumn('documents_generation_started_at');
        });
    }
};
