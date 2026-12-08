<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('applications');

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_listing_id');
            $table->unsignedBigInteger('candidate_profile_id');
            $table->string('status')->default('submitted')->index();
            $table->text('cover_letter')->nullable();
            $table->timestamps();

            $table->foreign('job_listing_id', 'fk_applications_job_listing')
                ->references('id')->on('job_listings')->restrictOnDelete();
            $table->foreign('candidate_profile_id', 'fk_applications_candidate_profile')
                ->references('id')->on('candidate_profiles')->restrictOnDelete();

            $table->index('job_listing_id');
            $table->index('candidate_profile_id');
            $table->unique(['job_listing_id', 'candidate_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
