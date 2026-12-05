<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrections to Completed (locked) medical records. Append-only: a row keeps the text
 * before and after, who asked and why, and who approved or rejected it. Rows are never
 * edited after review or deleted (enforced in MedicalRecordAmendment).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_record_amendments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_record_id')->constrained('medical_records')->cascadeOnDelete();
            $table->string('field', 32);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('reason');
            $table->string('status', 16)->default('Pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            // The owner's queue (by status, newest first) and a record's history.
            $table->index(['status', 'created_at']);
            $table->index(['medical_record_id', 'field', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_amendments');
    }
};
