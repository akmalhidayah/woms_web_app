<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EquipmentInspectionApproval;
use App\Models\HppSignature;
use App\Models\InitialWorkSignature;
use App\Models\LhppBastSignature;
use App\Models\QualityControlSignature;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserPanelController extends Controller
{
    private const DEFAULT_NEW_USER_PASSWORD = 'bengkelmesin123';

    public function index(Request $request): View
    {
        $role = $request->string('role')->toString();
        $search = trim((string) $request->input('search', ''));

        $allowedRoles = User::roles();
        if (! in_array($role, $allowedRoles, true)) {
            $role = User::ROLE_USER;
        }

        $users = User::query()
            ->when($role, fn ($query) => $query->where('role', $role))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('nomor_hp', 'like', '%'.$search.'%')
                        ->orWhere('inisial', 'like', '%'.$search.'%')
                        ->orWhere('role', 'like', '%'.$search.'%')
                        ->orWhere('admin_role', 'like', '%'.$search.'%');
                });
            })
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $roleCounts = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        return view('admin.user-panel.index', [
            'users' => $users,
            'role' => $role,
            'search' => $search,
            'roleLabels' => User::roleLabels(),
            'adminRoleOptions' => User::adminRoleOptions(),
            'defaultPassword' => self::DEFAULT_NEW_USER_PASSWORD,
            'summaryCounts' => collect(User::roleLabels())->mapWithKeys(
                fn (string $label, string $value): array => [$value => (int) ($roleCounts[$value] ?? 0)]
            ),
            'initialCreateModal' => [
                'open' => session('user_panel_modal') === 'create',
                'form' => [
                    'name' => (string) old('name', ''),
                    'email' => (string) old('email', ''),
                    'nomor_hp' => (string) old('nomor_hp', ''),
                    'inisial' => (string) old('inisial', ''),
                    'role' => (string) old('role', $role),
                    'admin_role' => (string) old('admin_role', User::ADMIN_ROLE_ADMIN),
                ],
            ],
            'initialEditModal' => [
                'open' => session('user_panel_modal') === 'edit',
                'action' => session('user_panel_edit_action', ''),
                'form' => [
                    'name' => (string) old('name', ''),
                    'email' => (string) old('email', ''),
                    'nomor_hp' => (string) old('nomor_hp', ''),
                    'inisial' => (string) old('inisial', ''),
                    'role' => (string) old('role', $role),
                    'admin_role' => (string) old('admin_role', User::ADMIN_ROLE_ADMIN),
                ],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->canManageRequestedRole($request->user(), $request->input('role'))) {
            return redirect()
                ->route('admin.user-panel.index', ['role' => $request->input('role', User::ROLE_USER)])
                ->with('error', 'Anda tidak memiliki izin untuk membuat user dengan tipe tersebut.');
        }

        $validator = Validator::make($request->all(), $this->rules($request));

        if ($validator->fails()) {
            return redirect()
                ->route('admin.user-panel.index', ['role' => $request->input('role', User::ROLE_USER)])
                ->withErrors($validator)
                ->withInput()
                ->with('user_panel_modal', 'create');
        }

        $validated = $validator->validated();

        User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'nomor_hp' => $this->nullableTrim($validated['nomor_hp'] ?? null),
            'inisial' => $this->nullableTrim($validated['inisial'] ?? null),
            'role' => $validated['role'],
            'admin_role' => $validated['role'] === User::ROLE_ADMIN ? $validated['admin_role'] : null,
            'password' => self::DEFAULT_NEW_USER_PASSWORD,
        ]);

        return redirect()
            ->route('admin.user-panel.index', ['role' => $validated['role']])
            ->with('success', 'Pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $returnTo = $this->returnRouteParameters($request, $request->input('role', $user->role));

        if (! $this->canManageExistingUser($request->user(), $user)) {
            return redirect()
                ->route('admin.user-panel.index', $returnTo)
                ->with('error', 'Anda tidak memiliki izin untuk mengubah user ini.');
        }

        if (! $this->canManageRequestedRole($request->user(), $request->input('role', $user->role))) {
            return redirect()
                ->route('admin.user-panel.index', $returnTo)
                ->with('error', 'Anda tidak memiliki izin untuk mengubah user ke tipe tersebut.');
        }

        if ($request->user()->isSuperAdmin() && $request->user()->is($user)) {
            $requestedRole = $request->input('role', $user->role);
            $requestedAdminRole = $request->input('admin_role', $user->resolvedAdminRole());

            if ($requestedRole !== User::ROLE_ADMIN || $requestedAdminRole !== User::ADMIN_ROLE_SUPER_ADMIN) {
                return redirect()
                    ->route('admin.user-panel.index', $returnTo)
                    ->with('error', 'Super Admin aktif tidak dapat mengubah dirinya menjadi non-super admin.');
            }
        }

        $validator = Validator::make($request->all(), $this->rules($request, $user));

        if ($validator->fails()) {
            return redirect()
                ->route('admin.user-panel.index', $returnTo)
                ->withErrors($validator)
                ->withInput()
                ->with('user_panel_modal', 'edit')
                ->with('user_panel_edit_action', route('admin.user-panel.update', $user));
        }

        $validated = $validator->validated();
        $newRole = $validated['role'];

        if ($newRole !== $user->role && EquipmentInspectionApproval::query()->where('signer_user_id', $user->id)
            ->whereIn('status', [EquipmentInspectionApproval::LOCKED, EquipmentInspectionApproval::PENDING])->exists()) {
            return redirect()->route('admin.user-panel.index', $returnTo)
                ->with('error', 'Role tidak dapat diubah selama akun masih berada dalam alur approval Inspeksi Peralatan.');
        }

        $user->name = trim($validated['name']);
        $user->email = strtolower(trim($validated['email']));
        $user->nomor_hp = $this->nullableTrim($validated['nomor_hp'] ?? null);
        $user->inisial = $this->nullableTrim($validated['inisial'] ?? null);
        $user->role = $newRole;
        $user->admin_role = $newRole === User::ROLE_ADMIN ? $validated['admin_role'] : null;

        $user->save();

        if ($newRole !== User::ROLE_ADMIN) {
            $user->adminMenuAccesses()->delete();
        }

        return redirect()
            ->route('admin.user-panel.index', $returnTo)
            ->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $returnTo = $this->returnRouteParameters($request, $user->role);

        if ($request->user()->is($user)) {
            return redirect()
                ->route('admin.user-panel.index', $returnTo)
                ->with('error', 'Akun yang sedang dipakai tidak bisa dihapus.');
        }

        if (! $this->canManageExistingUser($request->user(), $user)) {
            return redirect()
                ->route('admin.user-panel.index', $returnTo)
                ->with('error', 'Anda tidak memiliki izin untuk menghapus user ini.');
        }

        if ($documentName = $this->activeApprovalDocument($user)) {
            return redirect()
                ->route('admin.user-panel.index', $returnTo)
                ->with('error', sprintf(
                    'Pengguna masih terdaftar pada alur approval %s yang belum selesai.',
                    $documentName
                ));
        }

        $user->adminMenuAccesses()->delete();
        $user->delete();

        return redirect()
            ->route('admin.user-panel.index', $returnTo)
            ->with('success', 'Pengguna berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Request $request, ?User $user = null): array
    {
        $emailRule = Rule::unique('users', 'email');
        if ($user) {
            $emailRule = $emailRule->ignore($user->id);
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', $emailRule],
            'nomor_hp' => ['nullable', 'string', 'max:30'],
            'inisial' => ['nullable', 'string', 'max:20'],
            'role' => ['required', Rule::in(User::roles())],
            'admin_role' => [
                Rule::requiredIf(fn () => $request->input('role') === User::ROLE_ADMIN),
                'nullable',
                Rule::in(array_keys(User::adminRoleOptions())),
            ],
        ];

        return $rules;
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function activeApprovalDocument(User $user): ?string
    {
        $approvalModels = [
            'HPP' => HppSignature::class,
            'Initial Work' => InitialWorkSignature::class,
            'Quality Control' => QualityControlSignature::class,
            'Inspeksi Peralatan' => EquipmentInspectionApproval::class,
            'BAST' => LhppBastSignature::class,
        ];

        foreach ($approvalModels as $documentName => $model) {
            if ($model::query()
                ->where('signer_user_id', $user->id)
                ->whereIn('status', [$model::STATUS_LOCKED, $model::STATUS_PENDING])
                ->exists()) {
                return $documentName;
            }
        }

        return null;
    }

    private function canManageRequestedRole(User $actor, ?string $requestedRole): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $requestedRole !== User::ROLE_ADMIN;
    }

    private function canManageExistingUser(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $target->role !== User::ROLE_ADMIN;
    }

    /**
     * @return array<string, mixed>
     */
    private function returnRouteParameters(Request $request, string $fallbackRole): array
    {
        $role = (string) $request->input('_return_role', $fallbackRole);
        if (! in_array($role, User::roles(), true)) {
            $role = $fallbackRole;
        }

        return array_filter([
            'role' => $role,
            'search' => trim((string) $request->input('_return_search', '')) ?: null,
            'page' => $request->integer('_return_page') > 1 ? $request->integer('_return_page') : null,
        ]);
    }
}
