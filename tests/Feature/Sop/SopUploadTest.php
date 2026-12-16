<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SopUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_permitted_user_can_upload_a_private_pdf_and_download_it_from_the_list(): void
    {
        $this->configureRustfs();
        $disk = Storage::fake('rustfs');
        $user = $this->permittedUser();
        $pdf = "%PDF-1.4\n%%EOF";
        $index = route('pengelolaan.unggah-sop');

        $this->actingAs($user)->from($index)->post(route('pengelolaan.unggah-sop.store'), [
            'title' => 'SOP Penggunaan Alat',
            'file' => UploadedFile::fake()->createWithContent('Prosedur Alat.pdf', $pdf),
        ])->assertRedirect($index)->assertSessionHasNoErrors();

        $upload = DB::table('sop_uploads')->sole();
        $this->assertSame($user->id, $upload->uploaded_by);
        $this->assertSame('Prosedur Alat.pdf', $upload->original_name);
        $disk->assertExists('sop-uploads/'.$upload->id.'.pdf', $pdf);
        $this->get($index)->assertOk()->assertSeeText('SOP Penggunaan Alat')->assertSeeText('Prosedur Alat.pdf')
            ->assertSeeHtml('enctype="multipart/form-data"');
        $this->get(route('pengelolaan.unggah-sop.download', $upload->id))->assertOk()
            ->assertDownload('prosedur-alat.pdf')->assertStreamedContent($pdf);
    }

    public function test_access_requires_the_page_permission_and_users_cannot_see_each_others_uploads(): void
    {
        $this->configureRustfs();
        Storage::fake('rustfs');
        $owner = $this->permittedUser();
        $otherUser = $this->permittedUser();
        $index = route('pengelolaan.unggah-sop');
        $store = route('pengelolaan.unggah-sop.store');
        $this->get($index)->assertRedirect(route('account.login'));
        $this->actingAs(User::factory()->create(['is_active' => true]))->post($store)->assertForbidden();

        $this->actingAs($owner)->post($store, [
            'title' => 'Arsip Unit Pemilik',
            'file' => UploadedFile::fake()->createWithContent('arsip.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect($index);
        $download = route('pengelolaan.unggah-sop.download', DB::table('sop_uploads')->sole()->id);

        $this->actingAs($otherUser)->get($index)->assertOk()->assertDontSeeText('Arsip Unit Pemilik');
        $this->get($download)->assertNotFound();
        $this->authenticateSuperAdmin();
        $this->get($index)->assertOk()->assertSeeText('Arsip Unit Pemilik');
        $this->get($download)->assertOk()->assertDownload('arsip.pdf');
    }

    public function test_invalid_files_are_rejected_before_they_reach_rustfs(): void
    {
        $this->configureRustfs();
        $disk = Storage::fake('rustfs');
        $user = $this->permittedUser();
        $index = route('pengelolaan.unggah-sop');

        $invalid = $this->actingAs($user)->from($index)->post(route('pengelolaan.unggah-sop.store'), [
            'title' => 'Salah format',
            'file' => UploadedFile::fake()->create('dokumen.pdf', 20, 'text/plain'),
        ])->assertRedirect($index)->assertSessionHasErrors('file', errorBag: 'sopUpload');
        $sessionCookie = $invalid->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue());

        $this->get($index)->assertOk()->assertSeeHtml('data-modal-open')->assertSeeText('Berkas harus berupa PDF.');
        $this->assertDatabaseCount('sop_uploads', 0);
        $this->assertSame([], $disk->allFiles());
    }

    public function test_a_rustfs_failure_returns_a_form_error_without_creating_a_list_entry(): void
    {
        $this->configureRustfs();
        Storage::shouldReceive('disk')->once()->with('rustfs')->andThrow(new RuntimeException('Connection unavailable'));
        $user = $this->permittedUser();
        $index = route('pengelolaan.unggah-sop');

        $this->actingAs($user)->from($index)->post(route('pengelolaan.unggah-sop.store'), [
            'title' => 'Dokumen saat penyimpanan tidak tersedia',
            'file' => UploadedFile::fake()->createWithContent('prosedur.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect($index)->assertSessionHasErrors('file', errorBag: 'sopUpload');
        $this->assertDatabaseCount('sop_uploads', 0);
    }

    private function permittedUser(): User
    {
        $role = Role::findOrCreate('Pengunggah SOP', 'web');
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission('pengelolaan.unggah-sop'), 'web'));
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function configureRustfs(): void
    {
        config([
            'filesystems.disks.rustfs.endpoint' => 'https://rustfs.example.test',
            'filesystems.disks.rustfs.bucket' => 'test-bucket',
            'filesystems.disks.rustfs.key' => 'test-key',
            'filesystems.disks.rustfs.secret' => 'test-secret',
        ]);
    }
}
