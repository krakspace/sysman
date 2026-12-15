<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Dom\HTMLDocument;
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

        $login = $this->get(route('account.login'))->assertOk();
        $document = HTMLDocument::createFromString($login->getContent(), LIBXML_NOERROR);
        $this->assertSame('CAPTCHA code', $document->querySelector('label[for="captcha"]')->textContent);
        $this->assertSame('Refresh code', trim($document->querySelector('#captcha-refresh')->textContent));
        $this->assertSame('Light mode', $document->querySelector('[data-theme-toggle]')->getAttribute('data-light-label'));

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'id'])
            ->assertRedirect(route('dashboard'));

        $indonesian = $this->actingAs($user)->get(route('dashboard'));
        $indonesian->assertOk();
        $indonesian->assertSee('<html lang="id">', false);
        $indonesian->assertSee('Sistem Management SOP');

        $this->withSession(['locale' => 'en'])->post(route('account.logout'))
            ->assertRedirect(route('account.login'))->assertSessionHas('locale', 'en');
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->from(route('account.login'))
            ->post(route('locale.update'), ['locale' => 'fr'])
            ->assertRedirect(route('account.login'))
            ->assertSessionHasErrors('locale');
    }

    public function test_permission_labels_and_role_pagination_follow_the_selected_locale(): void
    {
        $this->authenticateSuperAdmin();
        $role = Role::findOrCreate('Koordinator 1', 'web');
        foreach (range(2, 25) as $number) {
            Role::findOrCreate("Koordinator {$number}", 'web');
        }
        $roles = route('admin.roles.index');
        $matrix = route('admin.users.permissions.index', ['role' => $role->uuid]);

        $this->from($roles)->post(route('locale.update'), ['locale' => 'en'])->assertRedirect($roles);
        $this->get($roles)->assertOk()->assertSeeText('Registered Roles')
            ->assertSeeText('Koordinator 1')->assertSeeHtml('Next &raquo;');
        $this->get($matrix)->assertOk()->assertSeeText('Make review decisions')
            ->assertSeeText('View inactive SOPs');

        $this->from($roles)->post(route('locale.update'), ['locale' => 'id'])->assertRedirect($roles);
        $this->get($roles)->assertOk()->assertSeeText('Peran Terdaftar')->assertSeeHtml('Berikutnya &raquo;');
        $this->get($matrix)->assertOk()->assertSeeText('Beri keputusan pemeriksaan')->assertSeeText('Lihat SOP tidak berlaku');
    }

    public function test_verification_table_translates_the_action_and_preserves_the_document_data(): void
    {
        $uuid = 'd0cf67b0-55e6-4c34-85fd-76dab1e9ee21';
        config(['sop.documents' => [
            $uuid => [
                'title' => 'Pemeriksaan Perangkat',
                'status' => 'Berlaku',
                'number' => 'SOP-001',
                'revision' => 2,
                'effective' => '15/12/2026',
                'sha256' => str_repeat('a', 64),
                'decisions' => [['action' => 'Penetapan', 'role' => 'Establisher', 'at' => '15/12/2026', 'uuid' => $uuid]],
            ],
        ]]);

        $response = $this->withSession(['locale' => 'en'])->get(route('verifikasi.publik', $uuid))->assertOk();

        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertSame('Action', $page->querySelector('table thead th')->textContent);
        $this->assertSame('Establishment', $page->querySelector('table tbody td')->textContent);
        $response->assertSeeText('Pemeriksaan Perangkat')->assertSeeText('Revision 2');
    }
}
