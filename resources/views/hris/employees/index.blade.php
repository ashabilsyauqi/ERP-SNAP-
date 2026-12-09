@extends('layouts.app')

@section('title', 'Data Karyawan & Registrasi Wajah (HRIS)')
@section('page-title', 'Data Karyawan & Registrasi Wajah')

@section('action-buttons')
<div class="d-flex flex-wrap align-items-center gap-2">
    <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-add-employee'))"
            class="btn-odoo-primary border-0 shadow-sm d-inline-flex align-items-center gap-1.5 text-nowrap cursor-pointer">
        <i class="fa-solid fa-user-plus"></i>
        <span>+ Registrasi Karyawan</span>
    </button>

    @if($isOwnerOrSuper)
    <form method="GET" action="{{ route('hris.employees.index') }}" class="d-inline-flex align-items-center m-0">
        @if($statusFilter !== 'all')
            <input type="hidden" name="status" value="{{ $statusFilter }}">
        @endif
        <select name="branch_id" onchange="this.form.submit()" class="form-select form-select-sm bg-white shadow-sm text-xs fw-semibold text-slate-700 text-nowrap" style="width: auto; border-radius: 6px;">
            <option value="all">Semua Cabang ({{ $branches->count() }})</option>
            @foreach($branches as $b)
                <option value="{{ $b->id }}" {{ (string) $selectedBranchId === (string) $b->id ? 'selected' : '' }}>
                    {{ $b->nama_cabang }}
                </option>
            @endforeach
        </select>
    </form>
    @endif
</div>
@endsection

