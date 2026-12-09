<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Services\HrisGeoService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AttendanceController extends Controller
{
    /**
     * Halaman Kiosk Absensi Face Recognition + Live Cam Stamp (Khusus PC Kepala Toko / Owner).
     */
    public function kiosk(Request $request)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if ($isOwnerOrSuper) {
            $branches = Branch::orderBy('id')->get();
            $selectedBranchId = (int) $request->input('branch_id', session('hris_kiosk_branch_id', $branches->first()?->id ?? 1));
            $activeBranch = $branches->firstWhere('id', $selectedBranchId) ?? $branches->first();
            if ($activeBranch) {
                session(['hris_kiosk_branch_id' => $activeBranch->id]);
            }
        } else {
            $branches = Branch::where('id', $user->branch_id)->get();
            $activeBranch = $branches->first();
        }

        $today = now()->toDateString();

        $employees = $activeBranch
            ? Employee::where('branch_id', $activeBranch->id)
                ->where('is_active', true)
                ->orderBy('full_name')
                ->get()
            : collect();

        $todayAttendances = $activeBranch
            ? Attendance::with('employee')
                ->where('branch_id', $activeBranch->id)
                ->whereDate('attendance_date', $today)
                ->orderByDesc('clock_in_at')
                ->get()
            : collect();

        $attendanceByEmployee = $todayAttendances->keyBy('employee_id');

        // Payload karyawan + face descriptors untuk face-api.js di browser
        $kioskEmployees = $employees->map(function (Employee $emp) use ($attendanceByEmployee) {
            $att = $attendanceByEmployee->get($emp->id);
            return [
                'id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'full_name' => $emp->full_name,
                'position' => $emp->position ?: 'Staff',
                'department' => $emp->department ?: '-',
                'face_photo_url' => $emp->face_photo_url,
                'has_face' => $emp->has_face_registered,
                'descriptors' => $emp->face_descriptors_array,
                'attendance' => $att ? $this->serializeAttendance($att) : null,
            ];
        })->values();

        $stats = [
            'total_active' => $employees->count(),
            'face_ready' => $employees->filter(fn ($e) => $e->has_face_registered)->count(),
            'working_now' => $todayAttendances->where('status', 'clocked_in')->count(),
            'completed_today' => $todayAttendances->where('status', 'completed')->count(),
        ];

        $serverNow = now();

        return view('hris.attendance.kiosk', compact(
            'branches',
            'activeBranch',
            'kioskEmployees',
            'todayAttendances',
            'stats',
            'isOwnerOrSuper',
            'serverNow'
        ));
    }

    /**
     * Endpoint sinkronisasi waktu live server WIB (anti manipulasi jam lokal PC/HP).
     */
    public function serverTime()
    {
        $now = now();
        return response()->json([
            'iso' => $now->toIso8601String(),
            'timestamp_ms' => (int) round($now->valueOf()),
            'date' => $now->toDateString(),
            'time' => $now->format('H:i:s'),
            'label' => $now->translatedFormat('l, d M Y · H:i:s') . ' WIB',
        ]);
    }

    /**
     * Proses Clock In / Clock Out dengan validasi Face Recognition + Geofence 100m + Live Cam Stamp.
     */
    public function record(Request $request)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'action' => 'required|in:clock_in,clock_out',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'face_score' => 'required|numeric|min:0|max:100',
            'face_descriptor' => 'nullable|array|size:128',
            'photo_base64' => 'required|string',
            'notes' => 'nullable|string|max:300',
        ]);

        $employee = Employee::with('branch')->findOrFail($validated['employee_id']);
        $branch = $employee->branch;

        if (!$branch) {
            return response()->json(['success' => false, 'message' => 'Cabang karyawan tidak ditemukan.'], 422);
        }

        if (!$isOwnerOrSuper && (int) $employee->branch_id !== (int) $user->branch_id) {
            return response()->json(['success' => false, 'message' => 'Anda hanya dapat memproses absensi karyawan cabang Anda sendiri.'], 403);
        }

        if (!$employee->is_active) {
            return response()->json(['success' => false, 'message' => "Karyawan '{$employee->full_name}' berstatus tidak aktif."], 422);
        }

        if (!$employee->has_face_registered) {
            return response()->json(['success' => false, 'message' => "Wajah '{$employee->full_name}' belum didaftarkan. Registrasi foto wajah dulu di menu Data Karyawan."], 422);
        }

        // Validasi ketat biometrik wajah (Threshold Euclidean <= 0.43 / Skor >= 57% + cek ambiguitas antar karyawan cabang)
        $maxDistance = 0.43;
        $minScorePct = 57.0;
        $minMargin = 0.06;
        $verifiedScore = (float) $validated['face_score'];
        if (!empty($validated['face_descriptor']) && is_array($validated['face_descriptor'])) {
            $liveVec = array_map('floatval', $validated['face_descriptor']);
            $minDistance = $this->computeMinFaceDistance($liveVec, $employee->face_descriptors_array);
            if ($minDistance === null || $minDistance > $maxDistance) {
                $pct = $minDistance !== null ? max(0, round((1 - $minDistance) * 100)) : 0;
                return response()->json([
                    'success' => false,
                    'message' => "Verifikasi wajah DITOLAK! Wajah tidak cocok dengan {$employee->full_name} (kemiripan {$pct}%, minimal wajib 57%). Pastikan orang yang bersangkutan berdiri sendiri menghadap kamera.",
                ], 422);
            }

            // Anti-spoof cross-check terhadap karyawan aktif lain di cabang yang sama
            $otherEmployees = Employee::where('branch_id', $branch->id)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->whereNotNull('face_descriptors')
                ->get();

            $closestOtherDist = null;
            $closestOtherName = null;
            foreach ($otherEmployees as $other) {
                $otherDist = $this->computeMinFaceDistance($liveVec, $other->face_descriptors_array);
                if ($otherDist !== null && ($closestOtherDist === null || $otherDist < $closestOtherDist)) {
                    $closestOtherDist = $otherDist;
                    $closestOtherName = $other->full_name;
                }
            }

            if ($closestOtherDist !== null && ($closestOtherDist <= $minDistance || ($closestOtherDist - $minDistance) < $minMargin)) {
                return response()->json([
                    'success' => false,
                    'message' => "Verifikasi wajah DITOLAK! Wajah terlalu mirip/ambigu dengan {$closestOtherName}. Pastikan pencahayaan terang dan wajah menghadap lurus ke kamera.",
                ], 422);
            }

            $verifiedScore = max($minScorePct, min(99.0, round((1 - $minDistance) * 100, 1)));
        } elseif ($verifiedScore < $minScorePct) {
            return response()->json([
                'success' => false,
                'message' => "Verifikasi wajah DITOLAK! Kemiripan wajah terlalu rendah (" . round($verifiedScore) . "%, minimal wajib 57%).",
            ], 422);
        }

        if (!$branch->hasValidGeofence()) {
            return response()->json(['success' => false, 'message' => "Titik koordinat lokasi cabang '{$branch->nama_cabang}' belum diatur. Masukkan link Google Maps di menu Lokasi Cabang terlebih dahulu."], 422);
        }

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $radiusM = max(10, (int) ($branch->attendance_radius_m ?: 100));
        $distanceM = (int) round(HrisGeoService::distanceMeters($lat, $lng, (float) $branch->latitude, (float) $branch->longitude));

        if ($distanceM > $radiusM) {
            return response()->json([
                'success' => false,
                'message' => "Lokasi di luar radius absensi! Jarak terdeteksi {$distanceM} meter dari {$branch->nama_cabang} (maksimal {$radiusM} meter).",
                'distance_m' => $distanceM,
                'radius_m' => $radiusM,
            ], 422);
        }

        // Decode & simpan foto Cam Stamp
        $photoPath = $this->storeCamStampPhoto($validated['photo_base64'], $employee->id, $validated['action']);
        if (!$photoPath) {
            return response()->json(['success' => false, 'message' => 'Foto Cam Stamp live tidak valid. Pastikan kamera aktif dan coba lagi.'], 422);
        }

        $serverNow = now();
        $today = $serverNow->toDateString();

        if ($validated['action'] === 'clock_in') {
            $existing = Attendance::where('employee_id', $employee->id)
                ->whereDate('attendance_date', $today)
                ->latest('id')
                ->first();

            if ($existing && $existing->clock_in_at && !$existing->clock_out_at) {
                return response()->json([
                    'success' => false,
                    'message' => "{$employee->full_name} sudah Clock In hari ini pada pukul {$existing->clock_in_at->format('H:i:s')} WIB. Gunakan Clock Out saat pulang.",
                ], 422);
            }

            if ($existing && $existing->status === 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => "{$employee->full_name} sudah menyelesaikan absensi masuk & pulang hari ini ({$existing->duration_formatted}).",
                ], 422);
            }

            $attendance = Attendance::create([
                'employee_id' => $employee->id,
                'branch_id' => $branch->id,
                'attendance_date' => $today,
                'clock_in_at' => $serverNow,
                'clock_in_photo_path' => $photoPath,
                'clock_in_lat' => $lat,
                'clock_in_lng' => $lng,
                'clock_in_distance_m' => $distanceM,
                'clock_in_face_score' => round($verifiedScore, 2),
                'clock_in_by' => $user->id,
                'status' => 'clocked_in',
                'notes' => $validated['notes'] ?? null,
            ]);

            $attendance->load('employee');

            return response()->json([
                'success' => true,
                'message' => "CLOCK IN berhasil untuk {$employee->full_name} pada {$serverNow->format('H:i:s')} WIB (Jarak {$distanceM}m, Wajah " . round($verifiedScore) . '%).',
                'attendance' => $this->serializeAttendance($attendance),
            ]);
        }

        // CLOCK OUT
        $attendance = Attendance::where('employee_id', $employee->id)
            ->where('status', 'clocked_in')
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->latest('clock_in_at')
            ->first();

        if (!$attendance) {
            return response()->json([
                'success' => false,
                'message' => "{$employee->full_name} belum melakukan Clock In. Lakukan Clock In terlebih dahulu.",
            ], 422);
        }

        $durationMinutes = max(1, (int) $attendance->clock_in_at->diffInMinutes($serverNow));

        $extraNote = trim((string) ($validated['notes'] ?? ''));

        $attendance->update([
            'clock_out_at' => $serverNow,
            'clock_out_photo_path' => $photoPath,
            'clock_out_lat' => $lat,
            'clock_out_lng' => $lng,
            'clock_out_distance_m' => $distanceM,
            'clock_out_face_score' => round($verifiedScore, 2),
            'clock_out_by' => $user->id,
            'work_duration_minutes' => $durationMinutes,
            'status' => 'completed',
            'notes' => $extraNote !== '' ? trim(($attendance->notes ? $attendance->notes . ' | ' : '') . $extraNote) : $attendance->notes,
        ]);

        $attendance->load('employee');

        return response()->json([
            'success' => true,
            'message' => "CLOCK OUT berhasil untuk {$employee->full_name} pada {$serverNow->format('H:i:s')} WIB. Total durasi kerja: {$attendance->duration_formatted}.",
            'attendance' => $this->serializeAttendance($attendance),
        ]);
    }

    /**
     * Halaman Rekap & Riwayat Absensi (Owner & Manager).
     */
    public function history(Request $request)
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

        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->toDateString());
        $selectedEmployeeId = $request->input('employee_id', 'all');

        $query = Attendance::with(['employee', 'branch', 'clockInBy', 'clockOutBy'])
            ->whereDate('attendance_date', '>=', $startDate)
            ->whereDate('attendance_date', '<=', $endDate)
            ->orderByDesc('attendance_date')
            ->orderByDesc('clock_in_at');

        if ($selectedBranchId !== 'all' && $selectedBranchId !== '') {
            $query->where('branch_id', $selectedBranchId);
        } elseif (!$isOwnerOrSuper) {
            $query->where('branch_id', $user->branch_id);
        }

        if ($selectedEmployeeId !== 'all' && $selectedEmployeeId !== '') {
            $query->where('employee_id', $selectedEmployeeId);
        }

        $attendances = $query->paginate(50)->withQueryString();

        // Summary KPI untuk filter aktif
        $summaryQuery = Attendance::whereDate('attendance_date', '>=', $startDate)
            ->whereDate('attendance_date', '<=', $endDate);
        if ($selectedBranchId !== 'all' && $selectedBranchId !== '') {
            $summaryQuery->where('branch_id', $selectedBranchId);
        } elseif (!$isOwnerOrSuper) {
            $summaryQuery->where('branch_id', $user->branch_id);
        }
        if ($selectedEmployeeId !== 'all' && $selectedEmployeeId !== '') {
            $summaryQuery->where('employee_id', $selectedEmployeeId);
        }

        $allMatched = $summaryQuery->get();
        $totalMinutes = (int) $allMatched->sum('work_duration_minutes');

        $summary = [
            'total_records' => $allMatched->count(),
            'working_now' => $allMatched->where('status', 'clocked_in')->count(),
            'completed' => $allMatched->where('status', 'completed')->count(),
            'total_hours_label' => sprintf('%dj %dm', intdiv($totalMinutes, 60), $totalMinutes % 60),
        ];

        $employees = Employee::when(
            $selectedBranchId !== 'all' && $selectedBranchId !== '',
            fn ($q) => $q->where('branch_id', $selectedBranchId),
            fn ($q) => !$isOwnerOrSuper ? $q->where('branch_id', $user->branch_id) : $q
        )->orderBy('full_name')->get();

        return view('hris.attendance.history', compact(
            'attendances',
            'branches',
            'employees',
            'selectedBranchId',
            'selectedEmployeeId',
            'startDate',
            'endDate',
            'summary',
            'isOwnerOrSuper'
        ));
    }

    /**
     * Halaman Pengaturan Titik Lokasi Google Maps & Radius Absensi per Cabang.
     */
    public function locations()
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        $branches = $isOwnerOrSuper
            ? Branch::withCount(['employees' => fn ($q) => $q->where('is_active', true)])->orderBy('id')->get()
            : Branch::withCount(['employees' => fn ($q) => $q->where('is_active', true)])->where('id', $user->branch_id)->get();

        return view('hris.locations.index', compact('branches', 'isOwnerOrSuper'));
    }

    /**
     * AJAX Parser Link Google Maps -> Latitude & Longitude.
     */
    public function parseMapsLink(Request $request)
    {
        $request->validate([
            'maps_url' => 'required|string|max:2000',
        ]);

        $parsed = HrisGeoService::parseGoogleMapsUrl($request->input('maps_url'));
        if (!$parsed) {
            return response()->json([
                'success' => false,
                'message' => 'Koordinat tidak ditemukan dari link tersebut. Pastikan link berasal dari Google Maps (Bagikan / Share Link atau URL browser) atau tempel koordinat langsung seperti -6.2835, 107.0431.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'latitude' => $parsed['lat'],
            'longitude' => $parsed['lng'],
            'resolved_url' => $parsed['resolved_url'],
            'message' => "Koordinat berhasil dibaca: {$parsed['lat']}, {$parsed['lng']}",
        ]);
    }

    /**
     * Simpan pengaturan titik Google Maps & radius (default 100m) untuk cabang.
     */
    public function updateLocation(Request $request, Branch $branch)
    {
        $user = Auth::user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if (!$isOwnerOrSuper && (int) $branch->id !== (int) $user->branch_id) {
            abort(403, 'Anda hanya dapat mengatur lokasi cabang Anda sendiri.');
        }

        $validated = $request->validate([
            'maps_url' => 'nullable|string|max:2000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'attendance_radius_m' => 'required|integer|min:10|max:5000',
        ]);

        $lat = $validated['latitude'] ?? null;
        $lng = $validated['longitude'] ?? null;
        $mapsUrl = trim((string) ($validated['maps_url'] ?? ''));

        // Jika admin hanya menempelkan link Google Maps tanpa klik parse, parse otomatis di backend
        if ($mapsUrl !== '' && (is_null($lat) || is_null($lng))) {
            $parsed = HrisGeoService::parseGoogleMapsUrl($mapsUrl);
            if (!$parsed) {
                return redirect()->back()->with('error', 'Link Google Maps tidak mengandung koordinat valid. Silakan copy link dari Google Maps atau masukkan Latitude & Longitude secara manual.');
            }
            $lat = $parsed['lat'];
            $lng = $parsed['lng'];
        }

        if (is_null($lat) || is_null($lng)) {
            return redirect()->back()->with('error', 'Harap masukkan link Google Maps yang valid atau isi Latitude & Longitude.');
        }

        $branch->update([
            'maps_url' => $mapsUrl ?: "https://www.google.com/maps?q={$lat},{$lng}",
            'latitude' => round((float) $lat, 7),
            'longitude' => round((float) $lng, 7),
            'attendance_radius_m' => (int) $validated['attendance_radius_m'],
        ]);

        return redirect()->route('hris.locations.index')->with('success', "Titik lokasi absensi '{$branch->nama_cabang}' berhasil disimpan ({$branch->latitude}, {$branch->longitude} · Radius {$branch->attendance_radius_m}m).");
    }

    /**
     * Serving foto wajah & bukti Cam Stamp secara aman (tidak tergantung symlink public/storage).
     */
    public function media(string $path)
    {
        $cleanPath = ltrim($path, '/');
        if (str_contains($cleanPath, '..') || !str_starts_with($cleanPath, 'hris/')) {
            abort(404);
        }

        if (!Storage::disk('public')->exists($cleanPath)) {
            abort(404);
        }

        $fullPath = Storage::disk('public')->path($cleanPath);
        return response()->file($fullPath, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function storeCamStampPhoto(string $base64, int $employeeId, string $action): ?string
    {
        if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $base64, $m)) {
            return null;
        }
        $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        $binary = base64_decode(substr($base64, strpos($base64, ',') + 1));
        if ($binary === false || strlen($binary) < 500) {
            return null;
        }

        $ym = now()->format('Y-m');
        $fileName = "hris/attendance/{$ym}/emp_{$employeeId}_{$action}_" . now()->format('Ymd_His') . '.' . $ext;
        Storage::disk('public')->put($fileName, $binary);
        $fullDiskPath = Storage::disk('public')->path($fileName);
        @chmod(dirname(dirname($fullDiskPath)), 0755);
        @chmod(dirname($fullDiskPath), 0755);
        @chmod($fullDiskPath, 0644);

        return $fileName;
    }

    /**
     * Hitung jarak Euclidean terkecil antara vektor wajah live (128-d) dengan sampel terdaftar karyawan.
     */
    private function computeMinFaceDistance(array $liveVec, array $registeredVectors): ?float
    {
        if (count($liveVec) !== 128 || empty($registeredVectors)) {
            return null;
        }

        $minDist = null;
        foreach ($registeredVectors as $refVec) {
            if (!is_array($refVec) || count($refVec) !== 128) {
                continue;
            }
            $sum = 0.0;
            for ($i = 0; $i < 128; $i++) {
                $diff = $liveVec[$i] - (float) $refVec[$i];
                $sum += $diff * $diff;
            }
            $dist = sqrt($sum);
            if ($minDist === null || $dist < $minDist) {
                $minDist = $dist;
            }
        }

        return $minDist;
    }

    private function serializeAttendance(Attendance $att): array
    {
        return [
            'id' => $att->id,
            'employee_id' => $att->employee_id,
            'employee_name' => $att->employee?->full_name ?? '-',
            'employee_code' => $att->employee?->employee_code ?? '-',
            'position' => $att->employee?->position ?: 'Staff',
            'status' => $att->status,
            'clock_in_iso' => $att->clock_in_at?->toIso8601String(),
            'clock_in_time' => $att->clock_in_at?->format('H:i:s'),
            'clock_in_distance_m' => $att->clock_in_distance_m,
            'clock_in_face_score' => $att->clock_in_face_score,
            'clock_in_photo_url' => $att->clock_in_photo_url,
            'clock_out_iso' => $att->clock_out_at?->toIso8601String(),
            'clock_out_time' => $att->clock_out_at?->format('H:i:s'),
            'clock_out_distance_m' => $att->clock_out_distance_m,
            'clock_out_face_score' => $att->clock_out_face_score,
            'clock_out_photo_url' => $att->clock_out_photo_url,
            'work_duration_minutes' => $att->work_duration_minutes,
            'duration_formatted' => $att->duration_formatted,
        ];
    }
}
