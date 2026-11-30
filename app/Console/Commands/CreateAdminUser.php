<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('zylvexa:create-admin {--name= : Full name} {--email= : Email address used to sign in}')]
#[Description('Create (or promote) a user who can sign in to the admin dashboard')]
class CreateAdminUser extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = $this->option('name') ?: text('Name', required: true);
        $email = $this->option('email') ?: text('Email address', required: true);

        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null) {
            $existing->update(['is_admin' => true]);
            $this->components->info("{$email} already exists and can now sign in to /admin.");

            return self::SUCCESS;
        }

        $password = password('Password', required: true, hint: 'At least 8 characters.');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            ['name' => ['required', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'password' => [Password::defaults(), 'min:8']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);

        $this->components->info("Admin {$email} created. Sign in at ".url('/admin'));

        return self::SUCCESS;
    }
}
