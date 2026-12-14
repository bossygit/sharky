<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Mail\AdminPasswordResetMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'nouveau-mot-de-passe-2026';

    private function user(string $role): User
    {
        $user = User::factory()->create(['email' => $role.'@nasande.test']);
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function submit(User $user, string $token, string $password = self::NEW_PASSWORD)
    {
        return $this->post(route('admin.password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    public function test_login_page_links_to_the_forgot_password_form(): void
    {
        $this->get(route('admin.login'))->assertOk()->assertSee(route('admin.password.request'), false);
        $this->get(route('admin.password.request'))->assertOk();
    }

    public function test_back_office_account_receives_a_link_built_from_app_url(): void
    {
        Mail::fake();
        config(['app.url' => 'https://nasande.cg']);
        $user = $this->user('order-manager');

        $this->withHeader('Host', 'attaquant.example')
            ->post(route('admin.password.email'), ['email' => ' '.strtoupper($user->email).' '])
            ->assertSessionHas('status');

        Mail::assertSent(AdminPasswordResetMail::class, fn (AdminPasswordResetMail $mail) => $mail->hasTo($user->email)
            && str_starts_with($mail->url, 'https://nasande.cg/admin/password/reset/'));
    }

    public function test_customer_and_unknown_addresses_get_the_same_answer_and_no_mail(): void
    {
        Mail::fake();
        $customer = $this->user('customer');
        $admin = $this->user('admin');

        $expected = $this->post(route('admin.password.email'), ['email' => $admin->email])->getSession()->get('status');
        Mail::fake();

        foreach ([$customer->email, 'inconnu@nasande.test'] as $email) {
            $this->post(route('admin.password.email'), ['email' => $email])->assertSessionHas('status', $expected);
        }

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $customer->email]);
    }

    public function test_reset_changes_the_password_closes_sessions_and_the_link_works_once(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->user('admin');
        DB::table('sessions')->insert(['id' => 'ancienne', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::createToken($user);

        $this->get(route('admin.password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();
        $this->submit($user, $token)->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'ancienne']);
        $this->submit($user, $token, 'encore-un-autre-secret')->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_bad_token_expired_token_and_short_password_are_refused(): void
    {
        $user = $this->user('admin');
        $before = $user->password;

        $this->submit($user, 'jeton-faux')->assertSessionHasErrors('email');

        $token = Password::createToken($user);
        $this->submit($user, $token, 'court')->assertSessionHasErrors('password');
        $this->travel(61)->minutes();
        $this->submit($user, $token)->assertSessionHasErrors('email');

        $this->assertSame($before, $user->fresh()->password);
    }

    public function test_link_requests_are_rate_limited(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.password.email'), ['email' => 'x@nasande.test'])->assertRedirect();
        }

        $this->post(route('admin.password.email'), ['email' => 'x@nasande.test'])->assertStatus(429);
    }
}
