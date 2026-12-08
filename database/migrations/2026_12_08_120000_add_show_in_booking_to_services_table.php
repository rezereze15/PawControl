<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers may only book services the admin marks "Show in booking" — the basic
 * ones pet owners ask for by name (vaccines, deworming, check-ups…). Treatment
 * services such as ICU or surgery stay for vets and billing but are not bookable.
 * The basic services themselves are added by BasicServicesSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->boolean('show_in_booking')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn('show_in_booking');
        });
    }
};
