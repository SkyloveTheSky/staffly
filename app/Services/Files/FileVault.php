<?php

namespace App\Services\Files;

use App\Models\Admin;
use App\Models\FileActivity;
use App\Models\User;
use App\Services\Inbox\Inbox;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileVault
{
    public const COMPANY = 'company';

    public const HR = 'hr';

    public const DOCUMENTS = 'documents';

    public const PHOTOS = 'images';

    public const PAYROLLS = 'payrolls';

    /** @var list<string> */
    public const EMPLOYEE_AREAS = [self::HR, self::DOCUMENTS, self::PHOTOS, self::PAYROLLS];

    public function disk(): FilesystemAdapter
    {
        $disk = Storage::disk('public');
        if (! $disk instanceof FilesystemAdapter) {
            abort(500, 'Le disque public est indisponible.');
        }

        return $disk;
    }

    public function ensureCompany(): string
    {
        $disk = $this->disk();
        $disk->makeDirectory(self::COMPANY);

        return self::COMPANY;
    }

    public function ensureEmployee(User $user): string
    {
        $disk = $this->disk();
        $root = $user->employeeFolder();
        $disk->makeDirectory($root);
        foreach (self::EMPLOYEE_AREAS as $area) {
            $disk->makeDirectory($root.'/'.$area);
        }

        return $root;
    }

    public function employeeAreaPath(User $user, string $area): string
    {
        abort_unless(in_array($area, self::EMPLOYEE_AREAS, true), 404);

        return $this->ensureEmployee($user).'/'.$area;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listFiles(string $directory, string $downloadRoute, array $extraQuery = []): array
    {
        $disk = $this->disk();
        if (! $disk->directoryExists($directory)) {
            return [];
        }

        return collect($disk->files($directory))
            ->reject(fn (string $file) => str_starts_with(basename($file), '.'))
            ->map(fn (string $file) => $this->filePayload($file, $downloadRoute, $extraQuery))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function countFiles(string $directory): int
    {
        $disk = $this->disk();
        if (! $disk->directoryExists($directory)) {
            return 0;
        }

        return collect($disk->files($directory))
            ->reject(fn (string $file) => str_starts_with(basename($file), '.'))
            ->count();
    }

    /**
     * @param  array<string, mixed>  $extraQuery
     * @return array<string, mixed>
     */
    public function filePayload(string $file, string $downloadRoute, array $extraQuery = []): array
    {
        $disk = $this->disk();
        try {
            $mime = $disk->mimeType($file) ?: '';
        } catch (\Throwable) {
            $mime = '';
        }

        $isImage = str_starts_with($mime, 'image/');
        $isPdf = $mime === 'application/pdf' || str_ends_with(strtolower($file), '.pdf');

        return [
            'name' => basename($file),
            'path' => $file,
            'size' => $disk->size($file),
            'mime' => $mime,
            'modified' => $disk->lastModified($file),
            'url' => '/storage/'.ltrim($file, '/'),
            'preview' => $isImage || $isPdf,
            'preview_kind' => $isImage ? 'image' : ($isPdf ? 'pdf' : null),
            'download' => route($downloadRoute, array_merge($extraQuery, ['path' => $file])),
        ];
    }

    public function store(string $directory, UploadedFile $file): string
    {
        $name = $this->safeName($file->getClientOriginalName());
        $this->disk()->putFileAs($directory, $file, $name);

        return $name;
    }

    public function deleteFile(string $path): void
    {
        $path = $this->normalize($path);
        abort_if($path === '' || $this->isProtectedDirectory($path), 403);
        $disk = $this->disk();
        abort_unless($disk->exists($path) && ! $disk->directoryExists($path), 404);
        $disk->delete($path);
    }

    public function download(string $path): StreamedResponse
    {
        $path = $this->normalize($path);
        $disk = $this->disk();
        abort_unless($path !== '' && $disk->exists($path), 404);

        return $disk->download($path);
    }

    public function recordUpload(string $actorType, ?int $actorId, string $actorName, ?int $userId, string $path, string $area): void
    {
        if (! Schema::hasTable('file_activities')) {
            return;
        }

        FileActivity::query()->create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'user_id' => $userId,
            'path' => $path,
            'file_name' => basename($path),
            'area' => $area,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 10): array
    {
        if (! Schema::hasTable('file_activities')) {
            return [];
        }

        $disk = $this->disk();

        return FileActivity::query()
            ->with('user:id,first_name,last_name')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->filter(fn (FileActivity $row) => $disk->exists($row->path))
            ->take($limit)
            ->map(function (FileActivity $row) {
                $user = $row->user;

                return [
                    'id' => $row->id,
                    'name' => $row->file_name,
                    'path' => $row->path,
                    'area' => $row->area,
                    'actor_name' => $row->actor_name,
                    'user_id' => $row->user_id,
                    'user_name' => $user ? trim($user->first_name.' '.$user->last_name) : null,
                    'created_at' => $row->created_at?->toIso8601String(),
                    'download' => route('admin.files.download', ['path' => $row->path]),
                ];
            })
            ->values()
            ->all();
    }

    public function notifyEmployeeOfDeposit(User $user, string $fileName): void
    {
        app(Inbox::class)->notifyUser(
            $user->id,
            'file',
            trans('files.notif_hr_title', [], 'fr'),
            trans('files.notif_hr_body', ['name' => $fileName], 'fr'),
            route('files.index', ['area' => self::HR], absolute: false),
        );
    }

    public function notifyAdminsOfJustificatif(User $user, string $fileName): void
    {
        $who = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
        app(Inbox::class)->notifyAdmins(
            'file',
            trans('files.notif_admin_title', ['who' => $who], 'fr'),
            trans('files.notif_admin_body', ['name' => $fileName], 'fr'),
            route('admin.files.index', ['view' => 'employee', 'user_id' => $user->id, 'area' => 'documents'], absolute: false),
        );
    }

    public function adminActorName(?Admin $admin): string
    {
        if (! $admin) {
            return 'RH';
        }

        return trim(($admin->first_name_admin ?? '').' '.($admin->name_admin ?? '')) ?: 'RH';
    }

    public function isPayrollPath(string $path): bool
    {
        $path = $this->normalize($path);

        return str_contains('/'.$path.'/', '/'.self::PAYROLLS.'/');
    }

    public function isCompanyPath(string $path): bool
    {
        $path = $this->normalize($path);

        return $path === self::COMPANY || str_starts_with($path, self::COMPANY.'/');
    }

    public function employeeOwnsPath(User $user, string $path): bool
    {
        $root = $user->employeeFolder();
        $path = $this->normalize($path);

        return $path === $root || str_starts_with($path, $root.'/');
    }

    public function areaFromEmployeePath(User $user, string $path): ?string
    {
        $root = $user->employeeFolder();
        $path = $this->normalize($path);
        if (! str_starts_with($path, $root.'/')) {
            return null;
        }
        $relative = substr($path, strlen($root) + 1);
        $area = explode('/', $relative)[0] ?? '';

        return in_array($area, self::EMPLOYEE_AREAS, true) ? $area : null;
    }

    public function normalize(?string $path): string
    {
        $path = str_replace('\\', '/', (string) $path);
        $path = trim($path, '/');
        if ($path === '' || $path === '.') {
            return '';
        }

        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            abort_if($part === '..', 403);
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    public function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\pL\pN ._-]+/u', '-', $name) ?: 'fichier';

        return trim($name, '.-') ?: 'fichier';
    }

    private function isProtectedDirectory(string $path): bool
    {
        if ($path === self::COMPANY || $path === 'employees') {
            return true;
        }
        foreach (self::EMPLOYEE_AREAS as $area) {
            if (str_ends_with($path, '/'.$area) || $path === $area) {
                return true;
            }
        }

        return false;
    }
}
