<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Create the app login, or change its password. */
class UserCommand extends Command
{
    protected $signature = 'fronus:user {username : Login name for the Android app}';

    protected $description = 'Create the app user, or set a new password for it';

    public function handle(): int
    {
        $username = $this->argument('username');
        $password = $this->secret('Password (at least 8 characters)');
        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('Password must be at least 8 characters.');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['username' => $username]);
        $created = ! $user->exists;
        $user->name ??= $username;
        $user->email ??= $username.'@'.Str::lower(Str::slug(config('app.name'))).'.local';
        $user->password = $password;   // hashed by the model cast
        $user->save();

        if (! $created) {
            $user->tokens()->where('name', 'like', 'app:%')->delete();   // log out every phone
        }
        $this->info($created ? "Created user {$username}." : "Password changed for {$username}; app sessions were logged out.");

        return self::SUCCESS;
    }
}
