<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two-factor secrets and recovery codes were stored in plaintext.
     * They are now encrypted at rest via model casts; encrypt any
     * legacy plaintext rows in place. Already-encrypted payloads
     * (or payloads that no longer decrypt after key rotation, which
     * look encrypted) are left untouched.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        foreach (DB::table('users')->get(['id', 'two_factor_secret', 'two_factor_recovery_codes']) as $user) {
            $updates = [];

            if (! empty($user->two_factor_secret) && ! $this->looksEncrypted((string) $user->two_factor_secret)) {
                $updates['two_factor_secret'] = Crypt::encryptString((string) $user->two_factor_secret);
            }

            if (! empty($user->two_factor_recovery_codes) && ! $this->looksEncrypted((string) $user->two_factor_recovery_codes)) {
                $updates['two_factor_recovery_codes'] = Crypt::encryptString((string) $user->two_factor_recovery_codes);
            }

            if ($updates !== []) {
                DB::table('users')->where('id', $user->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: secrets must not be written back
        // to plaintext by a rollback.
    }

    private function looksEncrypted(string $value): bool
    {
        $decoded = base64_decode($value, true);

        if ($decoded === false) {
            return false;
        }

        $json = json_decode($decoded, true);

        return is_array($json) && isset($json['iv'], $json['value'], $json['mac']);
    }
};
