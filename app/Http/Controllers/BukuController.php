<?php

namespace App\Http\Controllers;

use App\Models\Buku;
use App\Models\Genre;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BukuController extends Controller
{
    public function index(): View
    {
        return view('buku.index', [
            'bukuList' => Buku::with('genre')->latest()->get(),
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
