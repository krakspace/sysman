<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SopNumberingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_follows_the_highest_number_in_the_selected_unit(): void
    {
        $this->authenticateSuperAdmin();
        DB::table('sops')->insert([
            ['id' => 1, 'code' => 'KM_ICT_999', 'organization_code' => 'ICT', 'revision_number' => 1, 'deleted_at' => null],
            ['id' => 2, 'code' => 'KM_ICT_999', 'organization_code' => 'ICT', 'revision_number' => 2, 'deleted_at' => null],
            ['id' => 3, 'code' => 'KM_ICT_1000', 'organization_code' => 'ICT', 'revision_number' => 1, 'deleted_at' => now()],
            ['id' => 4, 'code' => 'KM_ICT_2000-OLD', 'organization_code' => 'ICT', 'revision_number' => 1, 'deleted_at' => null],
            ['id' => 5, 'code' => 'KM_HC_3000', 'organization_code' => 'HC', 'revision_number' => 1, 'deleted_at' => null],
            ['id' => 6, 'code' => null, 'organization_code' => 'ICT', 'revision_number' => 1, 'deleted_at' => null],
        ]);

        $this->withSession(['locale' => 'id'])->get(route('administrasi.aturan-penomoran', ['unit' => 'ICT']))
            ->assertOk()
            ->assertSeeText('Nomor SOP baru diberikan saat penetapan akhir.')
            ->assertSeeText('KM_HC_3000')
            ->assertSeeTextInOrder(['Nomor terakhir', 'KM_ICT_1000', 'Perkiraan nomor berikutnya', 'KM_ICT_1001'])
            ->assertDontSeeText('KM_ICT_2000-OLD');
        $this->assertDatabaseHas('sops', ['id' => 6, 'code' => null]);
    }

    public function test_unit_without_a_number_previews_its_first_number(): void
    {
        $this->fakeMasterDataOrganizations();
        $this->authenticateSuperAdmin();

        $this->withSession(['locale' => 'id'])->get(route('administrasi.aturan-penomoran', ['unit' => 'QA']))
            ->assertOk()
            ->assertSeeTextInOrder(['Nomor terakhir', 'Belum ada nomor', 'Perkiraan nomor berikutnya', 'KM_QA_001']);
    }

    public function test_invalid_unit_leaves_the_preview_unselected(): void
    {
        $this->authenticateSuperAdmin();

        $this->withSession(['locale' => 'id'])->get(route('administrasi.aturan-penomoran', ['unit' => ['ICT']]))
            ->assertOk()
            ->assertSeeText('Pilih unit untuk melihat nomor terakhir dan perkiraan nomor berikutnya.');
    }

    public function test_guests_are_redirected_to_sign_in(): void
    {
        $this->get(route('administrasi.aturan-penomoran'))->assertRedirect(route('account.login'));
    }

    public function test_numbering_rules_are_forbidden_for_regular_users(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        $this->get(route('administrasi.aturan-penomoran'))->assertForbidden();
    }
}