@section('content')
<div x-data="hrisEmployeesApp()"
     @open-add-employee.window="openAddModal()"
     @keydown.escape.window="closeAllModals()"
     id="main-view-wrapper" data-view-wrapper>

    <!-- Toast Sukses / Info Non-Blocking (Zero Page Reload) -->
    <template x-if="toastMsg">
        <div class="mb-3 px-3.5 py-2.5 rounded-xl border bg-emerald-50 border-emerald-300 text-emerald-900 text-xs fw-semibold d-flex align-items-center justify-content-between shadow-sm">
            <div class="d-flex align-items-center gap-2">
                <i class="fa-solid fa-circle-check text-emerald-600 fs-5"></i>
                <span x-text="toastMsg"></span>
            </div>
            <button type="button" @click="toastMsg = ''" class="btn-close btn-sm"></button>
        </div>
    </template>

    <!-- 4 Odoo Enterprise Stat Cards -->
    <div class="d-flex align-items-center gap-2 mb-3 overflow-x-auto pb-1">
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-users text-indigo-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-slate-900 text-nowrap">{{ number_format($summary['total']) }} Orang</div>
                <div class="o_stat_text text-nowrap">Total Karyawan</div>
            </div>
        </div>
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-user-check text-emerald-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-emerald-700 text-nowrap">{{ number_format($summary['active']) }} Aktif</div>
                <div class="o_stat_text text-nowrap">Status Aktif</div>
            </div>
        </div>
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-face-smile text-teal-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-teal-700 text-nowrap" x-text="`${kpiFaceReady.toLocaleString('id-ID')} Terdaftar`">{{ number_format($summary['face_ready']) }} Terdaftar</div>
                <div class="o_stat_text text-nowrap">Biometrik Wajah Siap</div>
            </div>
        </div>
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-face-meh-blank text-amber-500 fs-5"></i>
            <div>
                <div class="o_stat_value text-amber-700 text-nowrap" x-text="`${kpiFaceMissing.toLocaleString('id-ID')} Belum`">{{ number_format($summary['face_missing']) }} Belum</div>
                <div class="o_stat_text text-nowrap">Perlu Daftar Wajah</div>
            </div>
        </div>
    </div>

    <!-- Filter Pills -->
    <div class="d-flex align-items-center gap-1.5 mb-3 overflow-x-auto pb-1 no-scrollbar">
        @php
            $pills = [
                'all' => ['label' => 'Semua Karyawan', 'icon' => 'fa-layer-group'],
                'face_ready' => ['label' => 'Wajah Terdaftar', 'icon' => 'fa-face-smile'],
                'face_missing' => ['label' => 'Belum Daftar Wajah', 'icon' => 'fa-camera'],
                'inactive' => ['label' => 'Nonaktif', 'icon' => 'fa-user-slash'],
            ];
        @endphp
        @foreach($pills as $key => $pill)
            <a href="{{ route('hris.employees.index', array_merge(request()->except(['status']), ['status' => $key])) }}"
               class="btn btn-sm text-xs rounded-pill px-3 py-1 text-decoration-none d-flex align-items-center gap-1.5 fw-semibold text-nowrap {{ $statusFilter === $key ? 'btn-primary shadow-sm' : 'btn-outline-secondary bg-white text-slate-700' }}">
                <i class="fa-solid {{ $pill['icon'] }} text-xs"></i>
                <span>{{ $pill['label'] }}</span>
            </a>
        @endforeach
    </div>

    <!-- Main Employee Table -->
    <div class="o_form_sheet p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover o_list_table mb-0" id="main-table">
                <thead>
                    <tr>
                        <th style="width: 48px;" class="ps-3 text-center sortable text-nowrap">No</th>
                        <th class="sortable text-nowrap">Karyawan &amp; NIP</th>
                        <th class="sortable text-nowrap">Cabang</th>
                        <th class="sortable text-nowrap">Jabatan / Divisi</th>
                        <th class="sortable text-center text-nowrap">Status Kerja</th>
                        <th class="sortable text-center text-nowrap">Face Recognition</th>
                        <th class="text-center no-sort pe-3 text-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $idx => $emp)
                        @php
                            $empJson = [
                                'id' => $emp->id,
                                'branch_id' => $emp->branch_id,
                                'user_id' => $emp->user_id,
                                'employee_code' => $emp->employee_code,
                                'full_name' => $emp->full_name,
                                'position' => $emp->position,
                                'department' => $emp->department,
                                'employment_status' => $emp->employment_status,
                                'join_date' => $emp->join_date?->format('Y-m-d'),
                                'phone' => $emp->phone,
                                'nik' => $emp->nik,
                                'address' => $emp->address,
                                'bank_name' => $emp->bank_name,
                                'bank_account_number' => $emp->bank_account_number,
                                'bank_account_holder' => $emp->bank_account_holder,
                                'is_active' => $emp->is_active,
                                'face_photo_url' => $emp->face_photo_url,
                                'sample_count' => count($emp->face_descriptors_array),
                            ];
                        @endphp
                        <tr class="search-row" data-emp-row="{{ $emp->id }}">
                            <td class="ps-3 text-center text-slate-500 font-mono text-xs fw-semibold text-nowrap">{{ $idx + 1 }}</td>
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center gap-2.5">
                                    <div class="emp-avatar-slot flex-shrink-0">
                                        @if($emp->face_photo_url)
                                            <img src="{{ $emp->face_photo_url }}" alt="{{ $emp->full_name }}" loading="lazy" decoding="async"
                                                 class="rounded-circle border border-slate-200 object-cover" style="width: 36px; height: 36px;">
                                        @else
                                            <div class="rounded-circle bg-slate-100 text-slate-500 border border-slate-200 d-flex align-items-center justify-content-center fw-bold text-xs" style="width: 36px; height: 36px;">
                                                {{ strtoupper(substr($emp->full_name, 0, 2)) }}
                                            </div>
                                        @endif
                                    </div>
                                    <div>
                                        <div class="fw-bold text-slate-800">{{ $emp->full_name }}</div>
                                        <div class="text-[10px] text-slate-400 font-mono">
                                            {{ $emp->employee_code }}
                                            @if($emp->phone) &bull; {{ $emp->phone }} @endif
                                            @if($emp->bank_name) &bull; {{ $emp->bank_name }} @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge bg-slate-100 text-slate-700 border border-slate-200 text-[11px] fw-semibold">
                                    {{ $emp->branch->nama_cabang ?? '-' }}
                                </span>
                            </td>
                            <td class="text-nowrap">
                                <div class="fw-semibold text-slate-700 text-xs">{{ $emp->position ?: '-' }}</div>
                                <div class="text-[10px] text-slate-400">{{ $emp->department ?: 'Operasional' }}</div>
                            </td>
                            <td class="text-center text-nowrap">
                                @if(!$emp->is_active)
                                    <span class="badge bg-rose-50 text-rose-700 border border-rose-200 text-[10px] fw-semibold">Nonaktif</span>
                                @else
                                    <span class="badge bg-sky-50 text-sky-700 border border-sky-200 text-[10px] fw-semibold text-capitalize">
                                        {{ str_replace('_', ' ', $emp->employment_status) }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-center text-nowrap emp-face-status-slot">
                                @if($emp->has_face_registered)
                                    <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] fw-semibold px-2 py-1">
                                        <i class="fa-solid fa-circle-check me-1"></i>Terdaftar ({{ count($emp->face_descriptors_array) }} sampel)
                                    </span>
                                    @if($emp->face_registered_at)
                                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $emp->face_registered_at->format('d M Y H:i') }}</div>
                                    @endif
                                @else
                                    <span class="badge bg-amber-50 text-amber-800 border border-amber-300 text-[11px] fw-semibold px-2 py-1">
                                        <i class="fa-solid fa-triangle-exclamation me-1"></i>Belum Registrasi
                                    </span>
                                @endif
                            </td>
                            <td class="text-center pe-3 text-nowrap">
                                <div class="d-inline-flex align-items-center gap-1.5 flex-nowrap">
                                    <button type="button"
                                            @click='openFaceModal(@json($empJson))'
                                            class="emp-face-btn btn btn-xs rounded-md fw-semibold text-[11px] px-2.5 py-1 border text-nowrap {{ $emp->has_face_registered ? 'border-teal-200 bg-teal-50 text-teal-800 hover:bg-teal-100' : 'border-primary bg-primary text-white' }}">
                                        <i class="fa-solid fa-camera me-1"></i>
                                        <span class="emp-face-btn-label">{{ $emp->has_face_registered ? 'Update Wajah' : 'Daftar Wajah' }}</span>
                                    </button>
                                    <button type="button"
                                            @click='openEditModal(@json($empJson))'
                                            class="btn btn-xs btn-outline-secondary bg-white text-[11px] px-2 py-1 text-nowrap">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <form method="POST" action="{{ route('hris.employees.destroy', $emp->id) }}"
                                          onsubmit="return confirm('Arsipkan karyawan {{ addslashes($emp->full_name) }}?')" class="m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-outline-danger bg-white text-[11px] px-2 py-1">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-slate-500">
                                <i class="fa-solid fa-users-slash fs-2 text-slate-300 mb-2 d-block"></i>
                                <div class="fw-semibold mb-1">Belum ada data karyawan terdaftar.</div>
                                <div class="text-xs text-slate-400">Klik tombol <strong>+ Registrasi Karyawan</strong> untuk mendaftarkan karyawan beserta foto wajahnya.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah / Edit Karyawan -->
    <div x-show="formModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         style="background-color: rgba(15,23,42,0.55); backdrop-filter: blur(2px);"
         @click.self="closeFormModal()">
        <div class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full max-w-2xl overflow-hidden max-h-[92vh] flex flex-col" @click.stop>
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 d-flex align-items-center justify-content-between">
                <h6 class="mb-0 fw-bold text-slate-900" x-text="isEditing ? 'Edit Data Karyawan' : 'Registrasi Karyawan Baru'"></h6>
                <button type="button" @click="closeFormModal()" class="btn btn-sm btn-light border rounded-circle" style="width: 30px; height: 30px; padding: 0;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" class="p-4 overflow-y-auto space-y-3 text-xs">
                @csrf
                <template x-if="isEditing">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">NIP / Kode Karyawan</label>
                        <input type="text" name="employee_code" x-model="form.employee_code" required class="form-control form-control-sm font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label fw-bold text-slate-700 mb-1">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" x-model="form.full_name" required placeholder="Contoh: Budi Santoso" class="form-control form-control-sm">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">Cabang</label>
                        <select name="branch_id" x-model="form.branch_id" class="form-select form-select-sm" {{ !$isOwnerOrSuper ? 'disabled' : '' }}>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->nama_cabang }}</option>
                            @endforeach
                        </select>
                        @if(!$isOwnerOrSuper)
                            <input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">
                        @endif
                    </div>
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">Jabatan</label>
                        <input type="text" name="position" x-model="form.position" placeholder="Kasir / Operator KM / Desain" class="form-control form-control-sm">
                    </div>
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">Divisi</label>
                        <input type="text" name="department" x-model="form.department" placeholder="Produksi / Front Office" class="form-control form-control-sm">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">Status Kerja</label>
                        <select name="employment_status" x-model="form.employment_status" class="form-select form-select-sm">
                            <option value="tetap">Karyawan Tetap</option>
                            <option value="kontrak">Kontrak</option>
                            <option value="probation">Probation / Training</option>
                            <option value="part_time">Part Time / Freelance</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">Tanggal Masuk</label>
                        <input type="date" name="join_date" x-model="form.join_date" class="form-control form-control-sm">
                    </div>
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                        <input type="text" name="phone" x-model="form.phone" placeholder="0812..." class="form-control form-control-sm">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">NIK (KTP)</label>
                        <input type="text" name="nik" x-model="form.nik" placeholder="16 digit NIK" class="form-control form-control-sm font-mono">
                    </div>
                    <div>
                        <label class="form-label fw-bold text-slate-700 mb-1">Hubungkan Akun ERP (Opsional)</label>
                        <select name="user_id" x-model="form.user_id" class="form-select form-select-sm">
                            <option value="">-- Tidak perlu akun login ERP --</option>
                            @foreach($erpUsers as $u)
                                <option value="{{ $u->id }}">{{ $u->full_name ?: $u->username }} ({{ $u->role }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="form-label fw-bold text-slate-700 mb-1">Alamat Domisili</label>
                    <textarea name="address" x-model="form.address" rows="2" class="form-control form-control-sm" placeholder="Alamat lengkap karyawan"></textarea>
                </div>

                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 space-y-2">
                    <div class="fw-bold text-slate-700 text-[11px] text-uppercase">
                        <i class="fa-solid fa-building-columns me-1 text-teal-600"></i> Data Rekening (Untuk Slip Gaji Fase 2)
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label class="form-label text-[11px] text-slate-600 mb-0.5">Nama Bank</label>
                            <input type="text" name="bank_name" x-model="form.bank_name" placeholder="BCA / Mandiri / BRI" class="form-control form-control-sm">
                        </div>
                        <div>
                            <label class="form-label text-[11px] text-slate-600 mb-0.5">No. Rekening</label>
                            <input type="text" name="bank_account_number" x-model="form.bank_account_number" placeholder="1234567890" class="form-control form-control-sm font-mono">
                        </div>
                        <div>
                            <label class="form-label text-[11px] text-slate-600 mb-0.5">Atas Nama</label>
                            <input type="text" name="bank_account_holder" x-model="form.bank_account_holder" placeholder="Nama pemilik rekening" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>

                <template x-if="isEditing">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="empActiveSwitch" name="is_active" value="1" x-model="form.is_active">
                        <label class="form-check-label fw-semibold text-slate-700" for="empActiveSwitch">Karyawan Aktif (Dapat melakukan absensi)</label>
                    </div>
                </template>

                <div class="d-flex justify-content-end gap-2 pt-3 border-t border-slate-200">
                    <button type="button" @click="closeFormModal()" class="btn btn-sm btn-light border px-3">Batal</button>
                    <button type="submit" class="btn-odoo-primary border-0 px-4">
                        <i class="fa-solid fa-floppy-disk me-1"></i>
                        <span x-text="isEditing ? 'Simpan Perubahan' : 'Simpan Karyawan'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Registrasi Wajah (Face Enrollment via Webcam / Foto — GPU-Light, Zero Backdrop Blur) -->
    <div x-show="faceModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         style="background-color: rgba(15,23,42,0.72);"
         @click.self="closeFaceModal()">
        <div class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full max-w-2xl overflow-hidden max-h-[92vh] flex flex-col" @click.stop>
            <div class="px-4 py-3 bg-slate-900 text-white d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="mb-0 fw-bold text-white">
                        <i class="fa-solid fa-face-viewfinder text-teal-400 me-1.5"></i>
                        Registrasi Wajah Karyawan
                    </h6>
                    <div class="text-xs text-slate-300 mt-0.5" x-text="faceTarget ? `${faceTarget.full_name} (${faceTarget.employee_code})` : ''"></div>
                </div>
                <button type="button" @click="closeFaceModal()" class="btn btn-sm btn-outline-light rounded-circle" style="width: 30px; height: 30px; padding: 0;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-4 overflow-y-auto space-y-3">
                <!-- Status AI Model -->
                <div class="px-3 py-2 rounded-lg text-xs fw-semibold border d-flex align-items-center justify-content-between"
                     :class="modelsLoaded ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'">
                    <div>
                        <i class="fa-solid me-1.5" :class="modelsLoaded ? 'fa-circle-check text-emerald-600' : 'fa-spinner fa-spin text-amber-600'"></i>
                        <span x-text="statusText"></span>
                    </div>
                    <span class="badge bg-white text-slate-700 border font-mono" x-text="`Sampel: ${capturedDescriptors.length} / 3`"></span>
                </div>

                <!-- Live Camera Container -->
                <div class="relative rounded-xl overflow-hidden bg-slate-950 border border-slate-800" style="aspect-ratio: 16/10;">
                    <video id="enrollVideo" autoplay muted playsinline class="w-full h-full object-cover" style="transform: scaleX(-1);"></video>
                    <canvas id="enrollOverlay" class="position-absolute top-0 start-0 w-full h-full object-cover" style="transform: scaleX(-1); pointer-events: none;"></canvas>

                    <template x-if="!cameraReady">
                        <div class="position-absolute inset-0 flex flex-col items-center justify-center text-slate-300 p-4 text-center" style="background: rgba(2,6,23,0.85);">
                            <i class="fa-solid fa-video-slash fs-2 mb-2 text-slate-500"></i>
                            <div class="text-xs fw-semibold mb-2" x-text="cameraError || 'Mengaktifkan kamera PC...'"></div>
                            <button type="button" @click="startCamera()" class="btn btn-sm btn-primary">
                                <i class="fa-solid fa-video me-1"></i> Coba Aktifkan Kamera
                            </button>
                        </div>
                    </template>
                </div>

                <!-- Action Controls -->
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="button" @click="captureFaceSample()" :disabled="!modelsLoaded || !cameraReady || capturing || capturedDescriptors.length >= 3"
                                class="btn btn-primary btn-sm fw-bold px-3">
                            <i class="fa-solid" :class="capturing ? 'fa-spinner fa-spin' : 'fa-camera'"></i>
                            <span class="ms-1" x-text="capturedDescriptors.length === 0 ? 'Ambil Foto Wajah (1/3)' : `Tambah Sampel (${capturedDescriptors.length}/3)`"></span>
                        </button>

                        <label class="btn btn-outline-secondary btn-sm fw-semibold mb-0 cursor-pointer" title="Jika kamera PC belum terpasang, Anda bisa unggah foto wajah jelas">
                            <i class="fa-solid fa-upload me-1"></i> Upload Foto
                            <input type="file" accept="image/*" class="d-none" @change="handlePhotoUpload($event)" :disabled="!modelsLoaded || capturing">
                        </label>

                        <button type="button" x-show="capturedDescriptors.length > 0" @click="resetSamples()"
                                class="btn btn-outline-danger btn-sm fw-semibold">
                            <i class="fa-solid fa-rotate-left me-1"></i> Ulang
                        </button>
                    </div>

                    <button type="button" @click="saveFaceToServer()" :disabled="capturedDescriptors.length === 0 || savingFace"
                            class="btn btn-success btn-sm fw-bold px-4">
                        <i class="fa-solid" :class="savingFace ? 'fa-spinner fa-spin' : 'fa-check'"></i>
                        <span class="ms-1">Simpan Biometrik Wajah</span>
                    </button>
                </div>

                <!-- Captured Samples Preview -->
                <div x-show="capturedPreviews.length > 0" class="p-2.5 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-[11px] fw-bold text-slate-600 mb-2">Sampel Wajah Terambil (128-Titik Biometrik Valid):</div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <template x-for="(img, idx) in capturedPreviews" :key="idx">
                            <div class="position-relative">
                                <img :src="img" class="rounded-lg border border-emerald-300 object-cover" style="width: 72px; height: 72px;">
                                <span class="position-absolute bottom-0 end-0 badge bg-emerald-600 text-white text-[9px] rounded-pill" x-text="`#${idx+1}`"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Lazy loader face-api.js + cache global agar tidak memblokir render halaman & tidak reload ulang antar modal
window.__snaprintFaceScriptPromise = window.__snaprintFaceScriptPromise || null;
window.__snaprintFaceModelsPromise = window.__snaprintFaceModelsPromise || null;

function loadFaceApiScript() {
    if (typeof window.faceapi !== 'undefined') return Promise.resolve();
    if (window.__snaprintFaceScriptPromise) return window.__snaprintFaceScriptPromise;
    window.__snaprintFaceScriptPromise = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = '{{ asset('vendor/face-api/face-api.js') }}';
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => {
            window.__snaprintFaceScriptPromise = null;
            reject(new Error('Gagal mengunduh face-api.js. Cek koneksi lalu coba lagi.'));
        };
        document.head.appendChild(s);
    });
    return window.__snaprintFaceScriptPromise;
}

