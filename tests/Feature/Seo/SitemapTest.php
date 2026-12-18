<?php

use App\Services\Seo\SitemapService;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->withoutVite();
    config(['app.url' => 'https://workumi.app']);
});

it('serves the sitemap as XML', function () {
    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
});

it('lists every page in every locale', function () {
    $xml = simplexml_load_string(app(SitemapService::class)->generate());

    $locations = [];

    foreach ($xml->url as $url) {
        $locations[] = (string) $url->loc;
    }

    expect($locations)->toEqualCanonicalizing([
        'https://workumi.app/',
        'https://workumi.app/es',
        'https://workumi.app/fr',
        'https://workumi.app/de',
        'https://workumi.app/ro',
        'https://workumi.app/use-cases/agencies',
        'https://workumi.app/es/use-cases/agencies',
        'https://workumi.app/fr/use-cases/agencies',
        'https://workumi.app/de/use-cases/agencies',
        'https://workumi.app/ro/use-cases/agencies',
        'https://workumi.app/use-cases/consultancies',
        'https://workumi.app/es/use-cases/consultancies',
        'https://workumi.app/fr/use-cases/consultancies',
        'https://workumi.app/de/use-cases/consultancies',
        'https://workumi.app/ro/use-cases/consultancies',
        'https://workumi.app/use-cases/operations',
        'https://workumi.app/es/use-cases/operations',
        'https://workumi.app/fr/use-cases/operations',
        'https://workumi.app/de/use-cases/operations',
        'https://workumi.app/ro/use-cases/operations',
    ]);
});

it('advertises no URL that does not return 200', function () {
    foreach (app(SitemapService::class)->urls() as $url) {
        $path = (string) parse_url($url, PHP_URL_PATH);

        expect($this->get($path)->getStatusCode())
            ->toBe(200, "sitemap advertises {$url}, which does not return 200");
    }
});

it('gives every URL a reciprocal set of alternates plus x-default', function () {
    $xml = simplexml_load_string(app(SitemapService::class)->generate());

    foreach ($xml->url as $url) {
        $alternates = [];

        foreach ($url->children('xhtml', true)->link as $link) {
            $alternates[(string) $link->attributes()->hreflang] = (string) $link->attributes()->href;
        }

        expect(array_keys($alternates))->toEqualCanonicalizing(['en', 'es', 'fr', 'de', 'ro', 'x-default'])
            ->and($alternates)->toContain((string) $url->loc)
            ->and($alternates['x-default'])->toBe($alternates['en']);
    }
});

it('declares the sitemap and xhtml namespaces', function () {
    $sitemap = app(SitemapService::class)->generate();

    expect($sitemap)
        ->toContain('xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"')
        ->toContain('xmlns:xhtml="http://www.w3.org/1999/xhtml"');
});

it('caches the generated sitemap', function () {
    $this->get('/sitemap.xml')->assertOk();

    expect(Cache::has(app(SitemapService::class)->cacheKey()))->toBeTrue();
});

it('does not serve a sitemap built for a different site root', function () {
    $this->get('/sitemap.xml')->assertSee('https://workumi.app/', escape: false);

    // The cache key is fingerprinted with its inputs, so correcting APP_URL is
    // itself the invalidation rather than something to wait an hour for.
    config(['app.url' => 'https://dev.workumi.app']);

    $this->get('/sitemap.xml')
        ->assertSee('https://dev.workumi.app/', escape: false)
        ->assertDontSee('<loc>https://workumi.app/</loc>', escape: false);
});

it('refuses to advertise an empty sitemap', function () {
    // An empty <urlset> tells a crawler the site has no pages at all, so a
    // stale config cache must fail loudly instead of returning 200.
    config(['seo.pages' => []]);

    expect(fn () => app(SitemapService::class)->generate())
        ->toThrow(RuntimeException::class);
});

it('is listed in robots.txt', function () {
    config(['seo.robots.public_hosts' => ['workumi.app']]);

    $this->get('/robots.txt')->assertSee('Sitemap: https://workumi.app/sitemap.xml');
});
