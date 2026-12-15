<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\I18n\I18n;

/**
 * The public blog (Crier\Controller\BlogController).
 */
class BlogControllerTest extends BlogTestCase
{
    /**
     * Under a base path (app in a subfolder) every address gets it once:
     * links, the cover image and images and buttons in the blocks.
     *
     * @return void
     */
    public function testUnderBasePath(): void
    {
        $this->makePost([
            'title' => 'Bilder', 'status' => 'published', 'published' => '2026-12-02 08:00:00',
            'category_id' => $this->ids['News'], 'author_id' => $this->ids['Max'], 'tag_string' => 'PHP',
            'blocks' => [
                ['type' => 'image', 'data' => ['url' => '/img/a.png', 'alt' => 'A']],
                ['type' => 'button', 'data' => ['label' => 'Los', 'url' => '/pages/start']],
            ],
        ]);
        Configure::write('App.base', '/sub');

        $this->get('/blog/bilder');

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertStringNotContainsString('/sub/sub/', $body);
        $this->assertResponseContains('<a href="/sub/blog/category/news">News</a>');
        $this->assertResponseContains('<a href="/sub/blog/tag/php" rel="tag">#PHP</a>');
        $this->assertResponseContains('<img src="/sub/img/a.png" alt="A"');
        $this->assertResponseContains('href="/sub/pages/start"');
        $this->assertResponseContains('<link href="http://localhost/sub/blog/feed"');

        $this->get('/blog');
        $this->assertResponseOk();
        $this->assertStringNotContainsString('/sub/sub/', (string)$this->_response->getBody());
        $this->assertResponseContains('<a href="/sub/blog/bilder">Bilder</a>');
        $this->assertResponseContains('<img src="/sub/img/erster.jpg" alt="" loading="lazy">');
    }

    /**
     * Titles of the posts listed on the page.
     *
     * @return list<string>
     */
    protected function listed(): array
    {
        preg_match_all('/<h2 class="crier-teaser-title"><a href="[^"]*">([^<]+)<\/a>/', (string)$this->_response->getBody(), $m);

        return $m[1];
    }

    public function testOverview(): void
    {
        $this->get('/blog');

        $this->assertResponseOk();
        $this->assertSame(['Verborgen', 'Zweiter', 'Erster'], $this->listed(), 'newest first, without draft and future');
        $this->assertResponseContains('<title>Blog</title>');
        $this->assertResponseContains('href="/blog/erster"');
        $this->assertResponseContains('<link href="http://localhost/blog/feed" title="Blog" type="application/rss+xml" rel="alternate">');
        $this->assertResponseContains('<link rel="stylesheet" href="/crier/css/crier.css">');
        $this->assertResponseContains('Der erste Beitrag.');
        $this->assertResponseContains('Ohne Anriss, aber mit Text.', 'text when there is no teaser');
        $this->assertResponseContains('<time datetime="2026-11-03T10:00:00+00:00">November 3, 2026</time>');
        $this->assertResponseContains('by <a href="/blog/author/erika">Erika</a>');
        $this->assertResponseContains('in <a href="/blog/category/releases">Releases</a>');
        $this->assertResponseNotContains('Entwurf');
        $this->assertResponseNotContains('Zukunft');
        $this->assertResponseNotContains('Inside', 'a category below a hidden one is not shown');
    }

    public function testSidebar(): void
    {
        $this->get('/blog');

        $this->assertResponseContains('class="crier-sidebar"');
        $this->assertResponseContains('<li class="crier-depth-1"><a href="/blog/category/releases">Releases</a></li>');
        $this->assertResponseContains('href="/blog/category/events"');
        $this->assertResponseNotContains('/blog/category/hidden"');
        $this->assertResponseNotContains('/blog/category/inside"', 'below a hidden category');
        $this->assertResponseContains('<a href="/blog/archive/2026/12">December</a> <span class="crier-count">(2)</span>');
        $this->assertResponseContains('<a href="/blog/archive/2026">2026</a>');
        // Tags as a cloud by default, as a list with `blog.sidebarTags`.
        $this->assertResponseContains('<a href="/blog/tag/php" rel="tag" title="2 posts">#PHP</a>');
        $this->assertResponseContains('class="crier-tag-cloud crier-tag-cloud-cloud"');
        $this->assertResponseNotContains('#Geheim', 'tag of a draft only');

        Configure::write('Crier.blog.sidebarTags', 'list');
        $this->get('/blog');
        $this->assertResponseRegExp('#<a href="/blog/tag/php" rel="tag">\#PHP</a>\s*<span class="crier-count">2</span>#');

        Configure::write('Crier.blog.sidebar', false);
        $this->get('/blog');
        $this->assertResponseNotContains('crier-sidebar');
    }

    public function testPagination(): void
    {
        Configure::write('Crier.blog.limit', 2);

        $this->get('/blog');
        $this->assertSame(['Verborgen', 'Zweiter'], $this->listed());
        $this->assertResponseContains('href="/blog?page=2"');
        $this->assertResponseContains('Page 1 of 2');

        $this->get('/blog?page=2');
        $this->assertSame(['Erster'], $this->listed());
        $this->assertResponseContains('<meta name="robots" content="noindex, follow">');
        $this->assertResponseContains('<a class="crier-newer" rel="prev" href="/blog">');

        $this->get('/blog?page=9');
        $this->assertResponseCode(404);

        $this->get('/blog?sort=title&direction=asc');
        $this->assertSame(['Verborgen', 'Zweiter'], $this->listed(), 'visitors cannot change the order');
    }

