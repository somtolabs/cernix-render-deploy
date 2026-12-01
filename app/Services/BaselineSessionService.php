<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class BaselineSessionService
{
    /**
     * Ensure registration has one usable session without closing custom sessions or rotating existing keys.
     */
    public function ensure(): int
    {
        return DB::transaction(function (): int {
            $identity = [
                'semester' => 'First Semester',
                'academic_year' => '2025/2026',
            ];
            $session = DB::table('exam_sessions')->where($identity)->first();
            $activeSessionExists = DB::table('exam_sessions')->where('is_active', true)->exists();
            $now = now();

            if (! $session) {
                $payload = $identity + [
                    'fee_amount' => 100000.00,
                    'aes_key' => bin2hex(random_bytes(32)),
                    'hmac_secret' => bin2hex(random_bytes(32)),
                    'is_active' => ! $activeSessionExists,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (! $activeSessionExists && \Illuminate\Support\Facades\Schema::hasColumn('exam_sessions', 'is_locked')) {
                    $payload['is_locked'] = true;
                    $payload['established_at'] = $now;
                    $payload['established_by'] = 'system-baseline';
                }

                return (int) DB::table('exam_sessions')->insertGetId($payload, 'session_id');
            }

            $updates = [];

            if ((float) $session->fee_amount <= 0) {
                $updates['fee_amount'] = 100000.00;
            }

            if (blank($session->aes_key)) {
                $updates['aes_key'] = bin2hex(random_bytes(32));
            }

            if (blank($session->hmac_secret)) {
                $updates['hmac_secret'] = bin2hex(random_bytes(32));
            }

            if (! $activeSessionExists) {
                $updates['is_active'] = true;
                if (\Illuminate\Support\Facades\Schema::hasColumn('exam_sessions', 'is_locked')) {
                    $updates['is_locked'] = true;
                    $updates['established_at'] = $session->established_at ?? $now;
                    $updates['established_by'] = $session->established_by ?? 'system-baseline';
                }
            } elseif ((bool) $session->is_active && \Illuminate\Support\Facades\Schema::hasColumn('exam_sessions', 'is_locked') && ! (bool) ($session->is_locked ?? false)) {
                $updates['is_locked'] = true;
                $updates['established_at'] = $session->established_at ?? $now;
                $updates['established_by'] = $session->established_by ?? 'system-baseline';
            }

            if ($updates !== []) {
                $updates['updated_at'] = $now;
                DB::table('exam_sessions')->where('session_id', $session->session_id)->update($updates);
            }

            return (int) $session->session_id;
        });
    }
}
