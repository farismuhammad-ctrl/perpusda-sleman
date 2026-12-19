<?php

namespace App\Http\Controllers;

use App\Models\Buku;
use App\Models\Genre;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BukuController extends Controller
{
    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'genre_id' => ['nullable', 'integer', 'exists:genres,id'],
            'harga_min' => ['nullable', 'integer', 'min:0'],
            'harga_max' => ['nullable', 'integer', 'min:0', Rule::when(filled($request->query('harga_min')), ['gte:harga_min'])],
        ], [
            'q.max' => 'Kata kunci maksimal 100 karakter.',
            'q.string' => 'Kata kunci tidak valid.',
            'genre_id.integer' => 'Genre yang dipilih tidak valid.',
            'genre_id.exists' => 'Genre yang dipilih tidak valid.',
            'harga_min.integer' => 'Harga minimum harus berupa bilangan bulat.',
            'harga_min.min' => 'Harga minimum tidak boleh negatif.',
            'harga_max.integer' => 'Harga maksimum harus berupa bilangan bulat.',
            'harga_max.min' => 'Harga maksimum tidak boleh negatif.',
            'harga_max.gte' => 'Harga maksimum tidak boleh lebih kecil daripada harga minimum.',
        ]);

        // Hanya nilai yang lolos validasi yang dipakai sebagai filter.
        $errors = $validator->errors();
        $input = collect($request->only(['q', 'genre_id', 'harga_min', 'harga_max']))
            ->map(fn ($value) => is_scalar($value) ? (string) $value : '');
        $filters = $input
            ->reject(fn ($value, string $key) => $errors->has($key) || blank($value))
            ->all();

        $bukuList = Buku::query()
            ->with('genre')
            ->when($filters['q'] ?? null, function (Builder $query, string $kataKunci) {
                $pola = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $kataKunci).'%';

                $query->where(function (Builder $query) use ($pola) {
                    $query->whereRaw("judul like ? escape '!'", [$pola])
                        ->orWhereRaw("deskripsi like ? escape '!'", [$pola]);
                });
            })
            ->when($filters['genre_id'] ?? null, fn (Builder $query, $genreId) => $query->where('genre_id', $genreId))
            ->when(isset($filters['harga_min']), fn (Builder $query) => $query->where('harga', '>=', (int) $filters['harga_min']))
            ->when(isset($filters['harga_max']), fn (Builder $query) => $query->where('harga', '<=', (int) $filters['harga_max']))
            ->latest()
            ->orderByDesc('id')
            ->paginate(9)
            ->withQueryString();

        return view('buku.index', [
            'bukuList' => $bukuList,
            'genreList' => Genre::query()->orderBy('name')->get(),
            'filters' => $filters,
            'filterErrors' => $errors,
            'input' => $input,
            'filterAktif' => $input->contains(fn (string $value) => $value !== ''),
        ]);
    }

    public function create(): View
    {
        return view('buku.create', [
            'genreList' => Genre::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateBuku($request, coverRule: 'required');

        $data['gambar_cover'] = $request->file('gambar_cover')->store('buku/cover', 'public');

        abort_if($data['gambar_cover'] === false, 500, 'Gambar cover gagal disimpan.');

        Buku::create($data);

        return redirect()->route('buku');
    }

    public function edit(Buku $buku): View
    {
        return view('buku.edit', [
            'buku' => $buku,
            'genreList' => Genre::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Buku $buku): RedirectResponse
    {
        $data = $this->validateBuku($request, coverRule: 'nullable');
        $coverLama = $buku->gambar_cover;

        unset($data['gambar_cover']);

        if ($request->hasFile('gambar_cover')) {
            $data['gambar_cover'] = $request->file('gambar_cover')->store('buku/cover', 'public');

            abort_if($data['gambar_cover'] === false, 500, 'Gambar cover gagal disimpan.');
        }

        $buku->update($data);

        // Cover lama baru dihapus setelah data baru berhasil disimpan.
        if (isset($data['gambar_cover']) && $coverLama) {
            Storage::disk('public')->delete($coverLama);
        }

        return redirect()->route('buku');
    }

    public function downloadCover(Buku $buku): StreamedResponse
    {
        $disk = Storage::disk('public');
        $path = $buku->gambar_cover;

        abort_if(blank($path) || ! $disk->exists($path), 404);

        $namaJudul = Str::slug($buku->judul) ?: "buku-{$buku->id}";
        $ekstensi = pathinfo($path, PATHINFO_EXTENSION);

        return $disk->download($path, "cover-{$namaJudul}.{$ekstensi}");
    }

    public function buku(): View
    {
        return $this->index();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBuku(Request $request, string $coverRule): array
    {
        return $request->validate([
            'judul' => ['required', 'max:255'],
            'harga' => ['required', 'integer', 'min:0'],
            'deskripsi' => ['required', 'max:255'],
            'genre_id' => ['required', 'integer', 'exists:genres,id'],
            'gambar_cover' => [$coverRule, 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'genre_id.required' => 'Genre wajib dipilih.',
            'genre_id.integer' => 'Genre yang dipilih tidak valid.',
            'genre_id.exists' => 'Genre yang dipilih tidak valid.',
            'gambar_cover.required' => 'Gambar cover wajib diunggah.',
            'gambar_cover.image' => 'File cover harus berupa gambar.',
            'gambar_cover.mimes' => 'Cover harus berformat JPG, JPEG, PNG, atau WebP.',
            'gambar_cover.max' => 'Ukuran cover maksimal 2 MB.',
            'gambar_cover.uploaded' => 'Cover gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
        ]);
    }
}
