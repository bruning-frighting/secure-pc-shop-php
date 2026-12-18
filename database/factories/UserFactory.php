<?php

namespace Database\Factories;

use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Passwords;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'email_verified' => true,
            'password_hash' => Passwords::hash('MatKhau!2025xyz'),
            'full_name' => 'Nguyễn Văn '.fake()->firstName(),
            'phone_enc' => null,
            'phone_hash' => null,
            'phone_verified' => false,
            'address_enc' => null,
            'role' => 'customer',
            'is_active' => true,
            'failed_logins' => 0,
            'locked_until' => null,
            'totp_secret_enc' => null,
            'totp_enabled' => false,
            'totp_last_counter' => null,
            'mfa_email' => false,
            'mfa_sms' => false,
            'session_version' => 1,
        ];
    }

    /** Fixture kiểm thử: đặt cả các cột không nằm trong $fillable (role, mfa_*, session_version...). */
    public function newModel(array $attributes = []): User
    {
        return Model::unguarded(fn () => new User($attributes));
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'admin', 'mfa_email' => true]);
    }

    public function withPhone(string $normalizedPhone): static
    {
        return $this->state(fn () => [
            'phone_enc' => FieldCrypto::encrypt($normalizedPhone),
            'phone_hash' => FieldCrypto::phoneHash($normalizedPhone),
            'phone_verified' => true,
        ]);
    }
}
