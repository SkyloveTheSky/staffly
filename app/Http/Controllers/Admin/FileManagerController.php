<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\User;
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
        $admin = Admin::findOrFail(session('admin_id'));
        $this->vault->ensureCompany();

        $employees = User::query()
            ->select('id', 'first_name', 'last_name', 'position')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $view = $request->query('view', 'home');
        if (! in_array($view, ['home', 'company', 'employee'], true)) {
            $view = 'home';
        }

        $payload = [
            'admin' => $admin,
            'view' => $view,
            'employees' => $employees,
            'recent' => $this->vault->recent(),
            'company_count' => $this->vault->countFiles(FileVault::COMPANY),
            'selected_user' => null,
            'area' => null,
            'sections' => [],
            'counts' => null,
        ];

        if ($view === 'company') {
            $payload['sections'] = [[
                'key' => FileVault::COMPANY,
                'can_upload' => true,
                'can_delete' => true,
                'files' => $this->vault->listFiles(FileVault::COMPANY, 'admin.files.download'),
            ]];
        }

        if ($view === 'employee') {
            $user = User::query()->find($request->integer('user_id'));
            if (! $user) {
                $payload['view'] = 'home';
            } else {
                $this->vault->ensureEmployee($user);
                $payload['selected_user'] = [
                    'id' => $user->id,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                ];
                $area = $request->query('area');
                if (! in_array($area, ['documents', 'photos', 'payrolls'], true)) {
                    $area = null;
                }
                $payload['area'] = $area;
                $payload['counts'] = [
                    'documents' => $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::HR))
                        + $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::DOCUMENTS)),
                    'photos' => $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::PHOTOS)),
                    'payrolls' => $this->vault->countFiles($this->vault->employeeAreaPath($user, FileVault::PAYROLLS)),
                ];

                if ($area === 'documents') {
                    $payload['sections'] = [
                        [
                            'key' => FileVault::HR,
                            'can_upload' => true,
                            'can_delete' => true,
                            'files' => $this->vault->listFiles(
                                $this->vault->employeeAreaPath($user, FileVault::HR),
                                'admin.files.download'
                            ),
                        ],
                        [
                            'key' => FileVault::DOCUMENTS,
                            'can_upload' => false,
                            'can_delete' => true,
                            'files' => $this->vault->listFiles(
                                $this->vault->employeeAreaPath($user, FileVault::DOCUMENTS),
                                'admin.files.download'
                            ),
                        ],
                    ];
                } elseif ($area === 'photos') {
                    $payload['sections'] = [[
                        'key' => FileVault::PHOTOS,
                        'can_upload' => true,
                        'can_delete' => true,
                        'files' => $this->vault->listFiles(
                            $this->vault->employeeAreaPath($user, FileVault::PHOTOS),
                            'admin.files.download'
                        ),
                    ]];
                } elseif ($area === 'payrolls') {
                    $payload['sections'] = [[
                        'key' => FileVault::PAYROLLS,
                        'can_upload' => false,
                        'can_delete' => false,
                        'files' => $this->vault->listFiles(
                            $this->vault->employeeAreaPath($user, FileVault::PAYROLLS),
                            'admin.files.download'
                        ),
                    ]];
                }
            }
        }

        return Inertia::render('Admin/Files/Index', $payload);
    }

    public function mkdir(): RedirectResponse
    {
        return back()->withErrors(['name' => __('files.folder_forbidden')]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'view' => ['required', 'in:company,employee'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'section' => ['required', 'in:company,hr,images'],
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip'],
        ]);

        $admin = Admin::find(session('admin_id'));
        $section = $validated['section'];
        $user = null;
        $directory = FileVault::COMPANY;

        if ($validated['view'] === 'company') {
            abort_unless($section === FileVault::COMPANY, 403);
            $this->vault->ensureCompany();
        } else {
            $user = User::query()->findOrFail($validated['user_id'] ?? 0);
            abort_unless(in_array($section, [FileVault::HR, FileVault::PHOTOS], true), 403);
            $directory = $this->vault->employeeAreaPath($user, $section);
        }

        $name = $this->vault->store($directory, $request->file('file'));
        $path = $directory.'/'.$name;
        $this->vault->recordUpload(
            'admin',
            $admin?->id,
            $this->vault->adminActorName($admin),
            $user?->id,
            $path,
            $section,
        );

        if ($user && in_array($section, [FileVault::HR, FileVault::PHOTOS], true)) {
            $this->vault->notifyEmployeeOfDeposit($user, $name);
        }

        return $this->backToView($validated['view'], $user, $section)
            ->with('success', __('files.uploaded', ['name' => $name]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'view' => ['nullable', 'in:home,company,employee'],
            'user_id' => ['nullable', 'integer'],
            'area' => ['nullable', 'string', 'max:32'],
        ]);

        $path = $this->vault->normalize($validated['path']);
        abort_if($this->vault->isPayrollPath($path), 403);

        $allowed = $this->vault->isCompanyPath($path);
        $user = null;
        if (! $allowed && isset($validated['user_id'])) {
            $user = User::query()->find($validated['user_id']);
            $allowed = $user && $this->vault->employeeOwnsPath($user, $path);
        }
        abort_unless($allowed, 403);

        $this->vault->deleteFile($path);

        $view = $validated['view'] ?? 'home';
        $area = $validated['area'] ?? null;

        return $this->redirectAfter($view, $user, $area)
            ->with('success', __('files.deleted'));
    }

    public function download(Request $request): StreamedResponse
    {
        $path = $this->vault->normalize($request->query('path'));
        abort_unless($this->vault->isCompanyPath($path) || str_starts_with($path, 'employees/'), 403);

        return $this->vault->download($path);
    }

    private function backToView(string $view, ?User $user, string $section): RedirectResponse
    {
        $area = match ($section) {
            FileVault::HR => 'documents',
            FileVault::PHOTOS => 'photos',
            default => null,
        };

        return $this->redirectAfter($view, $user, $area);
    }

    private function redirectAfter(string $view, ?User $user, ?string $area): RedirectResponse
    {
        $query = ['view' => $view];
        if ($user) {
            $query['user_id'] = $user->id;
        }
        if ($area) {
            $query['area'] = $area;
        }

        return redirect()->route('admin.files.index', $query);
    }
}
