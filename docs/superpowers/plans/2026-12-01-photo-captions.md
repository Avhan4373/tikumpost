# Keterangan Foto Artikel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Foto utama dan foto di isi artikel bisa diberi keterangan yang tampil seperti referensi (teks kecil, abu-abu, rata tengah).

**Architecture:** Keterangan gambar utama disimpan di kolom baru `articles.featured_image_caption` dan dirender sebagai `<figcaption>` di view publik. Keterangan gambar di isi artikel disimpan sebagai HTML `<figure>` di kolom `body` lewat custom Quill blot, sehingga tetap tampil tanpa JavaScript. Gaya visual disamakan lewat `app.css` (publik) dan `editor.css` (pratinjau editor).

**Tech Stack:** Laravel 12, Blade, Tailwind CSS v4, Alpine-free vanilla JS, Quill 2, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-photo-captions-design.md`

## Global Constraints

- Keterangan bersifat opsional; foto tanpa keterangan tidak boleh memunculkan `<figcaption>` kosong.
- Panjang maksimum `featured_image_caption`: 500 karakter.
- Tidak menambah dependency baru (tidak ada library editor/modal tambahan).
- Semua teks UI berbahasa Indonesia, mengikuti gaya form admin yang sudah ada.
- Tidak mengubah alur upload gambar yang sudah ada (`storeImage`, route `admin.media.store`).
- Ikuti pola Tailwind dan struktur Blade yang sudah dipakai; jangan refactor file di luar daftar.
- Gaya keterangan mengikuti referensi: `font-size` ±0.8rem, warna `#64748b`, rata tengah, `line-height` 1.4.

## Review Focus

1. Keterangan berisi karakter HTML (`<script>alert(1)</script>`, `&`, kutip) — harus tampil sebagai teks biasa, tidak dieksekusi. (Task 1)
2. Keterangan lebih dari 500 karakter — ditolak validasi dengan pesan jelas, artikel tidak tersimpan. (Task 1)
3. Keterangan berisi spasi saja — tidak boleh menghasilkan `<figcaption>` kosong. (Task 1)
4. Keterangan diisi tetapi gambar utama tidak ada — tidak boleh ada `<figure>`/caption tanpa gambar. (Task 1)
5. `body` berisi `<figure><figcaption>` dari editor — harus tetap tampil utuh di halaman publik. (Task 2)

---

### Task 1: Keterangan gambar utama

**Files:**
- Create: `database/migrations/2026_12_01_000001_add_featured_image_caption_to_articles_table.php`
- Modify: `app/Models/Article.php` (array `$fillable`)
- Modify: `app/Http/Requests/StoreArticleRequest.php` (array `rules()`)
- Modify: `resources/views/admin/articles/form.blade.php` (blok "Gambar Utama")
- Modify: `resources/views/public/article.blade.php` (blok `@if ($article->featured_image)`)
- Modify: `resources/css/app.css` (aturan `.article-body figcaption`)
- Test: `tests/Feature/ArticleCaptionTest.php`

**Interfaces:**
- Produces: atribut model `Article::$featured_image_caption` bertipe `?string`; field form `featured_image_caption`; markup publik `<figure class="article-figure"><img …><figcaption>…</figcaption></figure>`.

- [ ] **Step 1: Tulis test yang gagal**

Buat `tests/Feature/ArticleCaptionTest.php` (pola `RefreshDatabase` seperti `tests/Feature/ArticleTest.php`):

