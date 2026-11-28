<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Files\FileVault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileManagerController extends Controller
{
    public function __construct(private FileVault $vault) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->vault->ensureEmployee($user);

        $area = $request->query('area');
        if (! in_array($area, [FileVault::HR, FileVault::DOCUMENTS, FileVault::PAYROLLS], true)) {
            $area = null;
        }

        $boxes = [
            [
                'key' => FileVault::HR,
                'count' => $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::HR)),
            ],
            [
                'key' => FileVault::DOCUMENTS,
                'count' => $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::DOCUMENTS)),
            ],
            [
                'key' => FileVault::PAYROLLS,
                'count' => $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::PAYROLLS)),
            ],
        ];

        $files = [];
        $canWrite = false;
        $canDelete = false;
        if ($area) {
            $files = $this->vault->listFiles(
                $this->vault->employeeAreaPath($user, $area),
                'files.download'
            );
            $canWrite = $area === FileVault::DOCUMENTS;
            $canDelete = $area === FileVault::DOCUMENTS;
        }

        return Inertia::render('Files/Index', [
            'area' => $area,
            'boxes' => $boxes,
            'files' => $files,
            'canWrite' => $canWrite,
            'canDelete' => $canDelete,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip'],
        ]);

        $user = $request->user();
        $directory = $this->vault->employeeAreaPath($user, FileVault::DOCUMENTS);
        $name = $this->vault->store($directory, $request->file('file'));
        $path = $directory.'/'.$name;

        $this->vault->recordUpload(
            'user',
            $user->id,
            trim(($user->first_name ?? '').' '.($user->last_name ?? '')),
            $user->id,
            $path,
            FileVault::DOCUMENTS,
        );
        $this->vault->notifyAdminsOfJustificatif($user, $name);

        return redirect()->route('files.index', ['area' => FileVault::DOCUMENTS])
            ->with('success', __('files.uploaded', ['name' => $name]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $path = $this->vault->normalize($validated['path']);
        abort_unless($this->vault->employeeOwnsPath($user, $path), 403);
        abort_unless($this->vault->areaFromEmployeePath($user, $path) === FileVault::DOCUMENTS, 403);
        abort_if($this->vault->isPayrollPath($path), 403);

        $this->vault->deleteFile($path);

        return redirect()->route('files.index', ['area' => FileVault::DOCUMENTS])
            ->with('success', __('files.deleted'));
    }

    public function download(Request $request): StreamedResponse
    {
        $user = $request->user();
        $path = $this->vault->normalize($request->query('path'));
        abort_unless($this->vault->employeeOwnsPath($user, $path), 403);

        return $this->vault->download($path);
    }
}
