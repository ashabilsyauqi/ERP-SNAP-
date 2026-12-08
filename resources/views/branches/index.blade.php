@extends('layouts.app')

@section('title', 'Branches & Companies')
@section('page-title', 'Settings / Companies & Branches (Manajemen Cabang)')

@section('action-buttons')
<button type="button" class="btn-odoo-primary" data-bs-toggle="modal" data-bs-target="#modalAddBranch">
    <i class="fa-solid fa-plus"></i>
    <span>New Branch</span>
</button>
<form action="{{ route('branches.sync-catalog') }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menyinkronkan seluruh katalog master bahan baku ke semua cabang?')">
    @csrf
    <button type="submit" class="btn-odoo-secondary" title="Pastikan semua cabang memiliki master produk yang sama dengan stok awal 0">
        <i class="fa-solid fa-arrows-rotate text-blue-600"></i>
        <span>Sinkronkan Produk ke Semua Cabang</span>
    </button>
</form>
@endsection

@section('content')
<div id="main-view-wrapper" data-view-wrapper>

    <!-- Main Odoo Sheet -->
    <div class="o_form_sheet p-0 overflow-hidden bg-white">
        <div class="table-responsive">
            <table class="table table-hover o_list_table mb-0" id="main-table">
                <thead>
                    <tr>
                        <th style="width: 40px;" class="ps-3 text-center no-sort">
                            <input type="checkbox" class="form-check-input">
                        </th>
                        <th class="sortable">Branch Name (Nama Cabang)</th>
                        <th class="sortable">Address (Alamat)</th>
                        <th class="sortable">Phone (Telepon)</th>
                        <th class="sortable">Rekening Transfer Invoice</th>
                        <th class="sortable text-center">Status</th>
                        <th class="text-center no-sort" style="width: 140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($branches as $branch)
                        <tr class="search-row">
                            <td class="ps-3 text-center">
                                <input type="checkbox" class="form-check-input">
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="rounded bg-slate-100 border p-1 d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                        <i class="fa-solid fa-building-circle-check text-teal-600 text-xs"></i>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-slate-900">{{ $branch->nama_cabang }}</div>
                                        <span class="text-[10px] text-slate-400 font-mono">Branch ID: #BR-{{ $branch->id }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="text-slate-600 text-xs">
                                {{ $branch->alamat ?? '-' }}
                            </td>
                            <td>
                                @if($branch->telepon)
                                    <span class="badge bg-light text-slate-700 border text-[11px] font-mono">
                                        <i class="fa-solid fa-phone me-1 opacity-70"></i> {{ $branch->telepon }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic text-[11px]">-</span>
                                @endif
                            </td>
                            <td>
                                @if($branch->hasBankAccount())
                                    <div class="text-xs fw-bold text-blue-900 font-mono text-nowrap">
                                        {{ $branch->bank_name ?: 'Bank' }}: {{ $branch->bank_account_number }}
                                    </div>
                                    <div class="text-[11px] text-slate-500">A/N {{ $branch->bank_account_holder ?: '-' }}</div>
                                @else
                                    <span class="text-slate-400 italic text-[11px]">Belum diatur</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px]">Active</span>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" 
                                            onclick='openEditBranchModal(@json($branch))' 
                                            class="btn btn-sm btn-outline-secondary py-0 px-2" 
                                            title="Edit Cabang & Rekening">
                                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                                    </button>
                                    <form action="{{ route('branches.destroy', $branch->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus cabang {{ addslashes($branch->nama_cabang) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus Cabang">
                                            <i class="fa-solid fa-trash text-xs"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">Belum ada unit cabang.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bootstrap 5 Modal Tambah Cabang -->
    <div class="modal fade" id="modalAddBranch" tabindex="-1" aria-labelledby="modalAddBranchLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 border shadow-lg overflow-hidden">
                <form action="{{ route('branches.store') }}" method="POST">
                    @csrf
                    <div class="bg-slate-50 px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h5 class="fs-6 fw-bold text-slate-800 mb-0 d-flex align-items-center gap-2" id="modalAddBranchLabel">
                            <i class="fa-solid fa-building-circle-check text-teal-600"></i> New Company / Branch
                        </h5>
                        <button type="button" class="btn-close text-xs" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label font-semibold text-slate-700 text-xs uppercase">Branch Name / Nama Cabang <span class="text-danger">*</span></label>
                            <input type="text" name="nama_cabang" required class="form-control form-control-sm" placeholder="e.g. Snaprint Margonda / Cabang Depok">
                        </div>
                        <div class="mb-3">
                            <label class="form-label font-semibold text-slate-700 text-xs uppercase">Phone / Telepon</label>
                            <input type="text" name="telepon" class="form-control form-control-sm" placeholder="e.g. 021-77889900">
                        </div>
                        <div class="mb-3">
                            <label class="form-label font-semibold text-slate-700 text-xs uppercase">Full Address / Alamat Lengkap</label>
                            <textarea name="alamat" rows="2" class="form-control form-control-sm" placeholder="e.g. Jl. Margonda Raya No. 45, Depok"></textarea>
                        </div>
                        <div class="p-3 bg-blue-50/60 border border-blue-200 rounded-3">
                            <div class="text-[11px] fw-bold text-blue-900 uppercase mb-2"><i class="fa-solid fa-building-columns me-1"></i> Rekening Transfer Invoice (Opsional)</div>
                            <div class="row g-2 mb-2">
                                <div class="col-4">
                                    <label class="form-label text-[11px] text-slate-600 mb-0.5">Bank</label>
                                    <input type="text" name="bank_name" class="form-control form-control-sm" placeholder="BCA">
                                </div>
                                <div class="col-8">
                                    <label class="form-label text-[11px] text-slate-600 mb-0.5">Nomor Rekening</label>
                                    <input type="text" name="bank_account_number" class="form-control form-control-sm font-mono" placeholder="3521648773">
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label text-[11px] text-slate-600 mb-0.5">Atas Nama (A/N)</label>
                                <input type="text" name="bank_account_holder" class="form-control form-control-sm" placeholder="Nama Pemilik Rekening">
                            </div>
                            <div>
                                <label class="form-label text-[11px] text-slate-600 mb-0.5">Catatan Transfer di Invoice</label>
                                <input type="text" name="transfer_note" class="form-control form-control-sm" placeholder="Mohon kirimkan bukti transfernya agar bisa kami proses cetak ya ka">
                            </div>
                        </div>
                    </div>
                    <div class="bg-slate-50 border-top px-4 py-2.5 d-flex justify-content-end gap-2">
                        <button type="button" class="btn-odoo-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn-odoo-primary">Save Branch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 Modal Edit Cabang -->
    <div class="modal fade" id="modalEditBranch" tabindex="-1" aria-labelledby="modalEditBranchLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 border shadow-lg overflow-hidden">
                <form id="formEditBranch" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="bg-slate-50 px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h5 class="fs-6 fw-bold text-slate-800 mb-0 d-flex align-items-center gap-2" id="modalEditBranchLabel">
                            <i class="fa-solid fa-pen-to-square text-teal-600"></i> Edit Branch
                        </h5>
                        <button type="button" class="btn-close text-xs" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label font-semibold text-slate-700 text-xs uppercase">Branch Name / Nama Cabang <span class="text-danger">*</span></label>
                            <input type="text" name="nama_cabang" id="edit_nama_cabang" required class="form-control form-control-sm">
                        </div>
                        <div class="mb-3">
                            <label class="form-label font-semibold text-slate-700 text-xs uppercase">Phone / Telepon</label>
                            <input type="text" name="telepon" id="edit_telepon" class="form-control form-control-sm">
                        </div>
                        <div class="mb-3">
                            <label class="form-label font-semibold text-slate-700 text-xs uppercase">Full Address / Alamat Lengkap</label>
                            <textarea name="alamat" id="edit_alamat" rows="2" class="form-control form-control-sm"></textarea>
                        </div>
                        <div class="p-3 bg-blue-50/60 border border-blue-200 rounded-3">
                            <div class="text-[11px] fw-bold text-blue-900 uppercase mb-2"><i class="fa-solid fa-building-columns me-1"></i> Rekening Transfer Invoice</div>
                            <div class="row g-2 mb-2">
                                <div class="col-4">
                                    <label class="form-label text-[11px] text-slate-600 mb-0.5">Bank</label>
                                    <input type="text" name="bank_name" id="edit_bank_name" class="form-control form-control-sm" placeholder="BCA">
                                </div>
                                <div class="col-8">
                                    <label class="form-label text-[11px] text-slate-600 mb-0.5">Nomor Rekening</label>
                                    <input type="text" name="bank_account_number" id="edit_bank_account_number" class="form-control form-control-sm font-mono" placeholder="3521648773">
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label text-[11px] text-slate-600 mb-0.5">Atas Nama (A/N)</label>
                                <input type="text" name="bank_account_holder" id="edit_bank_account_holder" class="form-control form-control-sm" placeholder="Nama Pemilik Rekening">
                            </div>
                            <div>
                                <label class="form-label text-[11px] text-slate-600 mb-0.5">Catatan Transfer di Invoice</label>
                                <input type="text" name="transfer_note" id="edit_transfer_note" class="form-control form-control-sm" placeholder="Mohon kirimkan bukti transfernya agar bisa kami proses cetak ya ka">
                            </div>
                        </div>
                    </div>
                    <div class="bg-slate-50 border-top px-4 py-2.5 d-flex justify-content-end gap-2">
                        <button type="button" class="btn-odoo-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn-odoo-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function openEditBranchModal(branch) {
    const form = document.getElementById('formEditBranch');
    form.action = '/branches/' + branch.id;

    document.getElementById('edit_nama_cabang').value = branch.nama_cabang || '';
    document.getElementById('edit_alamat').value = branch.alamat || '';
    document.getElementById('edit_telepon').value = branch.telepon || '';
    document.getElementById('edit_bank_name').value = branch.bank_name || '';
    document.getElementById('edit_bank_account_number').value = branch.bank_account_number || '';
    document.getElementById('edit_bank_account_holder').value = branch.bank_account_holder || '';
    document.getElementById('edit_transfer_note').value = branch.transfer_note || '';

    const modalEl = document.getElementById('modalEditBranch');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}
</script>
@endsection