    public function testPost(): void
    {
        $this->get('/blog/erster');

        $this->assertResponseOk();
        $this->assertResponseContains('<title>Erster – Blog</title>');
        $this->assertResponseContains('<h1 class="crier-post-title">Erster</h1>');
        $this->assertResponseContains('<p>Inhalt <b>eins</b> &amp; mehr</p>');
        $this->assertResponseContains('<p class="crier-lead">Der erste Beitrag.</p>');
        $this->assertResponseContains('<img src="/img/erster.jpg" alt="">');
        $this->assertResponseContains('<a href="/blog/tag/blog" rel="tag">#Blog</a>');
        $this->assertResponseContains('<p class="crier-author-bio">Schreibt.</p>');
        $this->assertResponseContains('<a class="crier-newer" rel="next" href="/blog/zweiter">');
        $this->assertResponseNotContains('crier-older', 'the oldest post');
        $this->assertResponseNotContains('crier-sidebar');
    }

    public function testSeo(): void
    {
        $this->get('/blog/erster');

        $this->assertResponseContains('<meta name="description" content="Der erste Beitrag.">');
        $this->assertResponseContains('<link href="http://localhost/blog/erster" rel="canonical">');
        $this->assertResponseContains('<meta property="og:title" content="Erster">');
        $this->assertResponseContains('<meta property="og:image" content="http://localhost/img/erster.jpg">');
        $this->assertResponseContains('<meta property="article:published_time" content="2026-11-03T10:00:00+00:00">');
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/', (string)$this->_response->getBody(), $m);
        $data = json_decode($m[1], true);
        $this->assertSame('BlogPosting', $data['@type']);
        $this->assertSame('Erster', $data['headline']);
        $this->assertSame(['@type' => 'Person', 'name' => 'Erika'], $data['author']);

        $this->get('/blog/zweiter');
        $this->assertResponseContains('<meta name="description" content="Ohne Anriss, aber mit Text.">');
    }

    public function testJsonLdCannotCloseTheScript(): void
    {
        $this->makePost(['title' => '</script><script>alert(1)</script>', 'slug' => 'boese', 'status' => 'published']);

        $this->get('/blog/boese');

        $this->assertResponseOk();
        $this->assertResponseNotContains('<script>alert(1)');
        $this->assertResponseContains('</script>');
    }

    public function testHiddenPostsAreNotFound(): void
    {
        foreach (['entwurf', 'zukunft', 'gibt-es-nicht'] as $slug) {
            $this->get('/blog/' . $slug);
            $this->assertResponseCode(404, $slug);
        }
    }

    public function testCategoryWithSubcategories(): void
    {
        $this->get('/blog/category/news');

        $this->assertResponseOk();
        $this->assertSame(['Zweiter', 'Erster'], $this->listed());
        $this->assertResponseContains('<title>News – Blog</title>');
        $this->assertResponseContains('<p class="crier-list-description">Neues aus dem Projekt.</p>');
        $this->assertResponseContains('<ul class="crier-subcategories">');
        $this->assertResponseContains('<a href="/blog/category/news" aria-current="page">News</a>');

        $this->get('/blog/category/releases');
        $this->assertSame(['Erster'], $this->listed());
    }

    public function testHiddenCategoriesAreNotFound(): void
    {
        $this->get('/blog/category/hidden');
        $this->assertResponseCode(404);

        $this->get('/blog/category/inside');
        $this->assertResponseCode(404, 'below a hidden category');
    }

    public function testTagAuthorArchive(): void
    {
        $this->get('/blog/tag/php');
        $this->assertSame(['Zweiter', 'Erster'], $this->listed());
        $this->assertResponseContains('Tag: PHP');

        $this->get('/blog/tag/geheim');
        $this->assertResponseOk();
        $this->assertSame([], $this->listed());
        $this->assertResponseContains('There are no posts here yet.');

        $this->get('/blog/author/erika');
        $this->assertSame(['Erster'], $this->listed());
        $this->assertResponseContains('<p class="crier-list-description">Schreibt.</p>');

        $this->get('/blog/archive/2026');
        $this->assertSame(['Verborgen', 'Zweiter', 'Erster'], $this->listed());
        $this->assertResponseContains('Archive 2026');

        $this->get('/blog/archive/2026/11');
        $this->assertSame(['Erster'], $this->listed());
        $this->assertResponseContains('Archive November 2026');

        foreach (['/blog/tag/nix', '/blog/author/nix', '/blog/archive/2026/13', '/blog/category/nix'] as $url) {
            $this->get($url);
            $this->assertResponseCode(404, $url);
        }
    }

    public function testGerman(): void
    {
        I18n::setLocale('de_DE');
        try {
            $this->get('/blog/archive/2026/11');

            $this->assertResponseContains('Archiv November 2026');
            $this->assertResponseContains('<time datetime="2026-11-03T10:00:00+00:00">3. November 2026</time>');
            $this->assertResponseContains('von <a href="/blog/author/erika">Erika</a>');
        } finally {
            I18n::setLocale('en_US');
        }
    }

    public function testOwnPathAndNoRoutes(): void
    {
        Configure::write('Crier.blog.path', '/news');
        Configure::write('Crier.blog.title', 'Neuigkeiten');

        $this->get('/news/erster');
        $this->assertResponseOk();
        $this->assertResponseContains('<a href="/news">Neuigkeiten</a>');

        Configure::write('Crier.blog.path', false);
        $this->get('/news');
        $this->assertResponseCode(404);
    }

    public function testAdminLinksToVisiblePosts(): void
    {
        $this->get('/admin/blog/posts');

        $this->assertResponseContains('<a href="/blog/erster" class="btn btn-sm btn-outline-secondary" target="_blank">View</a>');
        $this->assertResponseNotContains('href="/blog/entwurf"');

        $this->get('/admin/blog/posts/edit/' . $this->ids['Erster']);
        $this->assertResponseContains('View on the blog');
    }
}
