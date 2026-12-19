<?php

use App\Models\Buku;
use App\Models\Genre;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->fiksi = Genre::create(['name' => 'Fiksi']);
    $this->umum = Genre::create(['name' => 'Umum']);
});

/**
 * @param  array<string, mixed>  $atribut
 */
function buatBuku(string $judul, int $harga, int $genreId, array $atribut = []): Buku
{
    return Buku::create([
        'judul' => $judul,
        'harga' => $harga,
        'deskripsi' => $atribut['deskripsi'] ?? 'Deskripsi biasa.',
        'genre_id' => $genreId,
    ]);
}

test('katalog tanpa parameter menampilkan semua buku', function () {
    buatBuku('Bumi', 75000, $this->fiksi->id);
    buatBuku('Hujan', 75000, $this->umum->id);

    $this->get('/buku')->assertOk()->assertSee('Bumi')->assertSee('Hujan')
        ->assertSee('Menampilkan 1–2 dari 2 buku', false);
});

test('katalog memerlukan login', function () {
    auth()->logout();

    $this->get('/buku')->assertRedirect(route('login'));
});

test('pencarian mencocokkan judul atau deskripsi', function () {
    buatBuku('Bumi', 75000, $this->fiksi->id);
    buatBuku('Hujan', 75000, $this->fiksi->id, ['deskripsi' => 'Tentang bumi yang berubah.']);
    buatBuku('Laut', 75000, $this->fiksi->id);

    $this->get('/buku?q=bumi')->assertOk()
        ->assertSee('Bumi')->assertSee('Hujan')->assertDontSee('Laut')
        ->assertSee('dari 2 buku');
});

test('pencarian digabung dengan filter memakai AND', function () {
    buatBuku('Bumi', 75000, $this->fiksi->id);
    buatBuku('Bumi Manusia', 95000, $this->umum->id);
    buatBuku('Laut', 75000, $this->fiksi->id, ['deskripsi' => 'Ada bumi di sini.']);

    $this->get('/buku?q=bumi&genre_id='.$this->fiksi->id)->assertOk()
        ->assertSee('dari 2 buku')->assertDontSee('Bumi Manusia');
});

test('karakter wildcard pada kata kunci diperlakukan sebagai teks biasa', function () {
    buatBuku('Diskon 50% Buku', 10000, $this->fiksi->id);
    buatBuku('Buku Biasa', 10000, $this->fiksi->id);

    $this->get('/buku?q=50%25')->assertSee('dari 1 buku')->assertDontSee('Buku Biasa');
});

test('filter genre hanya mengambil buku genre terpilih', function () {
    buatBuku('Bumi', 75000, $this->fiksi->id);
    buatBuku('Hujan', 75000, $this->umum->id);

    $this->get('/buku?genre_id='.$this->umum->id)->assertSee('Hujan')->assertDontSee('Bumi');
});

test('filter harga memakai batas inklusif', function (array $query, array $terlihat) {
    foreach ([50000, 70000, 100000, 120000, 150000] as $harga) {
        buatBuku("Buku {$harga}", $harga, $this->fiksi->id);
    }

    $respons = $this->get('/buku?'.http_build_query($query))->assertOk();

    foreach ([50000, 70000, 100000, 120000, 150000] as $harga) {
        in_array($harga, $terlihat, true)
            ? $respons->assertSee("Buku {$harga}")
            : $respons->assertDontSee("Buku {$harga}");
    }
})->with([
    'min dan max' => [['harga_min' => 70000, 'harga_max' => 120000], [70000, 100000, 120000]],
    'hanya min' => [['harga_min' => 120000], [120000, 150000]],
    'hanya max' => [['harga_max' => 70000], [50000, 70000]],
    'min sama max' => [['harga_min' => 100000, 'harga_max' => 100000], [100000]],
    'min nol' => [['harga_min' => 0], [50000, 70000, 100000, 120000, 150000]],
]);

