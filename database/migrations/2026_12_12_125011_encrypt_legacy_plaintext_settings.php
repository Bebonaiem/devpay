<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Settings are stored through the encrypted cast on the Setting model,
     * but rows written before that cast (or via raw DB inserts) hold
     * plaintext. Reading those through the model throws a
     * DecryptException. Encrypt every legacy plaintext row in place;
     * already-encrypted rows (and rows that merely look encrypted but no
     * longer decrypt, e.g. after APP_KEY rotation) are left untouched.
     */
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('settings')) {
            return;
        }

        foreach (DB::table('settings')->get(['key', 'value']) as $row) {
            $raw = $row->value;

            if ($raw === null || $raw === '') {
                continue;
            }

            try {
                Crypt::decryptString((string) $raw);

                continue; // Already encrypted and readable.
            } catch (Throwable) {
                // Not decryptable: either legacy plaintext (encrypt it now)
                // or a corrupt/rotated-key payload (detectable shape — skip
                // those so an operator can intervene instead of destroying
                // the ciphertext).
                if ($this->looksEncrypted((string) $raw)) {
                    continue;
                }

                DB::table('settings')
                    ->where('key', $row->key)
                    ->update(['value' => Crypt::encryptString((string) $raw)]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: decrypted-at-rest values must not be
        // written back by a rollback.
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
