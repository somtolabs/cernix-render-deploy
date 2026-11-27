<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('examinations')) {
            Schema::create('examinations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('exam_session_id');
                $table->string('reference_code', 40);
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->string('assessment_type', 20)->default('exam');
                $table->unsignedBigInteger('default_department_id')->nullable();
                $table->string('default_level', 3)->nullable();
                $table->date('default_exam_date')->nullable();
                $table->time('default_start_time')->nullable();
                $table->time('default_end_time')->nullable();
                $table->string('default_venue', 255)->nullable();
                $table->unsignedBigInteger('default_examiner_id')->nullable();
                $table->string('status', 20)->default('scheduled');
                $table->string('created_by', 100)->nullable();
                $table->timestamps();

                $table->foreign('exam_session_id')
                    ->references('session_id')
                    ->on('exam_sessions')
                    ->cascadeOnDelete();
                $table->unique(['exam_session_id', 'reference_code'], 'examinations_session_ref_unique');
                $table->index(['exam_session_id', 'assessment_type'], 'examinations_session_type_idx');
            });
        }

        if (Schema::hasTable('timetables') && ! Schema::hasColumn('timetables', 'examination_id')) {
            Schema::table('timetables', function (Blueprint $table) {
                $table->unsignedBigInteger('examination_id')->nullable()->after('exam_session_id');
                $table->foreign('examination_id')
                    ->references('id')
                    ->on('examinations')
                    ->nullOnDelete();
                $table->index(['examination_id', 'exam_date'], 'timetables_examination_date_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('timetables') && Schema::hasColumn('timetables', 'examination_id')) {
            Schema::table('timetables', function (Blueprint $table) {
                try {
                    $table->dropForeign(['examination_id']);
                } catch (\Throwable) {
                }
                try {
                    $table->dropIndex('timetables_examination_date_idx');
                } catch (\Throwable) {
                }
                $table->dropColumn('examination_id');
            });
        }

        Schema::dropIfExists('examinations');
    }
};
