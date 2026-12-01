<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Category;
use App\Models\Infographic;
use App\Models\Tag;
use App\Support\SiteSettings;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $headline = Article::published()->with(['author', 'category'])
            ->orderByDesc('is_headline')->orderByDesc('published_at')->take(5)->get();

        // "Berita Terbaru" menampilkan artikel di luar yang sudah dipakai hero.
        // Saat jumlah artikel published belum melebihi isi hero, section ini
        // akan kosong; pakai artikel terbaru sebagai isi agar tetap terisi.
        $latest = Article::published()->with(['author', 'category'])
            ->whereNotIn('id', $headline->pluck('id'))
            ->orderByDesc('published_at')->take(6)->get();

        if ($latest->isEmpty()) {
            $latest = $headline->take(6);
        }

        $popular = Article::published()->with('category')
            ->orderByDesc('views')->take(5)->get();

        $categories = Category::ordered()->withCount(['articles' => fn ($q) => $q->published()])->get();
        $tags = Tag::withCount('articles')->orderByDesc('articles_count')->take(12)->get();

        $infographics = Infographic::published()->ordered()->take(4)->get();

        $ticker = Article::published()->orderByDesc('published_at')->take(5)->get();

        $sections = Category::ordered()
            ->with(['articles' => fn ($q) => $q->published()->with('category')
                ->latest('published_at')->take(4)])
            ->get()
            ->filter(fn ($c) => $c->articles->isNotEmpty())
            ->take(2);

        return view(SiteSettings::layout() === 'klasik' ? 'public.home-klasik' : 'public.home', compact('headline', 'latest', 'popular', 'categories', 'tags', 'infographics', 'ticker', 'sections'));
    }
}
