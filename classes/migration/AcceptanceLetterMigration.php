<?php

/**
 * @file classes/migration/AcceptanceLetterMigration.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class AcceptanceLetterMigration
 *
 * @brief Creates the table that records every issued letter.
 */

namespace APP\plugins\generic\acceptanceLetter\classes\migration;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AcceptanceLetterMigration extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acceptance_letters')) {
            return;
        }

        Schema::create('acceptance_letters', function (Blueprint $table) {
            $table->bigInteger('letter_id')->autoIncrement();
            $table->bigInteger('context_id');
            $table->bigInteger('submission_id');
            $table->bigInteger('publication_id')->nullable();
            $table->string('letter_number', 191);
            $table->string('verification_code', 32);
            $table->string('download_token', 64);
            $table->string('file_name', 255)->nullable();
            $table->string('recipient_name', 255)->nullable();
            $table->string('recipient_email', 255)->nullable();
            $table->datetime('date_accepted')->nullable();
            $table->datetime('date_generated');
            $table->datetime('date_emailed')->nullable();
            $table->string('email_status', 16)->default('pending'); // pending|sent|failed|skipped
            $table->text('email_error')->nullable();
            $table->smallInteger('email_count')->default(0);
            $table->smallInteger('download_count')->default(0);
            $table->smallInteger('revoked')->default(0);
            $table->string('issued_by', 64)->nullable(); // 'auto' or a user id

            $table->unique(['context_id', 'submission_id'], 'acceptance_letters_submission_unique');
            $table->unique(['verification_code'], 'acceptance_letters_code_unique');
            $table->unique(['download_token'], 'acceptance_letters_token_unique');
            $table->index(['context_id'], 'acceptance_letters_context');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acceptance_letters');
    }
}
