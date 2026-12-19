<x-layout>
    <main class="min-h-[calc(100vh-4.5rem)] bg-slate-50">
        <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 sm:py-16 lg:px-12">
            <header class="mb-10 max-w-2xl">
                <h1 class="text-3xl font-semibold tracking-tight text-slate-900 sm:text-4xl">Ini adalah buku</h1>
                <p class="mt-3 text-base leading-7 text-slate-600">Jelajahi koleksi buku pilihan kami di Perpusda Sleman</p>
                <div aria-hidden="true" class="mt-6 h-1 w-16 rounded-full bg-gradient-to-r from-sky-600 to-sky-300"></div>
            </header>

            <div class="flex justify-end mb-5">
                <a href="{{ route('buku.create') }}" class="bg-sky-600 px-3 py-2 rounded-2xl text-white font-bold">Tambah
                    buku</a>
            </div>

            <form method="GET" action="{{ route('buku') }}" role="search" aria-label="Pencarian dan filter katalog"
                class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-900/5 sm:p-6">
                @php
                    $inputClass = 'min-h-11 w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4 focus:ring-sky-500/10 sm:text-sm ';
                    $kelas = fn (string $field) => $inputClass.($filterErrors->has($field) ? 'border-red-500 focus:border-red-600' : 'border-slate-300 hover:border-slate-400 focus:border-sky-500');
                @endphp

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <div class="space-y-1.5 md:col-span-2 xl:col-span-1">
                        <label for="q" class="block text-sm font-medium text-slate-700">Kata kunci</label>
                        <input type="search" id="q" name="q" value="{{ $filters['q'] ?? ($input['q'] ?? '') }}"
                            maxlength="255" placeholder="Judul atau deskripsi" class="{{ $kelas('q') }}"
                            @if ($filterErrors->has('q')) aria-invalid="true" aria-describedby="q-error" @endif>
                        @if ($filterErrors->has('q'))
                            <p id="q-error" role="alert" class="text-sm text-red-600">{{ $filterErrors->first('q') }}</p>
                        @endif
                    </div>

                    <div class="space-y-1.5">
                        <label for="genre_id" class="block text-sm font-medium text-slate-700">Genre</label>
                        <select id="genre_id" name="genre_id" class="{{ $kelas('genre_id') }}"
                            @if ($filterErrors->has('genre_id')) aria-invalid="true" aria-describedby="genre_id-error" @endif>
                            <option value="">Semua Genre</option>
                            @foreach ($genreList as $genre)
                                <option value="{{ $genre->id }}" @selected((string) ($filters['genre_id'] ?? '') === (string) $genre->id)>{{ $genre->name }}</option>
                            @endforeach
                        </select>
                        @if ($filterErrors->has('genre_id'))
                            <p id="genre_id-error" role="alert" class="text-sm text-red-600">{{ $filterErrors->first('genre_id') }}</p>
                        @endif
                    </div>

                    <div class="space-y-1.5">
                        <label for="harga_min" class="block text-sm font-medium text-slate-700">Harga minimum (Rp)</label>
                        <input type="number" id="harga_min" name="harga_min" min="0" step="1" inputmode="numeric"
                            value="{{ $filters['harga_min'] ?? ($input['harga_min'] ?? '') }}"
                            placeholder="Contoh: 70000" class="{{ $kelas('harga_min') }}"
                            @if ($filterErrors->has('harga_min')) aria-invalid="true" aria-describedby="harga_min-error" @endif>
                        @if ($filterErrors->has('harga_min'))
                            <p id="harga_min-error" role="alert" class="text-sm text-red-600">{{ $filterErrors->first('harga_min') }}</p>
                        @endif
                    </div>

                    <div class="space-y-1.5">
                        <label for="harga_max" class="block text-sm font-medium text-slate-700">Harga maksimum (Rp)</label>
                        <input type="number" id="harga_max" name="harga_max" min="0" step="1" inputmode="numeric"
                            value="{{ $filters['harga_max'] ?? ($input['harga_max'] ?? '') }}"
                            placeholder="Contoh: 120000" class="{{ $kelas('harga_max') }}"
                            @if ($filterErrors->has('harga_max')) aria-invalid="true" aria-describedby="harga_max-error" @endif>
                        @if ($filterErrors->has('harga_max'))
                            <p id="harga_max-error" role="alert" class="text-sm text-red-600">{{ $filterErrors->first('harga_max') }}</p>
                        @endif
                    </div>
                </div>

                <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('buku') }}"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-200 bg-white px-5 py-2.5 text-sm font-medium text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600">
                        Reset
                    </a>
                    <button type="submit"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600 active:bg-sky-800">
                        Cari &amp; Filter
                    </button>
                </div>
            </form>

            @if ($bukuList->total() > 0)
                <p class="mb-4 text-sm text-slate-600" aria-live="polite">
                    Menampilkan {{ $bukuList->firstItem() }}–{{ $bukuList->lastItem() }} dari {{ $bukuList->total() }} buku
                </p>
            @endif

            @if ($bukuList->isEmpty())
                <div class="rounded-2xl border border-dashed border-sky-200 bg-white px-6 py-14 text-center">
                    <p class="text-lg font-semibold text-slate-900">Tidak ada buku yang cocok</p>
                    <p class="mt-2 text-sm text-slate-600">
                        {{ $filterAktif ? 'Coba ubah kata kunci atau filter yang digunakan.' : 'Belum ada buku di katalog.' }}
                    </p>
                    @if ($filterAktif)
                        <a href="{{ route('buku') }}"
                            class="mt-5 inline-flex min-h-11 items-center rounded-lg bg-sky-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-sky-700">
                            Hapus semua filter
                        </a>
                    @endif
                </div>
            @else
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($bukuList as $buku)
                        <x-card :buku="$buku" />
                    @endforeach
                </div>
            @endif

            @if ($bukuList->hasPages())
                <div class="mt-8">
                    {{ $bukuList->links() }}
                </div>
            @endif
        </div>
    </main>
</x-layout>
