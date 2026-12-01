# Keterangan Foto Artikel — Design

Tanggal: 2026-12-01
Status: disetujui

## Intent

Foto pada artikel kabarkita belum bisa diberi keterangan. Referensi
(umbaran.id) menampilkan keterangan kecil, abu-abu, rata tengah di bawah
foto — baik untuk foto utama maupun foto di dalam isi artikel.

## Goals

- Gambar utama artikel punya keterangan opsional yang diisi dari form admin.
- Gambar yang disisipkan lewat editor isi artikel punya keterangan opsional.
- Tampilan keterangan mengikuti referensi: teks kecil, abu-abu, rata tengah,
  jarak tipis di bawah gambar.
- Keterangan ikut tersimpan di data artikel, tampil tanpa JavaScript di
  halaman publik.

## Non-goals

- Tidak mengubah alur upload gambar yang sudah ada.
- Tidak mewajibkan keterangan; foto tanpa keterangan tetap valid.
- Tidak mengubah artikel lama selain tampilan CSS.

## Anti-goals

- Caption disimpan sebagai atribut `data-caption` lalu dirender via JS.
- Caption sebagai paragraf terpisah yang mudah lepas dari gambarnya.
- Menambah library editor baru.

## Constraints

- Editor isi artikel memakai Quill 2 (`resources/js/rich-editor.js`).
- `body` artikel dirender mentah (`{!! $article->body !!}`).
- Stack: Laravel + Blade + Tailwind + Vite. Test pakai PHPUnit.

## Approaches

1. **Custom Quill block embed `<figure>` + kolom DB** (dipilih).
   Caption ikut HTML `body`, semantik, tetap tampil tanpa JS.
2. `data-caption` + render JS — rapuh saat re-edit/impor, ditolak.
3. Caption sebagai paragraf terpisah — mudah lepas dari gambar, ditolak.

## Design

### Data

- Migration baru: kolom `featured_image_caption` (string 500, nullable,
  setelah `featured_image`) pada tabel `articles`.
- `Article::$fillable` ditambah `featured_image_caption`.
- Validasi di `StoreArticleRequest`: `nullable|string|max:500`.

### Admin

- `admin/articles/form.blade.php`: input teks "Keterangan Gambar" di bawah
  upload Gambar Utama, placeholder meniru referensi
  (`… — Foto : Nama`), nilai `old()` / model.

### Publik

- `public/article.blade.php`: bungkus foto utama dalam `<figure>`; render
  `<figcaption>` hanya bila caption terisi.
- `app.css`: `.article-body figcaption` disesuaikan ke gaya referensi
  (0.8rem, `#64748b`, rata tengah, line-height 1.4); figure tanpa margin ganda.

### Editor

- Blot `imageCaption` (`<figure class="article-figure">`) berisi `<img>` dan
  `<figcaption>` opsional.
- Setelah upload berhasil, tampilkan dialog caption (boleh kosong; tombol
  "Tanpa keterangan" dan "Simpan").
- Klik dua kali gambar caption untuk mengubah keterangan.
- `static value()` mengembalikan `{src, caption}` agar konten bisa dimuat
  ulang saat edit.
- `editor.css`: pratinjau figure/figcaption di editor, termasuk mode gelap.

## Verification

- `php artisan test --filter=Article` (caption tersimpan & tampil,
  tanpa caption tidak ada `<figcaption>`).
- `npm run build` sukses.
- Cek manual: upload foto utama + isi caption, sisipkan gambar di editor
  dengan caption, lihat halaman artikel.
