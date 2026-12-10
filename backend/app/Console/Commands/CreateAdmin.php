<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email : Administrator email} {--name= : Display name}';

    protected $description = 'Provision an administrator with a privately prompted password';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command interactively to enter the password privately.');

            return self::FAILURE;
        }

        $email = Str::lower(trim($this->argument('email')));
        $name = trim($this->option('name') ?? (string) $this->ask('Display name'));
        $validator = Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Password (at least 12 characters; maximum 72 bytes)', false);
        $confirmation = $this->secret('Confirm password', false);
        if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72 ||
            str_contains($password, "\0") || $password !== $confirmation) {
            $this->error('The passwords must match and meet the stated length limits.');

            return self::FAILURE;
        }

        try {
            $user = DB::transaction(function () use ($name, $email, $password): User {
                // Serialize allocation across concurrent provisioning commands.
                $counter = DB::table('public_id_sequences')->where('prefix', 'PPAD');
                $sequence = (int) $counter->lockForUpdate()->firstOrFail()->next_number;
                $role = Role::query()->where('name', Role::ADMIN)->firstOrFail();
                if (User::query()->where('email', $email)->exists()) {
                    throw new DomainException('That email is already in use. No account was changed.');
                }

                if ($sequence > 9999) {
                    throw new DomainException('The administrator ID range is exhausted.');
                }

                $user = new User(compact('name', 'email', 'password'));
                $user->public_id = sprintf('PPAD%04d', $sequence);
                $user->save();
                $user->roles()->attach($role);
                $counter->update(['next_number' => $sequence + 1]);

                return $user;
            }, 3);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Created administrator {$user->public_id}.");

        return self::SUCCESS;
    }
}
