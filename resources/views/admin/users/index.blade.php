<x-layouts.staff title="Manajemen Pengguna" heading="Manajemen Pengguna">
    <div class="page-title">
        <div>
            <h1>Manajemen Pengguna &amp; Staf</h1>
            <p>Kelola akun admin, kasir, pelanggan, serta verifikasi dokumen identitas KTP &amp; SIM.</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
            <x-icon name="plus" />
            <span>Tambah Pengguna</span>
        </a>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <nav class="category-tabs" aria-label="Filter peran pengguna">
        <a href="{{ route('admin.users.index') }}" class="chip {{ ! $role && ! $onlyPendingDocuments ? 'active' : '' }}" @if(! $role && ! $onlyPendingDocuments) aria-current="page" @endif><span>Semua</span></a>
        @foreach($roles as $key => $label)
            <a href="{{ route('admin.users.index', ['role' => $key]) }}" class="chip {{ $role === $key ? 'active' : '' }}" @if($role === $key) aria-current="page" @endif><span>{{ $label }}</span></a>
        @endforeach
        <a href="{{ route('admin.users.index', ['dokumen' => 1]) }}" class="chip {{ $onlyPendingDocuments ? 'active' : '' }}" @if($onlyPendingDocuments) aria-current="page" @endif>
            <span>Dokumen menunggu</span>
            <span class="chip-count">{{ $pendingDocumentCount }}</span>
        </a>
    </nav>

    <section class="table-panel">
        <search>
            <form class="table-tools" action="{{ route('admin.users.index') }}" method="GET" aria-label="Cari pengguna">
                @if($role)<input type="hidden" name="role" value="{{ $role }}">@endif
                @if($onlyPendingDocuments)<input type="hidden" name="dokumen" value="1">@endif
                <div class="search-field">
                    <x-icon name="search" />
                    <label for="user-search" class="sr-only">Cari nama, email, atau nomor telepon</label>
                    <input id="user-search" name="q" type="search" value="{{ $search }}" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="Nama, email, atau nomor telepon">
                </div>
                <div class="inline-actions">
                    <button type="submit" class="btn btn-dark"><x-icon name="search" /><span>Cari</span></button>
                    @if($search !== '' || $role || $onlyPendingDocuments)
                        <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </search>

        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar pengguna">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Pengguna</th>
                        <th scope="col">Dokumen KTP &amp; SIM</th>
                        <th scope="col">Peran</th>
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        @php($document = $user->dokumenPelanggan)
                        <tr>
                            <th scope="row">
                                <div class="od-row" style="--od-gap:12px;">
                                    <span class="avatar">{{ $user->initials }}</span>
                                    <div>
                                        <strong>{{ $user->name }}</strong>
                                        <small>{{ $user->email }}@if($user->phone) &bull; {{ $user->phone }}@endif &bull; {{ $user->transaksi_count }} pesanan</small>
                                    </div>
                                </div>
                            </th>
                            <td>
                                @if($document)
                                    <span class="badge {{ $document->status_badge_class }}"><x-icon name="shield" />{{ $document->status_label }}</span>
                                    @if($document->isVerifiedWithPurgedFiles())
                                        <small class="muted" style="display:block; margin-top:6px;">Foto dihapus otomatis demi privasi</small>
                                    @elseif($document->file_ktp || $document->file_sim)
                                        <small class="inline-actions" style="margin-top:6px;">
                                            @if($document->file_ktp)<a href="{{ route('files.document', [$user->id, 'ktp']) }}" target="_blank" rel="noopener" class="text-link" style="gap:4px;" aria-label="Lihat KTP {{ $user->name }}" title="Lihat KTP {{ $user->name }}"><x-icon name="eye" /><span>KTP</span></a>@endif
                                            @if($document->file_sim)<a href="{{ route('files.document', [$user->id, 'sim']) }}" target="_blank" rel="noopener" class="text-link" style="gap:4px;" aria-label="Lihat SIM {{ $user->name }}" title="Lihat SIM {{ $user->name }}"><x-icon name="eye" /><span>SIM</span></a>@endif
                                        </small>
                                    @endif
                                    @if($document->status_verifikasi === 'menunggu_validasi')
                                        <form action="{{ route('admin.users.document', $user->id) }}" method="POST" class="inline-actions" style="margin-top:8px;" aria-label="Verifikasi dokumen {{ $user->name }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" name="status" value="disetujui" class="btn btn-outline btn-small" style="color:var(--green);">Setujui</button>
                                            <button type="submit" name="status" value="ditolak" class="btn btn-outline btn-small" style="color:var(--red);">Tolak</button>
                                        </form>
                                    @endif
                                @else
                                    <span class="badge">Belum upload</span>
                                @endif
                            </td>
                            <td>
                                @if($user->is(Auth::user()))
                                    <span class="badge blue">{{ $user->role_label }} (Anda)</span>
                                @else
                                    <form action="{{ route('admin.users.role', $user->id) }}" method="POST" class="inline-actions" aria-label="Ubah peran {{ $user->name }}">
                                        @csrf
                                        @method('PATCH')
                                        <label for="role-{{ $user->id }}" class="sr-only">Peran {{ $user->name }}</label>
                                        <select id="role-{{ $user->id }}" name="role" style="width:auto; min-height:40px;">
                                            @foreach($roles as $key => $label)
                                                <option value="{{ $key }}" @selected($user->role === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-outline btn-small">Simpan</button>
                                    </form>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-actions" style="justify-content:flex-end;">
                                    <a href="{{ route('admin.users.edit', $user->id) }}" class="btn btn-outline btn-small btn-icon" aria-label="Ubah {{ $user->name }}" title="Ubah {{ $user->name }}">
                                        <x-icon name="edit" />
                                    </a>
                                    @if(! $user->is(Auth::user()))
                                        <form action="{{ route('admin.users.destroy', $user->id) }}" method="POST" data-confirm="Hapus pengguna {{ $user->name }}? Tindakan ini tidak dapat dibatalkan." aria-label="Hapus pengguna {{ $user->name }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline btn-small btn-icon" style="color:var(--red);" aria-label="Hapus pengguna {{ $user->name }}" title="Hapus pengguna {{ $user->name }}">
                                                <x-icon name="trash" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="table-empty">Tidak ada pengguna yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>{{ $users->total() }} pengguna</span>
            @if($users->hasPages())
                <div class="inline-actions">
                    @if(! $users->onFirstPage())<a href="{{ $users->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya"><x-icon name="back" /></a>@endif
                    @if($users->hasMorePages())<a href="{{ $users->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya"><x-icon name="arrow" /></a>@endif
                </div>
            @endif
        </div>
    </section>
</x-layouts.staff>
