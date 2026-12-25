<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $fields = [
        'sms_token',
        'whatsapp_token',
        'hotel_provider_token',
    ];

    public function up(): void
    {
        $this->rewriteTokens(encrypt: true);
    }

    public function down(): void
    {
        $this->rewriteTokens(encrypt: false);
    }

    private function rewriteTokens(bool $encrypt): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        $columns = array_values(array_filter(
            $this->fields,
            fn (string $field): bool => Schema::hasColumn('system_settings', $field),
        ));

        if ($columns === []) {
            return;
        }

        DB::table('system_settings')->orderBy('id')->each(function (object $row) use ($columns, $encrypt): void {
            $updates = [];

            foreach ($columns as $field) {
                $value = $row->{$field} ?? null;
                if (! is_string($value) || $value === '') {
                    continue;
                }

                $rewritten = $encrypt
                    ? $this->encryptIfPlain($value)
                    : $this->decryptIfEncrypted($value);

                if ($rewritten !== null && $rewritten !== $value) {
                    $updates[$field] = $rewritten;
                }
            }

            if ($updates !== []) {
                DB::table('system_settings')->where('id', $row->id)->update($updates);
            }
        });

        Cache::forget('system_settings.current');
    }

    private function encryptIfPlain(string $value): ?string
    {
        try {
            Crypt::decryptString($value);

            return null;
        } catch (DecryptException) {
            return Crypt::encryptString($value);
        }
    }

    private function decryptIfEncrypted(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
};
