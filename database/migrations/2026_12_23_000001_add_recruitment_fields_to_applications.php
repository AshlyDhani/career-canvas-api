<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recruitment workspace: an application no longer has to come from a signed-in
 * candidate. An employer can add an applicant by hand or import a spreadsheet
 * of them (people who applied by email, walk-ins, referrals), so the applicant's
 * own details live on the application row.
 *
 *  - `candidate_user_id` becomes nullable (no account behind an imported row).
 *  - `applicant_*` hold the name and contact shown to the employer. Site
 *    applications are stamped with the account's name and email when they are
 *    made; existing rows are back-filled here.
 *  - `source`, `rating`, `tags`, `cv_path` are the employer's own working data.
 *  - `application_interviews` holds the interviews booked for an application.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel's own column change adds "drop identity if exists", which
        // PostgreSQL before version 10 (9.6 on the shared hosting) rejects.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table applications alter column candidate_user_id drop not null');
        } else {
            Schema::table('applications', function (Blueprint $table) {
                $table->unsignedBigInteger('candidate_user_id')->nullable()->change();
            });
        }

        Schema::table('applications', function (Blueprint $table) {
            $table->string('applicant_name')->nullable();
            $table->string('applicant_email')->nullable();
            $table->string('applicant_phone', 40)->nullable();
            $table->string('source', 40)->default('site');     // site|manual|import|referral|email|agency|other
            $table->unsignedTinyInteger('rating')->nullable(); // 1 to 5, the employer's own score
            $table->json('tags')->nullable();
            $table->string('cv_path')->nullable();             // private disk; added or imported applicants only
            $table->string('cv_original_name')->nullable();
            $table->timestamp('status_changed_at')->nullable();

            $table->index(['job_post_id', 'applicant_email']);
        });

        // Portable on PostgreSQL 9.6+ and SQLite alike (no UPDATE ... FROM).
        DB::statement(
            'update applications set '
            .'applicant_name = (select name from users where users.id = applications.candidate_user_id), '
            .'applicant_email = (select email from users where users.id = applications.candidate_user_id) '
            .'where candidate_user_id is not null and applicant_name is null'
        );

        Schema::create('application_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(45);
            $table->string('mode', 20)->default('in_person');  // in_person|phone|video
            $table->string('location', 500)->nullable();       // address, phone number or meeting link
            $table->text('notes')->nullable();                 // private to the employer
            $table->string('outcome', 20)->default('scheduled'); // scheduled|passed|failed|no_show|cancelled
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_interviews');

        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex(['job_post_id', 'applicant_email']);
            $table->dropColumn([
                'applicant_name', 'applicant_email', 'applicant_phone', 'source', 'rating',
                'tags', 'cv_path', 'cv_original_name', 'status_changed_at',
            ]);
        });
    }
};
