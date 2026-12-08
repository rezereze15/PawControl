<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amendments are the audit trail of corrections to Completed medical records and are never
 * deleted (MedicalRecordAmendment guards this in PHP). The foreign key cascaded, so deleting
 * a record (or its pet) in the database silently removed the trail with it. Now the database
 * refuses: a medical record that has amendments can't be deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_record_amendments', function (Blueprint $table): void {
            $table->dropForeign(['medical_record_id']);
            $table->foreign('medical_record_id')->references('id')->on('medical_records')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('medical_record_amendments', function (Blueprint $table): void {
            $table->dropForeign(['medical_record_id']);
            $table->foreign('medical_record_id')->references('id')->on('medical_records')->cascadeOnDelete();
        });
    }
};