```php
<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleCaptionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin]);
    }

    public function test_keterangan_gambar_utama_tersimpan(): void
    {
        $this->actingAs($this->admin())->post(route('admin.articles.store'), [
            'title' => 'Artikel Berfoto',
            'body' => '<p>Isi</p>',
            'status' => 'published',
            'featured_image_caption' => 'Suasana rapat — Foto : Eki',
        ])->assertRedirect(route('admin.articles.index'))->assertSessionHasNoErrors();

        $this->assertSame(
            'Suasana rapat — Foto : Eki',
            Article::where('title', 'Artikel Berfoto')->firstOrFail()->featured_image_caption,
        );
    }

    public function test_keterangan_tampil_sebagai_figcaption(): void
    {
        $article = Article::factory()->create([
            'featured_image' => 'articles/foto.jpg',
            'featured_image_caption' => 'Suasana rapat — Foto : Eki',
        ]);

        $this->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('<figure class="article-figure mt-6"', false)
            ->assertSee('<figcaption>Suasana rapat — Foto : Eki</figcaption>', false);
    }

    public function test_keterangan_di_escape(): void
    {
        $article = Article::factory()->create([
            'featured_image' => 'articles/foto.jpg',
            'featured_image_caption' => '<script>alert(1)</script>',
        ]);

        $this->get(route('articles.show', $article))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_keterangan_kosong_tidak_menghasilkan_figcaption(): void
    {
        $article = Article::factory()->create([
            'featured_image' => 'articles/foto.jpg',
            'featured_image_caption' => '   ',
        ]);

        $this->get(route('articles.show', $article))
            ->assertOk()
            ->assertDontSee('<figcaption>', false);
    }

    public function test_keterangan_tanpa_gambar_tidak_dirender(): void
    {
        $article = Article::factory()->create([
            'featured_image' => null,
            'featured_image_caption' => 'Keterangan tanpa foto',
        ]);

        $this->get(route('articles.show', $article))
            ->assertOk()
            ->assertDontSee('Keterangan tanpa foto');
    }

    public function test_keterangan_lebih_dari_500_karakter_ditolak(): void
    {
        $this->actingAs($this->admin())->post(route('admin.articles.store'), [
            'title' => 'Artikel Panjang',
            'body' => '<p>Isi</p>',
            'status' => 'draft',
            'featured_image_caption' => str_repeat('a', 501),
        ])->assertSessionHasErrors('featured_image_caption');

        $this->assertDatabaseMissing('articles', ['title' => 'Artikel Panjang']);
    }

    public function test_edit_mempertahankan_keterangan(): void
    {
        $article = Article::factory()->create(['featured_image_caption' => 'Keterangan lama']);

        $this->actingAs($this->admin())->put(route('admin.articles.update', $article), [
            'title' => $article->title,
            'body' => '<p>Isi baru</p>',
            'status' => 'draft',
            'featured_image_caption' => 'Keterangan lama',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Keterangan lama', $article->refresh()->featured_image_caption);
    }
}
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --filter=ArticleCaptionTest`
Expected: FAIL — kolom `featured_image_caption` tidak dikenal / `figcaption` tidak ditemukan.

- [ ] **Step 3: Tambah kolom dan validasi**

Migration (isi `up()`): `$table->string('featured_image_caption', 500)->nullable()->after('featured_image');` dan `down()`: `$table->dropColumn('featured_image_caption');`.

Tambahkan `'featured_image_caption'` ke `$fillable` di `app/Models/Article.php`.

Tambahkan aturan di `StoreArticleRequest::rules()`:
`'featured_image_caption' => ['nullable', 'string', 'max:500'],`
dan pesan:
`'featured_image_caption.max' => 'Keterangan gambar maksimal 500 karakter.',`

- [ ] **Step 4: Tampilkan di form admin**

Di `resources/views/admin/articles/form.blade.php`, setelah input file Gambar Utama dan preview, tambahkan:

```blade
<label class="mb-1 mt-3 block text-xs font-medium text-slate-600">Keterangan Gambar</label>
<input type="text" name="featured_image_caption" maxlength="500"
    value="{{ old('featured_image_caption', $article->featured_image_caption) }}"
    placeholder="Contoh: Suasana rapat di Aula Sekretariat, Senin (30/11/2026) — Foto : Nama"
    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-red-500 focus:outline-none">
<p class="mt-1 text-xs text-slate-400">Opsional. Tampil kecil di bawah foto utama.</p>
```

- [ ] **Step 5: Render di halaman publik**

Ganti blok `@if ($article->featured_image)` di `resources/views/public/article.blade.php`:

```blade
@if ($article->featured_image)
    <figure class="article-figure mt-6" data-protected-content>
        <x-img :path="$article->featured_image" :alt="$article->title"
            sizes="(min-width: 1024px) 768px, 100vw" loading="eager" fetchpriority="high"
            class="w-full rounded-2xl object-cover shadow-sm" draggable="false" />
        @if (filled($article->featured_image_caption))
            <figcaption>{{ $article->featured_image_caption }}</figcaption>
        @endif
    </figure>
@endif
```

- [ ] **Step 6: Samakan gaya keterangan**

Di `resources/css/app.css`, ganti aturan `.article-body figcaption` menjadi gaya referensi dan tambahkan aturan figure:

```css
.article-body figure {
    margin: 1.75rem 0;
}

.article-body figcaption {
    margin-top: 0.5rem;
    text-align: center;
    font-size: 0.8rem;
    line-height: 1.4;
    color: #64748b;
}
```

Tambahkan juga aturan untuk figure di luar `.article-body` (foto utama):

