<?php

namespace Tests\Feature;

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

    public function test_figure_di_body_tetap_tampil(): void
    {
        $article = Article::factory()->create([
            'body' => '<figure class="article-figure ql-image-caption"><img src="/storage/articles/a.jpg" alt=""><figcaption>Foto kegiatan — Foto : Eki</figcaption></figure><p>Isi.</p>',
        ]);

        $this->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('<figcaption>Foto kegiatan — Foto : Eki</figcaption>', false);
    }

    public function test_keterangan_foto_utama_punya_warna_mode_gelap(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/\.dark \.article-figure figcaption\s*{[^}]*color:/',
            $css,
            'Caption foto utama harus punya warna khusus mode gelap.',
        );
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
