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
        $previewUrl = route('pengelolaan.unggah-sop.preview', $upload->id);
        $this->assertSame('', pathinfo((string) parse_url($previewUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
        $this->get($index)->assertOk()->assertSeeText('SOP Penggunaan Alat')->assertSeeText('Prosedur Alat.pdf')
            ->assertSeeHtml('enctype="multipart/form-data"')
            ->assertSeeHtml('href="'.$previewUrl.'"');
        $previewResponse = $this->get($previewUrl)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="prosedur-alat.pdf"')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'none'; base-uri 'none'; form-action 'none'; object-src 'self'; frame-ancestors 'self'")
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertStreamedContent($pdf);
        $cacheControl = (string) $previewResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->get(route('pengelolaan.unggah-sop.download', $upload->id))->assertOk()
            ->assertDownload('prosedur-alat.pdf')->assertStreamedContent($pdf);

        $this->assertDatabaseHas('admin_activities', [
            'actor_id' => $user->id,
            'actor_name' => $user->name,
            'target_type' => 'sop_upload',
            'target_id' => $upload->id,
            'target_name' => 'SOP Penggunaan Alat',
            'action' => 'uploaded',
        ]);
        $this->assertDatabaseHas('admin_activities', [
            'actor_id' => $user->id,
            'target_type' => 'sop_upload',
            'target_id' => $upload->id,
            'action' => 'previewed',
        ]);
        $this->assertDatabaseHas('admin_activities', [
            'actor_id' => $user->id,
            'target_type' => 'sop_upload',
            'target_id' => $upload->id,
            'action' => 'downloaded',
        ]);
        $activity = DB::table('admin_activities')->where('target_id', $upload->id)->where('action', 'uploaded')->sole();
        $changes = json_decode($activity->changes, true);
        $this->assertSame('Prosedur Alat.pdf', $changes['original_name']['after'] ?? null);
        $this->assertSame(strlen($pdf), $changes['size_bytes']['after'] ?? null);

        $this->authenticateSuperAdmin();
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'sop_upload']))->assertOk()
            ->assertSeeText('Log Aktivitas')
            ->assertSeeText($user->name)
            ->assertSeeText('SOP Penggunaan Alat')
            ->assertSeeText('Unggah SOP')
            ->assertSeeText('Diunggah')
            ->assertSeeText('Dipratinjau')
            ->assertSeeText('Diunduh')
            ->assertSeeText('Prosedur Alat.pdf');
    }

    public function test_pdf_upload_uses_the_filename_as_title_when_no_title_is_provided(): void
    {
        $this->configureRustfs();
        $disk = Storage::fake('rustfs');
        $user = $this->permittedUser();
        $index = route('pengelolaan.unggah-sop');
        $pdf = "%PDF-1.4\n%%EOF";

        $this->actingAs($user)->from($index)->post(route('pengelolaan.unggah-sop.store'), [
            'file' => UploadedFile::fake()->createWithContent('Prosedur Alat.pdf', $pdf),
        ])->assertRedirect($index)->assertSessionHasNoErrors();

        $upload = DB::table('sop_uploads')->sole();
        $this->assertSame('Prosedur Alat', $upload->title);
        $this->assertSame('Prosedur Alat.pdf', $upload->original_name);
        $disk->assertExists('sop-uploads/'.$upload->id.'.pdf', $pdf);
        $this->get($index)->assertOk()->assertDontSeeHtml('id="sop-upload-title"')->assertSeeText('Prosedur Alat.pdf');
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
        $uploadId = DB::table('sop_uploads')->sole()->id;
        $preview = route('pengelolaan.unggah-sop.preview', $uploadId);
        $download = route('pengelolaan.unggah-sop.download', $uploadId);

        $this->actingAs(User::factory()->create(['is_active' => true]))->get($preview)->assertForbidden();
        $this->actingAs($otherUser)->get($index)->assertOk()->assertDontSeeText('Arsip Unit Pemilik');
        $this->get($preview)->assertNotFound();
        $this->get($download)->assertNotFound();
        $this->authenticateSuperAdmin();
        $this->get($index)->assertOk()->assertSeeText('Arsip Unit Pemilik');
        $this->get($preview)->assertOk()->assertHeader('Content-Disposition', 'inline; filename="arsip.pdf"');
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
        $this->assertDatabaseCount('admin_activities', 0);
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
        $this->assertDatabaseCount('admin_activities', 0);
    }

    public function test_preview_returns_service_unavailable_when_rustfs_fails_to_open_stream(): void
    {
        $this->configureRustfs();
        Storage::fake('rustfs');
        $user = $this->permittedUser();
        $index = route('pengelolaan.unggah-sop');

        $this->actingAs($user)->post(route('pengelolaan.unggah-sop.store'), [
            'title' => 'SOP Gagal Stream',
            'file' => UploadedFile::fake()->createWithContent('gagal.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect($index);

        $upload = DB::table('sop_uploads')->sole();
        Storage::shouldReceive('disk')->once()->with('rustfs')->andThrow(new RuntimeException('Connection unavailable'));

        $this->get(route('pengelolaan.unggah-sop.preview', $upload->id))->assertStatus(503);
    }

    public function test_xss_payloads_in_metadata_are_escaped_and_html_disguised_as_pdf_is_rejected(): void
    {
        $this->configureRustfs();
        $disk = Storage::fake('rustfs');
        $user = $this->permittedUser();
        $index = route('pengelolaan.unggah-sop');

        $tmp = tempnam(sys_get_temp_dir(), 'xss');
        file_put_contents($tmp, '<html><script>alert(1)</script></html>');
        try {
            $this->actingAs($user)->from($index)->post(route('pengelolaan.unggah-sop.store'), [
                'title' => 'Disguised HTML',
                'file' => new UploadedFile($tmp, 'xss.pdf', 'application/pdf', null, true),
            ])->assertRedirect($index)->assertSessionHasErrors('file', errorBag: 'sopUpload');
        } finally {
            @unlink($tmp);
        }
        $this->assertDatabaseCount('sop_uploads', 0);
        $this->assertSame([], $disk->allFiles());

        $this->actingAs($user)->from($index)->post(route('pengelolaan.unggah-sop.store'), [
            'title' => 'SOP <script>alert("xss")</script>',
            'file' => UploadedFile::fake()->createWithContent('"><img src=x onerror=alert(1)>.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect($index)->assertSessionHasNoErrors();

        $upload = DB::table('sop_uploads')->sole();
        $this->get($index)->assertOk()
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);

        $disposition = (string) $this->get(route('pengelolaan.unggah-sop.preview', $upload->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'none'; base-uri 'none'; form-action 'none'; object-src 'self'; frame-ancestors 'self'")
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->headers->get('Content-Disposition');

        $this->assertMatchesRegularExpression('/^inline; filename="[a-z0-9-]+\.pdf"$/', $disposition);
        $this->assertStringNotContainsString('<', $disposition);
        $this->assertStringNotContainsString('>', $disposition);
        $this->assertStringNotContainsString(';', substr($disposition, strlen('inline; ')));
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
