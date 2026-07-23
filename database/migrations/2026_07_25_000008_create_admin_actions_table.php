<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Admin (Module 12). Audit log of privileged actions.
 *
 * Every admin mutation (confirm/reject a payment, approve/reject an employer or
 * job, resolve a report, toggle an ad, grant credits, …) appends one immutable
 * row here via App\Domains\Admin\Services\AdminAudit. The subject is referenced
 * BY VALUE so the log can point at any stream's row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('users')->cascadeOnDelete();

            $table->string('action');                          // confirm_payment|approve_employer|feature_job|…
            $table->string('subject_type')->nullable();        // by value
            $table->unsignedBigInteger('subject_id')->nullable();

            $table->text('note')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['admin_user_id', 'id']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
    }
};
