<?php
declare(strict_types=1);

namespace Crier\Controller;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Crier\Feed\RssFeed;
use Crier\Feed\Sitemap;
use Crier\Model\Entity\Author;
use Crier\Model\Table\PostsTable;
use Crier\Routing\BlogUrl;
use Croute\Attribute\Nav;
use function Cake\I18n\__d;

/**
 * RSS feed and sitemap of the blog.
 */
#[Nav(hidden: true)]
class FeedController extends AppController
{
    protected PostsTable $Posts;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crier\Model\Table\PostsTable $posts */
        $posts = $this->fetchTable('Crier.Posts');
        $this->Posts = $posts;
    }

    /**
     * The newest posts as RSS 2.0.
     *
     * @return \Cake\Http\Response
     */
    public function rss(): Response
    {
        $title = Configure::read('Crier.blog.title');
        $feed = new RssFeed(
            is_string($title) && $title !== '' ? $title : __d('crier', 'Blog'),
            (string)BlogUrl::index(true),
            (string)BlogUrl::feed(true),
            (string)Configure::read('Crier.blog.description'),
            str_replace('_', '-', I18n::getLocale()),
        );
        $fullText = (bool)Configure::read('Crier.blog.feed.fullText', true);
        $posts = $this->Posts->find('listed')->limit((int)Configure::read('Crier.blog.feed.limit', 20))->all();
        foreach ($posts as $post) {
            if ($post->published === null) {
                continue;
            }
            $feed->add([
                'title' => $post->title,
                'link' => (string)BlogUrl::post($post, true),
                'published' => $post->published,
                'description' => $post->teaser !== null && $post->teaser !== ''
                    ? $post->teaser
                    : mb_strimwidth(trim((string)$post->body_text), 0, 300, '…'),
                'content' => $fullText ? $post->body_html : null,
                'author' => $post->author?->name,
                'categories' => array_values(array_filter([
                    $post->category?->name,
                    ...array_map(fn($tag) => $tag->name, $post->tags),
                ])),
            ]);
        }

        return $this->xml($feed->toXml(), 'application/rss+xml');
    }

    /**
     * The blog's pages for search engines: overview, posts, categories,
     * tags and authors with posts.
     *
     * @return \Cake\Http\Response
     */
    public function sitemap(): Response
    {
        $sitemap = new Sitemap();
        $latest = $this->Posts->find('published')->orderBy(['Posts.modified' => 'DESC'])->first();
        $sitemap->add((string)BlogUrl::index(true), $latest?->modified);
        $posts = $this->Posts->find('published')
            ->select(['id', 'slug', 'modified'])
            ->orderBy(['Posts.published' => 'DESC']);
        foreach ($posts as $post) {
            $sitemap->add((string)BlogUrl::post($post, true), $post->modified);
        }
        foreach ($this->Posts->Categories->visibleTree() as ['category' => $category]) {
            $sitemap->add((string)BlogUrl::category($category, true));
        }
        foreach ($this->Posts->Tags->popular(1000) as ['tag' => $tag]) {
            $sitemap->add((string)BlogUrl::tag($tag, true));
        }
        $authors = $this->Posts->Authors->find()
            ->innerJoinWith('Posts', fn($posts) => $posts->find('published'))
            ->distinct(['Authors.id'])
            ->all();
        foreach ($authors as $author) {
            if ($author instanceof Author) {
                $sitemap->add((string)BlogUrl::author($author, true));
            }
        }

        return $this->xml($sitemap->toXml(), 'application/xml');
    }

    /**
     * @param string $xml Body
     * @param string $type Content type
     * @return \Cake\Http\Response
     */
    protected function xml(string $xml, string $type): Response
    {
        return $this->response
            ->withType($type)
            ->withCharset('UTF-8')
            ->withStringBody($xml);
    }
}
