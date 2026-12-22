<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_and_update(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Your details');

        $this->actingAs($user)->put('/profile', ['name' => 'Sam', 'email' => $user->email, 'timezone' => 'Asia/Kolkata', 'theme' => 'dark'])
            ->assertStatus(303);

        $user->refresh();
        $this->assertSame(['Sam', 'Asia/Kolkata', 'dark'], [$user->name, $user->timezone, $user->theme]);
    }

    public function test_changing_email_needs_the_password_and_re_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', ['name' => 'Sam', 'email' => 'new@example.com', 'timezone' => 'UTC', 'theme' => 'system'])
            ->assertSessionHasErrors('current_password');
        $this->assertNotSame('new@example.com', $user->fresh()->email);

        $this->actingAs($user)->put('/profile', ['name' => 'Sam', 'email' => 'New@Example.com', 'timezone' => 'UTC', 'theme' => 'system', 'current_password' => 'password'])
            ->assertStatus(303);

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_password_change_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', ['current_password' => 'wrong', 'password' => 'another-long-pass-1', 'password_confirmation' => 'another-long-pass-1'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->actingAs($user)->put('/profile/password', ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrorsIn('password', 'password');
        $this->actingAs($user)->put('/profile/password', ['current_password' => 'password', 'password' => 'another-long-pass-1', 'password_confirmation' => 'another-long-pass-1'])
            ->assertStatus(303);

        $this->assertTrue(Hash::check('another-long-pass-1', $user->fresh()->password));
    }

    public function test_a_wrong_current_password_shows_only_beside_the_password_form(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->from('/profile')->followingRedirects()
            ->put('/profile/password', ['current_password' => 'wrong', 'password' => 'another-long-pass-1', 'password_confirmation' => 'another-long-pass-1'])
            ->getContent();

        $this->assertStringContainsString('id="pw-current-error"', $html);
        $this->assertStringNotContainsString('id="field-current_password-error"', $html);
        $this->assertSame(1, substr_count($html, 'role="alert"'));
    }
}
