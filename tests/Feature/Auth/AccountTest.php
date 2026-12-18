<?php

namespace Tests\Feature\Auth;

use App\Models\Order;
use App\Services\FieldCrypto;
use App\Services\Passwords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_profile_page_requires_login(): void
    {
        $this->get(route('account.profile'))->assertRedirect(route('auth.login'));
    }

    public function test_changing_phone_requires_current_password(): void
    {
        $user = $this->makeUser(['phone' => '0912345678']);
        $this->signIn($user);

        $this->post(route('account.profile.store'), [
            'full_name' => 'Nguyễn Văn A',
            'phone' => '0977777777',
            'province' => '',
            'ward' => '',
            'street' => '',
        ])->assertSessionHasErrors('current_password');

        $this->assertSame('0912345678', FieldCrypto::decrypt($user->fresh()->phone_enc));
    }

    public function test_change_password_requires_correct_current_password(): void
    {
        $user = $this->makeUser();
        $this->signIn($user);

        $this->post(route('account.change_password.store'), [
            'current_password' => 'khong-dung-mat-khau',
            'password' => 'MatKhauMoi!2025abc',
            'confirm' => 'MatKhauMoi!2025abc',
        ])->assertSessionHas('danger', 'Mật khẩu hiện tại không đúng.');

        $this->assertSame(1, $user->fresh()->session_version);
        $this->assertTrue(Passwords::verify(self::PASSWORD, $user->fresh()->password_hash));
    }

    public function test_user_cannot_view_another_users_order(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        (new Order())->forceFill([
            'user_id' => $owner->id,
            'order_code' => 'PCABCDEFGHIJK',
            'payment_method' => 'cod',
            'subtotal' => 0,
            'total' => 0,
            'recipient_name' => 'Nguyễn Văn A',
            'phone_enc' => FieldCrypto::encrypt('0912345678'),
            'province_code' => '01',
            'ward_code' => '001',
            'address_enc' => FieldCrypto::encrypt('Số 1'),
        ])->save();

        $this->signIn($other)
            ->get(route('account.order_detail', ['code' => 'PCABCDEFGHIJK']))
            ->assertNotFound();
    }
}
