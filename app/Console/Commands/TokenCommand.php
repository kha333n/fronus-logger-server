<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Tokens for loggers (upload only). The app gets its tokens by logging in. */
class TokenCommand extends Command
{
    protected $signature = 'fronus:token
        {name? : Label for a new logger token, e.g. the ESPHome device name}
        {--list : List existing tokens}
        {--revoke= : Delete the token with this id}';

    protected $description = 'Create, list or revoke upload tokens for ESP32 loggers';

    public function handle(): int
    {
        $user = User::whereNotNull('username')->orderBy('id')->first();
        if (! $user) {
            $this->error('Create the user first: php artisan fronus:user <username>');

            return self::FAILURE;
        }

        if ($this->option('list')) {
            $this->table(['id', 'name', 'abilities', 'last used', 'created'], $user->tokens()->orderBy('id')->get()
                ->map(fn ($t) => [$t->id, $t->name, implode(',', $t->abilities), $t->last_used_at?->diffForHumans() ?? 'never', $t->created_at->toDateString()]));

            return self::SUCCESS;
        }
        if ($id = $this->option('revoke')) {
            $deleted = $user->tokens()->whereKey($id)->delete();
            $deleted ? $this->info("Token {$id} revoked.") : $this->error("No token {$id}.");

            return $deleted ? self::SUCCESS : self::FAILURE;
        }

        $name = $this->argument('name') ?? 'fronus-inverter';
        $token = $user->createToken('logger: '.$name, ['readings:write']);
        $this->info("Upload token for {$name} (shown once, put it in the logger's \"Backend token\"):");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
