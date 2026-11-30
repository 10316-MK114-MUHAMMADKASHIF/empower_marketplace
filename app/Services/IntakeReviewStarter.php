<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\IntakeSubmissionStatus;
use App\Jobs\GenerateComplianceDocument;
use App\Models\ActivityLog;
use App\Models\GeneratedDocument;
use App\Models\IntakeSubmission;
use App\Models\IntakeUpload;
use App\Models\Order;

class IntakeReviewStarter
{
    /**
     * Moves a Submitted submission to Under Review. AI document generation does NOT start here:
     * the compliance team reviews the client's answers and uploads first, then clicks "Generate
     * Documents" on the submission page (generateDocuments()).
     */
    public function start(IntakeSubmission $submission): void
    {
        if ($submission->status !== IntakeSubmissionStatus::Submitted) {
            return;
        }

        $submission->update(['status' => IntakeSubmissionStatus::UnderReview, 'under_review_started_at' => now()]);

        ActivityLog::record(
            'submission.under_review',
            "Submission for order #{$submission->order_id} moved to under review.",
            user: auth()->user(),
            order: $submission->order,
            subject: $submission,
        );
    }

    /**
     * The admin's "Generate Documents" click: starts AI generation of every document the package
     * includes and every document built from the client's uploads. Safe to click again: anything
     * already generated is skipped, so a repeat click only picks up what's new or missing.
     * Uploads still being read are picked up when they finish (ProcessIntakeUpload).
     */
    public function generateDocuments(IntakeSubmission $submission): void
    {
        $submission->update([
            'documents_generation_started_at' => now(),
            'documents_generation_started_by' => auth()->id(),
        ]);

        ActivityLog::record(
            'submission.documents_generation_started',
            "Document generation started for order #{$submission->order_id}.",
            user: auth()->user(),
            order: $submission->order,
            subject: $submission,
        );

        $this->dispatchIncludedDocuments($submission->order);

        $submission->load('intakeUploads');

        if ($submission->allUploadsProcessed()) {
            $this->dispatchUploadDocuments($submission);
        }
    }

    public function dispatchIncludedDocuments(Order $order): void
    {
        $includedTypes = $order->package?->included_document_types ?? [];

        // Excludes Pending rows deliberately — ensureExpectedDocumentsExist() pre-creates those
        // as placeholders the moment the admin page loads, so their presence alone can't mean
        // "already generated." Only a status past Pending means generation was attempted.
        $alreadyGeneratedTypes = GeneratedDocument::where('order_id', $order->id)
            ->where('status', '!=', DocumentStatus::Pending)
            ->pluck('document_type');

        foreach ($includedTypes as $typeValue) {
            $documentType = DocumentType::tryFrom($typeValue);

            // Manual-upload-only reports (SRA, Mini Audit, Exclusions Screening) are never
            // generated: their placeholder waits on the submission page for an admin's upload.
            if ($documentType === null || $documentType->isManualUploadOnly() || $alreadyGeneratedTypes->contains($documentType)) {
                continue;
            }

            GenerateComplianceDocument::dispatch($order, $documentType);
        }
    }

    /**
     * Generation is driven entirely by which questionnaires the client actually
     * uploaded — not by package tier. Each uploaded questionnaire type triggers
     * generation of its one matching manual; an upload with no matching manual
     * (e.g. a retired/generic intake type) triggers nothing.
     */
    public function dispatchUploadDocuments(IntakeSubmission $submission): void
    {
        $order = $submission->order()->with('user.practice.oshaLocations')->first();
        $oshaLocations = $order->user->practice?->oshaLocations ?? collect();

        $uploadedQuestionnaireTypes = $submission->intakeUploads->map(fn ($u) => $u->upload_type)->unique();

        foreach ($uploadedQuestionnaireTypes as $uploadType) {
            $docType = DocumentType::forQuestionnaireType($uploadType);

            if ($docType === null) {
                continue;
            }

            if ($docType->isPerUpload()) {
                // Only for uploads that don't already have a *successfully generated* document —
                // this method re-runs any time allUploadsProcessed() flips back to true, which now
                // also happens when the client sends one MORE document from the Dashboard well
                // after the first batch was already reviewed and approved. Without this guard,
                // that later run would loop over every upload of this type the submission has
                // ever received and silently regenerate (revoking the approval of) documents that
                // have nothing to do with what was just uploaded. A Failed or not-yet-existing
                // document is still (re)dispatched here, same as before — e.g. the admin's
                // "regenerate extraction" retry action relies on exactly that.
                $completedUploadIds = GeneratedDocument::where('order_id', $order->id)
                    ->where('document_type', $docType)
                    ->where('status', DocumentStatus::Completed)
                    ->whereNotNull('intake_upload_id')
                    ->pluck('intake_upload_id');

                $submission->intakeUploads
                    ->where('upload_type', $uploadType)
                    ->reject(fn (IntakeUpload $upload) => $completedUploadIds->contains($upload->id))
                    // An encounter list isn't a policy document to review 1:1 — it feeds the
                    // Advanced tier's Coding & Documentation Mini Audit report instead (see
                    // GenerateComplianceDocument::generateAiSynthesizedReport()), dispatched
                    // separately per-order via the package's included_document_types.
                    ->reject(fn (IntakeUpload $upload) => $upload->document_category === 'encounter_list')
                    ->each(fn (IntakeUpload $upload) => GenerateComplianceDocument::dispatch($order, $docType, null, $upload));

                continue;
            }

            if ($docType->isPerLocation()) {
                foreach ($oshaLocations as $location) {
                    GenerateComplianceDocument::dispatch($order, $docType, $location);
                }

                if ($oshaLocations->isEmpty()) {
                    // Generate without a location if none configured
                    GenerateComplianceDocument::dispatch($order, $docType);
                }
            } else {
                GenerateComplianceDocument::dispatch($order, $docType);
            }
        }
    }
}