```css
.article-figure figcaption {
    margin-top: 0.5rem;
    text-align: center;
    font-size: 0.8rem;
    line-height: 1.4;
    color: #64748b;
}
```

- [ ] **Step 7: Jalankan test, pastikan lulus**

Run: `php artisan test --filter=ArticleCaptionTest`
Expected: PASS (7 test).

- [ ] **Step 8: Commit**

```bash
git add database/migrations app/Models/Article.php app/Http/Requests/StoreArticleRequest.php resources/views/admin/articles/form.blade.php resources/views/public/article.blade.php resources/css/app.css tests/Feature/ArticleCaptionTest.php
git commit -m "feat: keterangan gambar utama artikel"
```

---

### Task 2: Keterangan gambar di editor isi artikel

**Files:**
- Modify: `resources/js/rich-editor.js`
- Modify: `resources/css/editor.css`
- Test: `tests/Feature/ArticleCaptionTest.php` (tambahan test render body)

**Interfaces:**
- Consumes: `pickImage()` dan fungsi bantu `escapeHtml` di `resources/js/rich-editor.js`.
- Produces: custom blot Quill bernama `imageCaption` dengan nilai `{ src: string, caption: string }`; markup tersimpan `<figure class="article-figure ql-image-caption"><img src="…"><figcaption>…</figcaption></figure>`.

- [ ] **Step 1: Tulis test render body yang gagal**

Tambahkan ke `tests/Feature/ArticleCaptionTest.php`:

```php
public function test_figure_di_body_tetap_tampil(): void
{
    $article = Article::factory()->create([
        'body' => '<figure class="article-figure ql-image-caption"><img src="/storage/articles/a.jpg" alt=""><figcaption>Foto kegiatan — Foto : Eki</figcaption></figure><p>Isi.</p>',
    ]);

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSee('<figcaption>Foto kegiatan — Foto : Eki</figcaption>', false);
}
```

- [ ] **Step 2: Jalankan test**

Run: `php artisan test --filter=test_figure_di_body_tetap_tampil`
Expected: PASS (body sudah dirender mentah; test ini mengunci perilaku agar tidak di-escape di masa depan).

- [ ] **Step 3: Tambah blot `imageCaption`**

Di `resources/js/rich-editor.js`, setelah baris `import` dan sebelum `const MAX_IMAGE_BYTES`, tambahkan:

```js
// Blot gambar + keterangan. Disimpan sebagai <figure> agar keterangan tetap
// tampil di halaman publik tanpa JavaScript dan tidak lepas dari gambarnya.
const BlockEmbed = Quill.import('blots/block/embed');

class ImageCaptionBlot extends BlockEmbed {
    static blotName = 'imageCaption';
    static tagName = 'figure';
    static className = 'ql-image-caption';

    static create({ src, caption }) {
        const node = super.create();
        node.classList.add('article-figure');

        const img = document.createElement('img');
        img.setAttribute('src', src);
        node.appendChild(img);

        const text = (caption ?? '').trim();
        if (text !== '') {
            const figcaption = document.createElement('figcaption');
            figcaption.textContent = text;
            node.appendChild(figcaption);
        }

        return node;
    }

    static value(node) {
        return {
            src: node.querySelector('img')?.getAttribute('src') ?? '',
            caption: node.querySelector('figcaption')?.textContent ?? '',
        };
    }
}

Quill.register(ImageCaptionBlot, true);
```

- [ ] **Step 4: Tambah dialog keterangan**

Tambahkan helper berikut di file yang sama (di dekat `pickImage`). Dialog memakai `textContent`, jadi karakter HTML tidak dieksekusi; `Simpan` dengan isian kosong berarti tanpa keterangan, `Batal` membatalkan penyisipan.

```js
const requestCaption = (initial = '') => new Promise((resolve) => {
    const overlay = document.createElement('div');
    overlay.className = 'rich-editor-caption-overlay';

    const box = document.createElement('div');
    box.className = 'rich-editor-caption-box';

    const label = document.createElement('label');
    label.textContent = 'Keterangan gambar (opsional)';

    const input = document.createElement('textarea');
    input.rows = 3;
    input.value = initial;
    input.maxLength = 500;
    input.placeholder = 'Contoh: Suasana rapat — Foto : Nama';

    const actions = document.createElement('div');
    actions.className = 'rich-editor-caption-actions';

    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = 'Batal';

    const save = document.createElement('button');
    save.type = 'button';
    save.textContent = 'Simpan';

    const close = (value) => {
        overlay.remove();
        resolve(value);
    };

    cancel.addEventListener('click', () => close(null));
    save.addEventListener('click', () => close(input.value.trim()));
    overlay.addEventListener('click', (event) => {
        if (event.target === overlay) {
            close(null);
        }
    });

    actions.append(cancel, save);
    box.append(label, input, actions);
    overlay.appendChild(box);
    document.body.appendChild(overlay);
    input.focus();
});
```

