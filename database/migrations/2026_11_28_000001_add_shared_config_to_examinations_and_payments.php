<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('examinations')) {
            Schema::table('examinations', function (Blueprint $table) {
                if (! Schema::hasColumn('examinations', 'payment_required')) {
                    $table->boolean('payment_required')->nullable()->after('assessment_type');
                }
                if (! Schema::hasColumn('examinations', 'shared_rrr_reference')) {
                    $table->string('shared_rrr_reference', 50)->nullable()->after('payment_required');
                }
                if (! Schema::hasColumn('examinations', 'remita_service_type_id')) {
                    $table->string('remita_service_type_id', 64)->nullable()->after('shared_rrr_reference');
                }
                if (! Schema::hasColumn('examinations', 'expected_fee_amount')) {
                    $table->decimal('expected_fee_amount', 12, 2)->nullable()->after('remita_service_type_id');
                }
            });
        }

        if (Schema::hasTable('payment_records')) {
            Schema::table('payment_records', function (Blueprint $table) {
                if (! Schema::hasColumn('payment_records', 'examination_id')) {
                    $table->unsignedBigInteger('examination_id')->nullable();
                    if (Schema::hasTable('examinations')) {
                        $table->foreign('examination_id')
                            ->references('id')
                            ->on('examinations')
                            ->nullOnDelete();
                    }
                    $table->index(['student_id', 'examination_id'], 'payment_records_student_exam_idx');
                }
                if (! Schema::hasColumn('payment_records', 'shared_source_rrr')) {
                    $table->string('shared_source_rrr', 50)->nullable();
                    $table->index('shared_source_rrr', 'payment_records_shared_source_idx');
                }
            });
        }

        if (Schema::hasTable('cernix_settings')) {
            $row = DB::table('cernix_settings')->where('key', 'system_name')->first();
            if ($row && strtoupper(trim((string) $row->value)) === 'CERNIX') {
                DB::table('cernix_settings')->where('key', 'system_name')->update([
                    'value'      => 'SAVES',
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_records')) {
            Schema::table('payment_records', function (Blueprint $table) {
                if (Schema::hasColumn('payment_records', 'shared_source_rrr')) {
                    try {
                        $table->dropIndex('payment_records_shared_source_idx');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('shared_source_rrr');
                }
                if (Schema::hasColumn('payment_records', 'examination_id')) {
                    try {
                        $table->dropForeign(['examination_id']);
                    } catch (\Throwable) {
                    }
                    try {
                        $table->dropIndex('payment_records_student_exam_idx');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('examination_id');
                }
            });
        }

        if (Schema::hasTable('examinations')) {
            Schema::table('examinations', function (Blueprint $table) {
                foreach (['expected_fee_amount', 'remita_service_type_id', 'shared_rrr_reference', 'payment_required'] as $col) {
                    if (Schema::hasColumn('examinations', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
