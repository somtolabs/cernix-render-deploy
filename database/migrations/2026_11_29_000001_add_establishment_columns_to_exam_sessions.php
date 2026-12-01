<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('exam_sessions')) {
            return;
        }

        Schema::table('exam_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('exam_sessions', 'is_locked')) {
                $table->boolean('is_locked')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('exam_sessions', 'established_at')) {
                $table->timestamp('established_at')->nullable()->after('is_locked');
            }
            if (! Schema::hasColumn('exam_sessions', 'established_by')) {
                $table->string('established_by', 100)->nullable()->after('established_at');
            }
        });

        DB::table('exam_sessions')
            ->where('is_active', true)
            ->whereNull('established_at')
            ->update([
                'is_locked' => true,
                'established_at' => now(),
                'established_by' => 'system-baseline',
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('exam_sessions')) {
            return;
        }

        Schema::table('exam_sessions', function (Blueprint $table) {
            foreach (['established_by', 'established_at', 'is_locked'] as $column) {
                if (Schema::hasColumn('exam_sessions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
