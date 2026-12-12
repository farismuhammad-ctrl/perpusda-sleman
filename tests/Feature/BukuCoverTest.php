<?php

use App\Models\Buku;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $this->genre = Genre::create(['name' => 'Fiksi']);
});

function gambarCover(string $nama = 'cover.png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nama, base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
    ));
}

/**
 * @param  array<string, mixed>  $ubahan
 * @return array<string, mixed>
 */
function dataBuku(int $genreId, array $ubahan = []): array
{
    return [
        'judul' => 'Laskar Pelangi',
        'harga' => 85000,
        'deskripsi' => 'Kisah anak-anak Belitung.',
        'genre_id' => $genreId,
        ...$ubahan,
    ];
}

function bukuDenganCover(Genre $genre): Buku
{
    $path = gambarCover()->store('buku/cover', 'public');

    return Buku::create(dataBuku($genre->id, ['gambar_cover' => $path]));
}

test('buku baru disimpan bersama genre dan cover', function () {
    $this->post('/buku', dataBuku($this->genre->id, ['gambar_cover' => gambarCover()]))
        ->assertRedirect(route('buku'));

    $buku = Buku::sole();

    expect($buku->genre_id)->toBe($this->genre->id)
        ->and($buku->gambar_cover)->toStartWith('buku/cover/');
    Storage::disk('public')->assertExists($buku->gambar_cover);
});

test('genre dan cover divalidasi saat tambah buku', function (array $ubahan, string $field) {
    $this->post('/buku', dataBuku($this->genre->id, ['gambar_cover' => gambarCover(), ...$ubahan]))
        ->assertSessionHasErrors($field);

    expect(Buku::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'tanpa cover' => [['gambar_cover' => null], 'gambar_cover'],
    'file pdf' => [fn () => ['gambar_cover' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'gambar_cover'],
    'file gif' => [fn () => ['gambar_cover' => UploadedFile::fake()->create('a.gif', 10, 'image/gif')], 'gambar_cover'],
    'lebih dari 2 MB' => [fn () => ['gambar_cover' => UploadedFile::fake()->create('a.jpg', 2049, 'image/jpeg')], 'gambar_cover'],
    'tanpa genre' => [['genre_id' => ''], 'genre_id'],
    'genre tidak ada' => [['genre_id' => 999], 'genre_id'],
]);

test('jpg, png, dan webp berukuran tepat 2 MB diterima', function (string $nama, string $mime) {
    $this->post('/buku', dataBuku($this->genre->id, [
        'gambar_cover' => UploadedFile::fake()->create($nama, 2048, $mime),
    ]))->assertSessionHasNoErrors();

    expect(Buku::count())->toBe(1);
})->with([
    ['a.jpg', 'image/jpeg'],
    ['a.jpeg', 'image/jpeg'],
    ['a.png', 'image/png'],
    ['a.webp', 'image/webp'],
]);

test('form edit menampilkan genre terpilih dan cover tersimpan', function () {
    Genre::create(['name' => 'Umum']);
    $buku = bukuDenganCover($this->genre);

    $this->get(route('buku.edit', $buku))
        ->assertOk()
        ->assertSeeInOrder(['value="'.$this->genre->id.'"', 'selected', 'Fiksi'], false)
        ->assertSee('storage/'.$buku->gambar_cover);
});

test('edit tanpa file baru mempertahankan cover', function () {
    $buku = bukuDenganCover($this->genre);
    $coverLama = $buku->gambar_cover;

    $this->put(route('buku.update', $buku), dataBuku($this->genre->id, ['judul' => 'Edensor']))
        ->assertRedirect(route('buku'));

    expect($buku->refresh()->gambar_cover)->toBe($coverLama)
        ->and($buku->judul)->toBe('Edensor');
    Storage::disk('public')->assertExists($coverLama);
});

test('cover pengganti disimpan dan cover lama dihapus', function () {
    $buku = bukuDenganCover($this->genre);
    $coverLama = $buku->gambar_cover;

    $this->put(route('buku.update', $buku), dataBuku($this->genre->id, ['gambar_cover' => gambarCover('baru.png')]))
        ->assertRedirect(route('buku'));

    expect($buku->refresh()->gambar_cover)->not->toBe($coverLama);
    Storage::disk('public')->assertExists($buku->gambar_cover);
    Storage::disk('public')->assertMissing($coverLama);
});

test('cover pengganti yang tidak valid tidak mengubah cover lama', function () {
    $buku = bukuDenganCover($this->genre);
    $coverLama = $buku->gambar_cover;

    $this->put(route('buku.update', $buku), dataBuku($this->genre->id, [
        'gambar_cover' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
    ]))->assertSessionHasErrors('gambar_cover');

    expect($buku->refresh()->gambar_cover)->toBe($coverLama);
    Storage::disk('public')->assertExists($coverLama);
});

test('buku lama tanpa cover tetap tampil dan bisa diedit', function () {
    $buku = Buku::create(dataBuku($this->genre->id));

    $this->get('/buku')
        ->assertOk()
        ->assertSee('Belum ada cover')
        ->assertDontSee('Unduh Cover');

    $this->put(route('buku.update', $buku), dataBuku($this->genre->id))
        ->assertSessionHasNoErrors();
});

test('unduh cover mengirim attachment bernama sesuai judul', function () {
    $buku = bukuDenganCover($this->genre);

    $this->get(route('buku.cover.download', $buku))
        ->assertOk()
        ->assertDownload('cover-laskar-pelangi.png');
});

test('unduh cover menghasilkan 404 jika path kosong atau file hilang', function (?string $path) {
    $buku = Buku::create(dataBuku($this->genre->id, ['gambar_cover' => $path]));

    $this->get(route('buku.cover.download', $buku))->assertNotFound();
})->with([null, 'buku/cover/hilang.png']);

test('unduh cover memerlukan login', function () {
    $buku = bukuDenganCover($this->genre);
    auth()->logout();

    $this->get(route('buku.cover.download', $buku))->assertRedirect(route('login'));
});