Tambahkan gaya overlay/box/button di `resources/css/editor.css` (termasuk varian `.dark`): overlay `position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center; background: rgb(15 23 42 / 0.55);`, box putih rounded, tombol Simpan merah (`#dc2626`).

- [ ] **Step 5: Pakai dialog saat upload gambar**

Di `pickImage()`, ganti baris:

```js
const range = quill.getSelection(true) ?? { index: quill.getLength(), length: 0 };
quill.insertEmbed(range.index, 'image', data.url, 'user');
quill.setSelection(range.index + 1, 0, 'user');
```

menjadi:

```js
const caption = await requestCaption('');
if (caption === null) {
    return;
}

const range = quill.getSelection(true) ?? { index: quill.getLength(), length: 0 };
quill.insertEmbed(range.index, 'imageCaption', { src: data.url, caption }, 'user');
quill.setSelection(range.index + 1, 0, 'user');
```

- [ ] **Step 6: Izinkan ubah keterangan lewat klik dua kali**

Di `setupEditor()`, setelah Quill diinisialisasi (`const quill = new Quill(...)` dan listener `text-change`), tambahkan:

```js
quill.root.addEventListener('dblclick', async (event) => {
    const figure = event.target.closest('figure.ql-image-caption');
    if (!figure) {
        return;
    }

    const blot = quill.scroll.find(figure);
    if (!blot) {
        return;
    }

    const current = ImageCaptionBlot.value(figure);
    const caption = await requestCaption(current.caption);
    if (caption === null) {
        return;
    }

    const index = quill.getIndex(blot);
    quill.deleteText(index, 1, 'user');
    quill.insertEmbed(index, 'imageCaption', { src: current.src, caption }, 'user');
    quill.setSelection(index + 1, 0, 'user');
});
```

- [ ] **Step 7: Gaya pratinjau di editor**

Tambahkan di `resources/css/editor.css`:

```css
.rich-editor .ql-editor figure.ql-image-caption {
    margin: 1.25rem 0;
}

.rich-editor .ql-editor figure.ql-image-caption img {
    width: 100%;
}

.rich-editor .ql-editor figure.ql-image-caption figcaption {
    margin-top: 0.5rem;
    text-align: center;
    font-size: 0.8rem;
    line-height: 1.4;
    color: #64748b;
}

.dark .rich-editor .ql-editor figure.ql-image-caption figcaption {
    color: #94a3b8;
}
```

- [ ] **Step 8: Build dan jalankan seluruh test artikel**

Run: `npm run build && php artisan test --filter=Article`
Expected: build sukses tanpa error; semua test artikel PASS.

- [ ] **Step 9: Commit**

```bash
git add resources/js/rich-editor.js resources/css/editor.css tests/Feature/ArticleCaptionTest.php
git commit -m "feat: keterangan gambar di editor artikel"
```

---

### Task 3: Verifikasi menyeluruh

**Files:** tidak ada file baru.

- [ ] **Step 1: Jalankan seluruh test**

Run: `php artisan test`
Expected: semua PASS.

- [ ] **Step 2: Build aset produksi**

Run: `npm run build`
Expected: sukses, tidak ada error Quill/blot.

- [ ] **Step 3: Cek manual di browser**

Jalankan server lokal, lalu:
1. Buat artikel, unggah gambar utama, isi keterangan, simpan, buka halaman artikel — keterangan tampil di bawah foto utama.
2. Di editor, unggah gambar isi, isi keterangan di dialog, simpan — banner gambar dan keterangan tampil di pratinjau.
3. Simpan artikel, buka halaman publik — keterangan gambar isi tampil.
4. Edit artikel yang sama — gambar + keterangan termuat kembali; klik dua kali gambar, ubah keterangan, simpan.
5. Unggah gambar tanpa keterangan — tidak ada baris kosong/`<figcaption>` kosong.
6. Cek mode gelap editor dan halaman publik.

- [ ] **Step 4: Laporkan hasil**

Tulis ringkasan: file yang berubah, perintah verifikasi yang dijalankan beserta hasilnya, dan catatan bila ada yang belum terverifikasi.