test('input tidak valid menampilkan pesan dan tidak dipakai sebagai filter', function (array $query, string $pesan) {
    buatBuku('Bumi', 75000, $this->fiksi->id);

    $this->get('/buku?'.http_build_query($query))->assertOk()->assertSee($pesan)->assertSee('Bumi');
})->with([
    'max lebih kecil dari min' => [['harga_min' => 100, 'harga_max' => 50], 'Harga maksimum tidak boleh lebih kecil daripada harga minimum.'],
    'harga negatif' => [['harga_min' => -5], 'Harga minimum tidak boleh negatif.'],
    'harga bukan bilangan bulat' => [['harga_max' => '12.5'], 'Harga maksimum harus berupa bilangan bulat.'],
    'genre tidak ada' => [['genre_id' => 999], 'Genre yang dipilih tidak valid.'],
    'kata kunci terlalu panjang' => [['q' => str_repeat('a', 101)], 'Kata kunci maksimal 100 karakter.'],
]);

test('array pada parameter tidak menyebabkan error', function () {
    $this->get('/buku?q[]=a&genre_id[]=1&harga_min[]=1')->assertOk();
});

test('pagination menampilkan 9 buku per halaman, terbaru lebih dahulu', function () {
    foreach (range(1, 12) as $i) {
        buatBuku("Judul Nomor {$i}", 1000, $this->fiksi->id);
    }

    $this->get('/buku')->assertOk()
        ->assertSee('Menampilkan 1–9 dari 12 buku', false)
        ->assertSeeInOrder(['Judul Nomor 12', 'Judul Nomor 4'])
        ->assertDontSee('Judul Nomor 3');

    $this->get('/buku?page=2')->assertSee('Menampilkan 10–12 dari 12 buku', false)
        ->assertSee('Judul Nomor 3')->assertSee('Judul Nomor 1')->assertDontSee('Judul Nomor 12');
});

test('navigasi halaman hanya muncul jika lebih dari satu halaman', function () {
    foreach (range(1, 9) as $i) {
        buatBuku("Buku {$i}", 1000, $this->fiksi->id);
    }
    $this->get('/buku')->assertDontSee('Pagination Navigation');

    buatBuku('Buku 10', 1000, $this->fiksi->id);
    $this->get('/buku')->assertSee('Pagination Navigation');
});

test('link pagination mempertahankan filter aktif', function () {
    foreach (range(1, 12) as $i) {
        buatBuku("Bumi {$i}", 80000, $this->fiksi->id);
    }

    $html = $this->get('/buku?q=bumi&genre_id='.$this->fiksi->id.'&harga_min=50000&harga_max=150000')
        ->assertOk()->getContent();

    expect($html)->toContain('page=2')
        ->and(html_entity_decode($html))->toContain('q=bumi&genre_id='.$this->fiksi->id.'&harga_min=50000&harga_max=150000&page=2');
});

test('form menampilkan kembali nilai filter dan pilihan genre', function () {
    $this->get('/buku?q=bumi&genre_id='.$this->umum->id.'&harga_min=1000&harga_max=2000')
        ->assertSee('value="bumi"', false)
        ->assertSee('value="1000"', false)
        ->assertSee('value="2000"', false)
        ->assertSeeInOrder(['value="'.$this->umum->id.'"', 'selected', 'Umum'], false)
        ->assertSee('Semua Genre')
        ->assertSee('Reset');
});

test('tampilan kosong menawarkan hapus filter hanya saat filter aktif', function () {
    $this->get('/buku')->assertSee('Tidak ada buku yang cocok')->assertDontSee('Hapus semua filter');

    $this->get('/buku?q=tidakada')->assertSee('Tidak ada buku yang cocok')->assertSee('Hapus semua filter')
        ->assertDontSee('Menampilkan');
});

test('jumlah query tetap walau buku banyak (eager loading)', function () {
    foreach (range(1, 9) as $i) {
        buatBuku("Buku {$i}", 1000, ($i % 2) ? $this->fiksi->id : $this->umum->id);
    }

    DB::enableQueryLog();
    $this->get('/buku')->assertOk();
    $query = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "genres"'));

    expect($query->count())->toBeLessThanOrEqual(2);
});
