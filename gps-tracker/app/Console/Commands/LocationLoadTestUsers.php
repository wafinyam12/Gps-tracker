<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;

class LocationLoadTestUsers extends Command
{
    protected $signature = 'loadtest:location-users
        {--count=50 : Number of new dummy Sales accounts, 1–100}
        {--cleanup= : Disable accounts and revoke tokens belonging to this preparation run ID}';

    protected $description = 'Prepare isolated dummy accounts for staging location load tests';

    public function handle(): int
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (! in_array($host, ['crm-sales.utomo-dev.xyz', 'localhost', '127.0.0.1', '[::1]'], true)) {
            $this->error('Perintah ini hanya untuk staging/localhost. Periksa APP_URL; production tidak diizinkan.');

            return self::FAILURE;
        }

        if ($this->option('cleanup') !== null) {
            return $this->cleanup((string) $this->option('cleanup'));
        }

        $rawCount = (string) $this->option('count');
        if (! ctype_digit($rawCount) || (int) $rawCount < 1 || (int) $rawCount > 100) {
            $this->error('count harus bilangan bulat 1–100.');

            return self::FAILURE;
        }
        $role = Role::where('name', 'sales')->where('guard_name', 'web')->first();
        if (! $role) {
            $this->error('Role sales pada guard web belum tersedia. Jalankan seeder role proyek terlebih dahulu.');

            return self::FAILURE;
        }

        $runId = Str::lower(Str::random(12));
        $filename = 'location-loadtest-'.$runId.'.json';
        $password = Hash::make(Str::random(48));
        $expiresAt = now()->addDay();
        $count = (int) $rawCount;
        DB::transaction(function () use ($runId, $filename, $password, $expiresAt, $count, $role) {
            $actors = [];
            for ($index = 1; $index <= $count; $index++) {
                $user = User::create([
                    'name' => "Loadtest Sales {$index} [{$runId}]",
                    'username' => "loadtest_{$runId}_{$index}",
                    'email' => "{$runId}.{$index}@loadtest.invalid",
                    'password' => $password,
                    'is_active' => true,
                ]);
                $user->assignRole($role);
                $actors[] = [
                    'user_id' => $user->id,
                    'username' => $user->username,
                    'token' => $user->createToken('location-loadtest-'.$runId, ['*'], $expiresAt)->plainTextToken,
                    'latitude' => -6.2,
                    'longitude' => 106.8,
                ];
            }
            $saved = Storage::disk('local')->put($filename, json_encode([
                'run_id' => $runId,
                'created_at' => now()->toISOString(),
                'expires_at' => $expiresAt->toISOString(),
                'users' => $actors,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
            if (! $saved) {
                throw new RuntimeException('Tidak dapat menulis file token privat; pembuatan akun dibatalkan.');
            }
        });

        $this->info("Dibuat {$count} akun dummy baru. Run ID persiapan: {$runId}");
        $this->line('File token privat: '.Storage::disk('local')->path($filename));
        $this->line('Token berlaku 24 jam. Gunakan file ini pada --tokens saat menjalankan skrip PHP/Node.');
        $this->line("Sesudah pengujian: php artisan loadtest:location-users --cleanup={$runId}");

        return self::SUCCESS;
    }

    private function cleanup(string $runId): int
    {
        if (! preg_match('/^[a-z0-9]{12}$/', $runId)) {
            $this->error('Run ID persiapan tidak valid; gunakan ID dari perintah pembuat akun.');

            return self::FAILURE;
        }
        $count = DB::transaction(function () use ($runId) {
            $users = User::where('email', 'like', $runId.'.%@loadtest.invalid')->get()
                ->filter(fn (User $user) => str_starts_with($user->username, 'loadtest_'.$runId.'_'));
            foreach ($users as $user) {
                $user->tokens()->delete();
                $user->update(['is_active' => false]);
            }

            return $users->count();
        });
        Storage::disk('local')->delete('location-loadtest-'.$runId.'.json');
        $this->info("Dinonaktifkan {$count} akun dummy dan token dicabut. Data ping hasil uji tetap tersimpan.");

        return self::SUCCESS;
    }
}
