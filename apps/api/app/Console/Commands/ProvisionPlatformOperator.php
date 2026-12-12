<?php

namespace App\Console\Commands;

use App\Models\PlatformOperator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProvisionPlatformOperator extends Command
{
    protected $signature = 'platform:operator {email} {--role=cs}';

    protected $description = 'Create a platform support operator with a private password prompt';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $identity = Validator::make(['email' => $email, 'role' => $this->option('role')], [
            'email' => ['required', 'email', 'max:255', 'unique:platform_operators,email'],
            'role' => ['required', Rule::in(PlatformOperator::ROLES)],
        ]);
        if ($identity->fails()) {
            $this->error($identity->errors()->first());

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Operator name'));
        $password = $this->secret('Password (12 to 72 bytes)', false);
        $confirmation = $this->secret('Confirm password', false);
        if ($name === '' || mb_strlen($name) > 255 || ! is_string($password)
            || strlen($password) < 12 || strlen($password) > 72 || $password !== $confirmation) {
            $this->error('Name or password failed validation.');

            return self::FAILURE;
        }

        PlatformOperator::create($identity->validated() + ['name' => $name, 'password' => $password]);
        $this->info('Platform operator created.');

        return self::SUCCESS;
    }
}
