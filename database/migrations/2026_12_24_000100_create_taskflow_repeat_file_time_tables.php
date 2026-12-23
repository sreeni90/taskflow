<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TaskFlow 0.2.0: repeat rules, files on cards and time entries.
 *
 * - A repeat rule lives on exactly one card, the open occurrence. Completing
 *   that card creates the next one and moves the rule to it, so reopening and
 *   completing an old card never makes a second copy.
 * - Card files reuse the starter's private attachments; task_files ties one
 *   attachment to one card and keeps it off the workspace Files page.
 * - Time entries are either finished (minutes set) or a running timer
 *   (started_at set, minutes null). A person has at most one running timer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_repeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('frequency', 16); // daily, weekly, monthly, yearly
            $table->unsignedSmallInteger('every')->default(1);
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            // The occurrence this card was created from, when it came from a repeat rule.
            $table->unsignedBigInteger('repeated_from_id')->nullable()->after('created_by');
            $table->index('repeated_from_id');
        });

        Schema::create('task_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attachment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['task_id', 'id']);
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The day the work counts for, in the project timezone.
            $table->date('spent_on');
            // Null while the timer runs.
            $table->unsignedInteger('minutes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['project_id', 'spent_on']);
            $table->index(['task_id', 'id']);
            $table->index(['user_id', 'minutes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('task_files');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['repeated_from_id']);
            $table->dropColumn('repeated_from_id');
        });
        Schema::dropIfExists('task_repeats');
    }
};
