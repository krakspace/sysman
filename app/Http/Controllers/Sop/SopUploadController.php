<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Services\AdminActivity;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SopUploadController extends Controller
{
    private const DIRECTORY = 'sop-uploads';

    public function index(Request $request): View
    {
        $uploads = $this->uploadsFor($request)->latest('created_at')->orderByDesc('id')->paginate(15);

        return view('pengelolaan.unggah-sop', compact('uploads'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('sopUpload', [
            'title' => ['bail', 'nullable', 'string', 'max:150'],
            'file' => ['bail', 'required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
        ], [
            'title.string' => __('Judul SOP harus berupa teks.'),
            'title.max' => __('Judul SOP maksimal :max karakter.'),
            'file.required' => __('Pilih berkas PDF.'),
            'file.file' => __('Berkas harus berupa PDF.'),
            'file.mimes' => __('Berkas harus berupa PDF.'),
            'file.extensions' => __('Gunakan nama berkas dengan ekstensi .pdf.'),
            'file.uploaded' => __('PDF gagal diterima. Coba unggah lagi.'),
            'file.max' => __('Ukuran PDF maksimal 10 MB.'),
        ], attributes: ['title' => __('Judul SOP'), 'file' => __('Berkas PDF')]);
        $file = $validated['file'];
        $originalName = $file->getClientOriginalName();
        $filenameTitle = trim(pathinfo($originalName, PATHINFO_FILENAME));
        $title = $validated['title'] ?? Str::limit(blank($filenameTitle) ? $originalName : $filenameTitle, 150, '');
        $id = (string) Str::uuid();
        $filename = $id.'.pdf';

        try {
            $storage = $this->storage();
            $path = $storage->putFileAs(self::DIRECTORY, $file, $filename, [
                'visibility' => 'private',
                'ContentType' => 'application/pdf',
            ]);
            if ($path === false) {
                throw new RuntimeException('RustFS did not store the uploaded SOP.');
            }
        } catch (Throwable $exception) {
            Log::warning('Could not upload a SOP to RustFS.', ['error' => $exception::class]);

            throw ValidationException::withMessages(['file' => __('Gagal mengunggah PDF ke RustFS. Coba lagi.')])
                ->errorBag('sopUpload');
        }

        $user = $request->user('web');
        $originalFilename = Str::limit($originalName, 240, '');
        $sizeBytes = (int) $file->getSize();

        try {
            DB::transaction(function () use ($id, $title, $originalFilename, $sizeBytes, $user): void {
                $saved = DB::table('sop_uploads')->insert([
                    'id' => $id,
                    'title' => $title,
                    'original_name' => $originalFilename,
                    'size_bytes' => $sizeBytes,
                    'uploaded_by' => $user->id,
                    'created_at' => now(),
                ]);
                if (! $saved) {
                    throw new RuntimeException('Could not record the uploaded SOP.');
                }

                AdminActivity::record(
                    $user,
                    'sop_upload',
                    $id,
                    $title,
                    'uploaded',
                    after: [
                        'original_name' => $originalFilename,
                        'size_bytes' => $sizeBytes,
                    ],
                );
            });
        } catch (Throwable $exception) {
            try {
                if (! $storage->delete($path)) {
                    Log::warning('Could not clean up a SOP upload in RustFS.', ['upload' => $id]);
                }
            } catch (Throwable $cleanupError) {
                Log::warning('Could not clean up a SOP upload in RustFS.', ['upload' => $id, 'error' => $cleanupError::class]);
            }

            throw $exception;
        }

        return to_route('pengelolaan.unggah-sop')->with('status', 'SOP berhasil diunggah.');
    }

    public function preview(Request $request, string $upload): StreamedResponse
    {
        [$stream, $name, $record] = $this->openUploadStream(
            $request,
            $upload,
            'Could not preview a SOP from RustFS.',
            'Berkas SOP tidak dapat ditampilkan. Coba lagi.',
        );
        AdminActivity::record(
            $request->user('web'),
            'sop_upload',
            $record->id,
            $record->title,
            'previewed',
            after: ['original_name' => $record->original_name],
        );

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; script-src 'none'; base-uri 'none'; form-action 'none'; object-src 'self'; frame-ancestors 'self'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }

    public function download(Request $request, string $upload): StreamedResponse
    {
        [$stream, $name, $record] = $this->openUploadStream(
            $request,
            $upload,
            'Could not download a SOP from RustFS.',
            'Berkas SOP tidak dapat diunduh. Coba lagi.',
        );
        AdminActivity::record(
            $request->user('web'),
            'sop_upload',
            $record->id,
            $record->title,
            'downloaded',
            after: ['original_name' => $record->original_name],
        );

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $name.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{0: resource, 1: string, 2: object}
     */
    private function openUploadStream(Request $request, string $upload, string $logMessage, string $failureMessage): array
    {
        $record = $this->uploadsFor($request)->find($upload);
        abort_unless($record, 404);

        try {
            $stream = $this->storage()->readStream(self::DIRECTORY.'/'.$record->id.'.pdf');
        } catch (Throwable $exception) {
            Log::warning($logMessage, ['error' => $exception::class]);
            $stream = null;
        }

        abort_unless(is_resource($stream), 503, __($failureMessage));
        $name = Str::slug(pathinfo($record->original_name, PATHINFO_FILENAME)) ?: 'sop';

        return [$stream, $name, $record];
    }

    private function uploadsFor(Request $request): Builder
    {
        $uploads = DB::table('sop_uploads');
        if (! EnsureSuperAdmin::allows($request)) {
            $uploads->where('uploaded_by', $request->user('web')->id);
        }

        return $uploads;
    }

    private function storage(): Filesystem
    {
        $settings = config()->array('filesystems.disks.rustfs');
        foreach (['endpoint', 'bucket', 'key', 'secret'] as $setting) {
            if (blank($settings[$setting] ?? null)) {
                throw new RuntimeException('RustFS is not configured.');
            }
        }

        return Storage::disk('rustfs');
    }
}
