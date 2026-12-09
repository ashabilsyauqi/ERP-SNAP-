<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if ($isOwnerOrSuper) {
            $branches = Branch::orderBy('id')->get();
            $selectedBranchId = $request->input('branch_id', 'all');
        } else {
            $branches = Branch::where('id', $user->branch_id)->get();
            $selectedBranchId = (string) $user->branch_id;
        }

        $query = Employee::with(['branch', 'user', 'registeredBy'])
            ->orderByDesc('is_active')
            ->orderBy('full_name');

        if ($selectedBranchId !== 'all' && $selectedBranchId !== '') {
            $query->where('branch_id', $selectedBranchId);
        } elseif (!$isOwnerOrSuper) {
            $query->where('branch_id', $user->branch_id);
        }

        $statusFilter = $request->input('status', 'all');
        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        } elseif ($statusFilter === 'face_ready') {
            $query->whereNotNull('face_descriptors');
        } elseif ($statusFilter === 'face_missing') {
            $query->whereNull('face_descriptors');
        }

        $employees = $query->get();

        // Hitung ringkasan KPI secara ringan (tanpa menarik ulang kolom face_descriptors JSON berat)
        $baseScope = Employee::query();
        if ($selectedBranchId !== 'all' && $selectedBranchId !== '') {
            $baseScope->where('branch_id', $selectedBranchId);
        } elseif (!$isOwnerOrSuper) {
            $baseScope->where('branch_id', $user->branch_id);
        }
        $kpiRows = $baseScope->selectRaw('is_active, CASE WHEN face_descriptors IS NOT NULL AND face_descriptors != "" AND face_descriptors != "[]" THEN 1 ELSE 0 END as has_face')->get();

        $summary = [
            'total' => $kpiRows->count(),
            'active' => $kpiRows->where('is_active', true)->count(),
            'face_ready' => $kpiRows->where('has_face', 1)->count(),
            'face_missing' => $kpiRows->filter(fn ($r) => (int) $r->has_face === 0 && (bool) $r->is_active)->count(),
        ];

        $erpUsers = User::when(!$isOwnerOrSuper, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderBy('username')
            ->get(['id', 'username', 'full_name', 'role', 'branch_id']);

        $nextCode = Employee::generateNextCode();

        return view('hris.employees.index', compact(
            'employees',
            'branches',
            'selectedBranchId',
            'statusFilter',
            'summary',
            'erpUsers',
            'nextCode',
            'isOwnerOrSuper'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        $validated = $request->validate([
            'branch_id' => $isOwnerOrSuper ? 'required|exists:branches,id' : 'nullable|exists:branches,id',
            'user_id' => 'nullable|exists:users,id',
            'employee_code' => 'nullable|string|max:30|unique:employees,employee_code',
            'full_name' => 'required|string|max:150',
            'position' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'employment_status' => 'required|string|in:tetap,kontrak,probation,part_time',
            'join_date' => 'nullable|date',
            'phone' => 'nullable|string|max:30',
            'nik' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'bank_name' => 'nullable|string|max:60',
            'bank_account_number' => 'nullable|string|max:60',
            'bank_account_holder' => 'nullable|string|max:120',
            'face_photo_base64' => 'nullable|string',
            'face_descriptors' => 'nullable|string',
        ]);

        $branchId = $isOwnerOrSuper ? (int) $validated['branch_id'] : (int) $user->branch_id;
        $code = !empty($validated['employee_code']) ? strtoupper(trim($validated['employee_code'])) : Employee::generateNextCode();

        $employee = Employee::create([
            'branch_id' => $branchId,
            'user_id' => $validated['user_id'] ?? null,
            'employee_code' => $code,
            'full_name' => trim($validated['full_name']),
            'position' => $validated['position'] ?? null,
            'department' => $validated['department'] ?? null,
            'employment_status' => $validated['employment_status'],
            'join_date' => $validated['join_date'] ?? now()->toDateString(),
            'phone' => $validated['phone'] ?? null,
            'nik' => $validated['nik'] ?? null,
            'address' => $validated['address'] ?? null,
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_account_number' => $validated['bank_account_number'] ?? null,
            'bank_account_holder' => $validated['bank_account_holder'] ?? null,
            'registered_by' => $user->id,
            'is_active' => true,
        ]);

        // Jika wajah langsung didaftarkan bersamaan saat membuat karyawan
        if ($request->filled('face_descriptors')) {
            $this->saveFaceData($employee, $request->input('face_descriptors'), $request->input('face_photo_base64'));
        }

        return redirect()->route('hris.employees.index')->with('success', "Karyawan '{$employee->full_name}' ({$employee->employee_code}) berhasil didaftarkan!");
    }

    public function update(Request $request, Employee $employee)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if (!$isOwnerOrSuper && (int) $employee->branch_id !== (int) $user->branch_id) {
            abort(403, 'Anda tidak berhak mengubah data karyawan cabang lain.');
        }

        $validated = $request->validate([
            'branch_id' => $isOwnerOrSuper ? 'required|exists:branches,id' : 'nullable|exists:branches,id',
            'user_id' => 'nullable|exists:users,id',
            'employee_code' => 'required|string|max:30|unique:employees,employee_code,' . $employee->id,
            'full_name' => 'required|string|max:150',
            'position' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'employment_status' => 'required|string|in:tetap,kontrak,probation,part_time',
            'join_date' => 'nullable|date',
            'phone' => 'nullable|string|max:30',
            'nik' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'bank_name' => 'nullable|string|max:60',
            'bank_account_number' => 'nullable|string|max:60',
            'bank_account_holder' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);

        $employee->update([
            'branch_id' => $isOwnerOrSuper ? (int) $validated['branch_id'] : (int) $employee->branch_id,
            'user_id' => $validated['user_id'] ?? null,
            'employee_code' => strtoupper(trim($validated['employee_code'])),
            'full_name' => trim($validated['full_name']),
            'position' => $validated['position'] ?? null,
            'department' => $validated['department'] ?? null,
            'employment_status' => $validated['employment_status'],
            'join_date' => $validated['join_date'] ?? $employee->join_date,
            'phone' => $validated['phone'] ?? null,
            'nik' => $validated['nik'] ?? null,
            'address' => $validated['address'] ?? null,
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_account_number' => $validated['bank_account_number'] ?? null,
            'bank_account_holder' => $validated['bank_account_holder'] ?? null,
            'is_active' => $request->has('is_active') ? (bool) $request->input('is_active') : $employee->is_active,
        ]);

        return redirect()->route('hris.employees.index')->with('success', "Data karyawan '{$employee->full_name}' berhasil diperbarui!");
    }

    /**
     * Endpoint khusus registrasi / pembaruan data biometrik wajah karyawan via webcam PC Kepala Toko.
     */
    public function registerFace(Request $request, Employee $employee)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if (!$isOwnerOrSuper && (int) $employee->branch_id !== (int) $user->branch_id) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak untuk cabang lain.'], 403);
        }

        $request->validate([
            'face_descriptors' => 'required|string',
            'face_photo_base64' => 'required|string',
        ]);

        $saved = $this->saveFaceData(
            $employee,
            $request->input('face_descriptors'),
            $request->input('face_photo_base64')
        );

        if (!$saved['ok']) {
            return response()->json(['success' => false, 'message' => $saved['error']], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Wajah karyawan '{$employee->full_name}' berhasil didaftarkan ({$saved['sample_count']} sampel biometrik).",
            'employee' => [
                'id' => $employee->id,
                'full_name' => $employee->full_name,
                'face_photo_url' => $employee->face_photo_url,
                'face_registered_at' => $employee->face_registered_at?->format('d M Y H:i'),
                'sample_count' => $saved['sample_count'],
            ],
        ]);
    }

    public function destroy(Employee $employee)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if (!$isOwnerOrSuper && (int) $employee->branch_id !== (int) $user->branch_id) {
            abort(403, 'Anda tidak berhak menghapus data karyawan cabang lain.');
        }

        $name = $employee->full_name;
        $employee->delete();

        return redirect()->route('hris.employees.index')->with('success', "Karyawan '{$name}' berhasil dinonaktifkan/diarsipkan.");
    }

    /**
     * Validasi & simpan vektor 128-dimensi face descriptor + foto referensi wajah karyawan.
     */
    private function saveFaceData(Employee $employee, string $descriptorsJson, ?string $photoBase64): array
    {
        $decoded = json_decode($descriptorsJson, true);
        if (!is_array($decoded) || count($decoded) === 0) {
            return ['ok' => false, 'error' => 'Data descriptor wajah tidak valid. Pastikan wajah terlihat jelas di kamera.'];
        }

        // Normalisasi: dukung format array tunggal [float x 128] atau multi-sampel [[float x 128], ...]
        $vectors = is_array($decoded[0] ?? null) ? $decoded : [$decoded];
        $cleanVectors = [];

        foreach (array_slice($vectors, 0, 5) as $vec) {
            if (!is_array($vec) || count($vec) !== 128) {
                continue;
            }
            $cleanVectors[] = array_map(fn ($v) => round((float) $v, 6), $vec);
        }

        if (count($cleanVectors) === 0) {
            return ['ok' => false, 'error' => 'Format vektor wajah tidak lengkap (harus 128 titik fitur). Silakan ambil ulang foto wajah.'];
        }

        $photoPath = $employee->face_photo_path;
        if ($photoBase64 && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $photoBase64, $m)) {
            $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
            $binary = base64_decode(substr($photoBase64, strpos($photoBase64, ',') + 1));
            if ($binary !== false && strlen($binary) > 500) {
                $newPath = 'hris/faces/emp_' . $employee->id . '_' . time() . '.' . $ext;
                Storage::disk('public')->put($newPath, $binary);
                $fullDiskPath = Storage::disk('public')->path($newPath);
                @chmod(dirname($fullDiskPath), 0755);
                @chmod($fullDiskPath, 0644);
                if ($photoPath && $photoPath !== $newPath && Storage::disk('public')->exists($photoPath)) {
                    Storage::disk('public')->delete($photoPath);
                }
                $photoPath = $newPath;
            }
        }

        $employee->face_descriptors = json_encode($cleanVectors);
        $employee->face_photo_path = $photoPath;
        $employee->face_registered_at = now();
        $employee->registered_by = Auth::id();
        $employee->save();

        return ['ok' => true, 'sample_count' => count($cleanVectors)];
    }
}