function hrisEmployeesApp() {
    return {
        toastMsg: '',
        kpiFaceReady: {{ (int) $summary['face_ready'] }},
        kpiFaceMissing: {{ (int) $summary['face_missing'] }},

        formModalOpen: false,
        isEditing: false,
        formAction: '{{ route('hris.employees.store') }}',
        form: {
            employee_code: '{{ $nextCode }}',
            branch_id: '{{ $isOwnerOrSuper ? ($branches->first()?->id ?? 1) : auth()->user()->branch_id }}',
            user_id: '',
            full_name: '',
            position: '',
            department: '',
            employment_status: 'tetap',
            join_date: '{{ now()->toDateString() }}',
            phone: '',
            nik: '',
            address: '',
            bank_name: '',
            bank_account_number: '',
            bank_account_holder: '',
            is_active: true,
        },

        // Face enrollment state (Ringan & Instant)
        faceModalOpen: false,
        faceTarget: null,
        modelsLoaded: false,
        cameraReady: false,
        cameraError: '',
        statusText: 'Menyiapkan AI Face Recognition...',
        capturing: false,
        savingFace: false,
        mediaStream: null,
        capturedDescriptors: [],
        capturedPreviews: [],

        openAddModal() {
            this.isEditing = false;
            this.formAction = '{{ route('hris.employees.store') }}';
            this.form = {
                employee_code: '{{ $nextCode }}',
                branch_id: '{{ $isOwnerOrSuper ? ($branches->first()?->id ?? 1) : auth()->user()->branch_id }}',
                user_id: '',
                full_name: '',
                position: '',
                department: '',
                employment_status: 'tetap',
                join_date: '{{ now()->toDateString() }}',
                phone: '',
                nik: '',
                address: '',
                bank_name: '',
                bank_account_number: '',
                bank_account_holder: '',
                is_active: true,
            };
            this.formModalOpen = true;
        },

        openEditModal(emp) {
            this.isEditing = true;
            this.formAction = '{{ url('/hris/karyawan') }}/' + emp.id;
            this.form = {
                employee_code: emp.employee_code || '',
                branch_id: String(emp.branch_id || ''),
                user_id: emp.user_id ? String(emp.user_id) : '',
                full_name: emp.full_name || '',
                position: emp.position || '',
                department: emp.department || '',
                employment_status: emp.employment_status || 'tetap',
                join_date: emp.join_date || '',
                phone: emp.phone || '',
                nik: emp.nik || '',
                address: emp.address || '',
                bank_name: emp.bank_name || '',
                bank_account_number: emp.bank_account_number || '',
                bank_account_holder: emp.bank_account_holder || '',
                is_active: Boolean(emp.is_active),
            };
            this.formModalOpen = true;
        },

        closeFormModal() {
            this.formModalOpen = false;
        },

        closeAllModals() {
            this.formModalOpen = false;
            if (this.faceModalOpen) {
                this.closeFaceModal();
            }
        },

        async openFaceModal(emp) {
            this.faceTarget = emp;
            this.capturedDescriptors = [];
            this.capturedPreviews = [];
            this.cameraError = '';
            this.faceModalOpen = true;

            await this.$nextTick();
            // Jalankan kamera dulu (ringan & cepat) paralel dengan lazy-load model AI ringan
            await Promise.all([
                this.startCamera(),
                this.ensureModelsLoaded(),
            ]);
        },

        closeFaceModal() {
            this.faceModalOpen = false;
            this.stopCamera();
        },

        async ensureModelsLoaded() {
            if (this.modelsLoaded) {
                this.statusText = 'AI Cepat siap! Posisikan 1 wajah lurus di kamera lalu klik Ambil Foto Wajah (1-3 sampel).';
                return;
            }
            try {
                this.statusText = 'Memuat modul AI ringan (disimpan di cache browser)...';
                await loadFaceApiScript();
                if (!window.__snaprintFaceModelsPromise) {
                    const modelUrl = '{{ asset('vendor/face-api/models') }}';
                    window.__snaprintFaceModelsPromise = Promise.all([
                        faceapi.nets.tinyFaceDetector.loadFromUri(modelUrl),
                        faceapi.nets.faceLandmark68Net.loadFromUri(modelUrl),
                        faceapi.nets.faceRecognitionNet.loadFromUri(modelUrl),
                    ]).catch(err => {
                        window.__snaprintFaceModelsPromise = null;
                        throw err;
                    });
                }
                await window.__snaprintFaceModelsPromise;
                this.modelsLoaded = true;
                this.statusText = 'AI Cepat siap! Posisikan 1 wajah lurus di kamera lalu klik Ambil Foto Wajah (1-3 sampel).';
            } catch (e) {
                this.statusText = 'Gagal memuat model AI wajah: ' + e.message;
            }
        },

        async startCamera() {
            this.stopCamera();
            const video = document.getElementById('enrollVideo');
            if (!video || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraReady = false;
                this.cameraError = 'Kamera tidak tersedia di browser ini. Anda tetap bisa gunakan tombol Upload Foto.';
                return;
            }

            // Stream ringan 640x480 @ 15fps -> anti delay & hemat GPU/RAM
            const constraintCandidates = [
                { video: { width: { ideal: 640, max: 800 }, height: { ideal: 480, max: 600 }, frameRate: { ideal: 15, max: 24 }, facingMode: 'user' }, audio: false },
                { video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' }, audio: false },
                { video: { facingMode: 'user' }, audio: false },
                { video: true, audio: false },
            ];

            let lastErr = null;
            for (const constraints of constraintCandidates) {
                try {
                    const stream = await navigator.mediaDevices.getUserMedia(constraints);
                    this.mediaStream = stream;
                    video.srcObject = stream;
                    await video.play();
                    const ready = await new Promise((resolve) => {
                        if (video.readyState >= 2 && video.videoWidth > 0) return resolve(true);
                        let done = false;
                        const finish = (ok) => {
                            if (done) return;
                            done = true;
                            clearInterval(poll);
                            clearTimeout(tm);
                            resolve(ok);
                        };
                        const poll = setInterval(() => { if (video.videoWidth > 0) finish(true); }, 80);
                        const tm = setTimeout(() => finish(video.videoWidth > 0), 3000);
                    });
                    if (!ready) throw new Error('Webcam terbuka tetapi tidak mengirim frame.');
                    this.cameraReady = true;
                    this.cameraError = '';
                    return;
                } catch (e) {
                    lastErr = e;
                    this.stopCamera();
                    if (e && (e.name === 'NotAllowedError' || e.name === 'PermissionDeniedError')) break;
                }
            }

            this.cameraReady = false;
            const msg = lastErr ? (lastErr.message || lastErr.name) : 'Kamera gagal dibuka';
            this.cameraError = 'Kamera tidak dapat dibuka (' + msg + '). Gunakan Upload Foto jika perlu.';
        },

        stopCamera() {
            if (this.mediaStream) {
                try {
                    this.mediaStream.getTracks().forEach(t => t.stop());
                } catch (_) {}
                this.mediaStream = null;
            }
            const video = document.getElementById('enrollVideo');
            if (video) {
                video.srcObject = null;
            }
            const overlay = document.getElementById('enrollOverlay');
            if (overlay) {
                overlay.getContext('2d').clearRect(0, 0, overlay.width, overlay.height);
            }
            this.cameraReady = false;
        },

        async detectFacesOnSource(source) {
            // Pass 1: TinyFaceDetector 320px (~40ms, sangat ringan & akurat dengan Full 68 Landmarks)
            let dets = await faceapi
                .detectAllFaces(source, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.35 }))
                .withFaceLandmarks()
                .withFaceDescriptors();

            // Pass 2 (fallback ringan hanya jika Pass 1 kosong, misal posisi agak jauh)
            if (!dets || dets.length === 0) {
                dets = await faceapi
                    .detectAllFaces(source, new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.30 }))
                    .withFaceLandmarks()
                    .withFaceDescriptors();
            }
            return dets || [];
        },

        filterForegroundFaces(detections) {
            if (!detections || detections.length <= 1) return detections || [];
            const sorted = [...detections].sort((a, b) => (b.detection.box.width * b.detection.box.height) - (a.detection.box.width * a.detection.box.height));
            const primaryWidth = sorted[0].detection.box.width;
            return sorted.filter(d => d.detection.box.width >= primaryWidth * 0.48);
        },

        makeCompressedThumb(sourceCanvas, maxSide = 320, quality = 0.78) {
            const sw = sourceCanvas.width || 640;
            const sh = sourceCanvas.height || 480;
            const scale = Math.min(1, maxSide / Math.max(sw, sh));
            const c = document.createElement('canvas');
            c.width = Math.max(120, Math.round(sw * scale));
            c.height = Math.max(90, Math.round(sh * scale));
            c.getContext('2d').drawImage(sourceCanvas, 0, 0, c.width, c.height);
            return c.toDataURL('image/jpeg', quality);
        },

        async captureFaceSample() {
            if (!this.modelsLoaded || !this.cameraReady || this.capturing) return;
            const video = document.getElementById('enrollVideo');
            if (!video || video.readyState < 2 || !video.videoWidth) {
                this.statusText = 'Kamera belum mengirim gambar. Klik Coba Aktifkan Kamera.';
                return;
            }
            this.capturing = true;
            this.statusText = 'Mengekstrak 128 titik biometrik wajah...';
            // Beri 1 frame UI agar spinner tombol langsung tampil sebelum inferensi
            await new Promise(r => setTimeout(r, 16));
            try {
                const vw = video.videoWidth || 640;
                const vh = video.videoHeight || 480;
                const scale = Math.min(1, 480 / vw);
                const snapCanvas = document.createElement('canvas');
                snapCanvas.width = Math.round(vw * scale);
                snapCanvas.height = Math.round(vh * scale);
                snapCanvas.getContext('2d').drawImage(video, 0, 0, snapCanvas.width, snapCanvas.height);

                const rawDetections = await this.detectFacesOnSource(snapCanvas);
                const foreground = this.filterForegroundFaces(rawDetections);

                if (foreground.length === 0) {
                    this.statusText = 'Wajah tidak terdeteksi! Pastikan pencahayaan cukup dan wajah menghadap lurus ke kamera.';
                    return;
                }
                if (foreground.length > 1) {
                    this.statusText = `Terdeteksi ${foreground.length} wajah di kamera! Pastikan HANYA karyawan yang didaftarkan yang berada di depan kamera.`;
                    return;
                }

                const result = foreground[0];
                const overlay = document.getElementById('enrollOverlay');
                if (overlay) {
                    overlay.width = snapCanvas.width;
                    overlay.height = snapCanvas.height;
                    const octx = overlay.getContext('2d');
                    octx.clearRect(0, 0, overlay.width, overlay.height);
                    const b = result.detection.box;
                    octx.strokeStyle = '#10b981';
                    octx.lineWidth = 3;
                    octx.strokeRect(b.x, b.y, b.width, b.height);
                }

                this.capturedDescriptors.push(Array.from(result.descriptor));
                this.capturedPreviews.push(this.makeCompressedThumb(snapCanvas, 320, 0.78));
                this.statusText = `Sampel #${this.capturedDescriptors.length} berhasil diambil! Klik Simpan atau tambah hingga 3 sampel.`;
            } catch (e) {
                this.statusText = 'Gagal memproses wajah: ' + e.message;
            } finally {
                this.capturing = false;
            }
        },

        async handlePhotoUpload(evt) {
            const file = evt.target.files[0];
            if (!file || !this.modelsLoaded) return;
            this.capturing = true;
            this.statusText = 'Menganalisis wajah dari foto yang diunggah...';
            try {
                const img = await faceapi.bufferToImage(file);
                // Kecilkan foto besar HP (misal 4000x3000) agar proses cepat & tidak makan RAM
                const c = document.createElement('canvas');
                const maxSide = 640;
                const scale = Math.min(1, maxSide / Math.max(img.width, img.height));
                c.width = Math.round(img.width * scale);
                c.height = Math.round(img.height * scale);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);

                const rawDetections = await this.detectFacesOnSource(c);
                const foreground = this.filterForegroundFaces(rawDetections);

                if (foreground.length === 0) {
                    this.statusText = 'Tidak ada wajah jelas terdeteksi pada foto tersebut. Gunakan foto close-up wajah menghadap depan.';
                    return;
                }
                if (foreground.length > 1) {
                    this.statusText = `Foto mengandung ${foreground.length} wajah! Unggah foto yang hanya menampilkan 1 wajah karyawan.`;
                    return;
                }

                this.capturedDescriptors.push(Array.from(foreground[0].descriptor));
                this.capturedPreviews.push(this.makeCompressedThumb(c, 320, 0.78));
                this.statusText = `Wajah dari foto berhasil diekstrak! Klik Simpan Biometrik Wajah.`;
            } catch (e) {
                this.statusText = 'Gagal membaca foto: ' + e.message;
            } finally {
                evt.target.value = '';
                this.capturing = false;
            }
        },

        resetSamples() {
            this.capturedDescriptors = [];
            this.capturedPreviews = [];
            this.statusText = 'Sampel direset. Silakan ambil ulang foto wajah.';
        },

        updateEmployeeRowInPlace(empData, wasRegistered, isActive) {
            const row = document.querySelector(`tr[data-emp-row="${empData.id}"]`);
            if (row) {
                const avatarSlot = row.querySelector('.emp-avatar-slot');
                if (avatarSlot && empData.face_photo_url) {
                    avatarSlot.innerHTML = `<img src="${empData.face_photo_url}" alt="" loading="lazy" decoding="async" class="rounded-circle border border-slate-200 object-cover" style="width: 36px; height: 36px;">`;
                }
                const statusSlot = row.querySelector('.emp-face-status-slot');
                if (statusSlot) {
                    statusSlot.innerHTML = `<span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] fw-semibold px-2 py-1"><i class="fa-solid fa-circle-check me-1"></i>Terdaftar (${empData.sample_count} sampel)</span>`
                        + (empData.face_registered_at ? `<div class="text-[10px] text-slate-400 mt-0.5">${empData.face_registered_at}</div>` : '');
                }
                const btn = row.querySelector('.emp-face-btn');
                if (btn) {
                    btn.classList.remove('border-primary', 'bg-primary', 'text-white');
                    btn.classList.add('border-teal-200', 'bg-teal-50', 'text-teal-800');
                    const lbl = btn.querySelector('.emp-face-btn-label');
                    if (lbl) lbl.textContent = 'Update Wajah';
                }
            }
            if (!wasRegistered) {
                this.kpiFaceReady += 1;
                if (isActive && this.kpiFaceMissing > 0) {
                    this.kpiFaceMissing -= 1;
                }
            }
        },

        async saveFaceToServer() {
            if (!this.faceTarget || this.capturedDescriptors.length === 0 || this.savingFace) return;
            this.savingFace = true;
            this.statusText = 'Menyimpan biometrik wajah ke server...';

            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 20000);
            const wasRegistered = Number(this.faceTarget.sample_count || 0) > 0;
            const isActive = Boolean(this.faceTarget.is_active);

            try {
                const res = await fetch('{{ url('/hris/karyawan') }}/' + this.faceTarget.id + '/register-face', {
                    method: 'POST',
                    signal: controller.signal,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        face_descriptors: JSON.stringify(this.capturedDescriptors),
                        face_photo_base64: this.capturedPreviews[0]
                    })
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    // Update baris tabel langsung TANPA reload halaman (AI tetap warm di RAM!)
                    if (data.employee) {
                        this.faceTarget.sample_count = data.employee.sample_count;
                        this.updateEmployeeRowInPlace(data.employee, wasRegistered, isActive);
                    }
                    this.toastMsg = data.message;
                    this.closeFaceModal();
                } else {
                    this.statusText = data.message || 'Gagal menyimpan wajah.';
                }
            } catch (e) {
                this.statusText = e.name === 'AbortError'
                    ? 'Koneksi ke server lambat/timeout (20 detik). Klik Simpan sekali lagi.'
                    : 'Error koneksi saat menyimpan wajah: ' + e.message;
            } finally {
                clearTimeout(timeoutId);
                this.savingFace = false;
            }
        }
    };
}
</script>
@endsection
