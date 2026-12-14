<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_locale_is_indonesian(): void
    {
        $response = $this->get(route('account.login'));

        $response->assertOk();
        $response->assertSee('<html lang="id">', false);
        $response->assertSee('Masuk ke akun');
        $response->assertSee('data-locale-switcher="id"', false);
    }

    public function test_user_can_switch_locale_between_indonesian_and_english(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect(route('dashboard'));

        $english = $this->actingAs($user)->get(route('dashboard'));
        $english->assertOk();
        $english->assertSee('<html lang="en">', false);
        $english->assertSee('SOP Management System');
        $english->assertSee('data-locale-switcher="en"', false);

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'id'])
            ->assertRedirect(route('dashboard'));

        $indonesian = $this->actingAs($user)->get(route('dashboard'));
        $indonesian->assertOk();
        $indonesian->assertSee('<html lang="id">', false);
        $indonesian->assertSee('Sistem Management SOP');
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->from(route('account.login'))
            ->post(route('locale.update'), ['locale' => 'fr'])
            ->assertRedirect(route('account.login'))
            ->assertSessionHasErrors('locale');
    }
}
