<?php
declare(strict_types=1);

require __DIR__ . '/encyclopedia.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && (
    in_array($path, ['/style.css', '/app.js', '/contact.html', '/favicon.gif', '/favicon.png'], true)
    || preg_match('~^/images/hero/[a-z-]+\.webp$~D', $path)
)) {
    return false;
}

if ($path === '/species-suggestions') {
    [$query, $group] = searchCriteria($_GET);
    $search = searchSpecies($query, $group, 1, 12, true);
    header('Content-Type: application/json; charset=utf-8');
    if ($search === null) {
        http_response_code(503);
        echo '[]';
        return;
    }
    $entries = $search['entries'];
    if ($query !== '') {
        $matchOrder = static fn (array $entry): int => match (true) {
            stripos($entry['name'], $query) === 0 => 0,
            stripos($entry['scientific'], $query) === 0 => 1,
            default => 2,
        };
        usort($entries, static fn (array $a, array $b): int => $matchOrder($a) <=> $matchOrder($b));
    }
    $suggestions = array_map(static fn (array $entry): array => [
        'url' => speciesUrl($entry),
        'title' => $entry['name'],
        'scientific' => $entry['scientific'],
        'photo' => $entry['photo']['thumb'] ?? null,
        'credit' => $entry['photo']['credit'] ?? null,
    ], array_slice($entries, 0, 6));
    header('Cache-Control: private, max-age=60');
    echo json_encode($suggestions, JSON_INVALID_UTF8_SUBSTITUTE);
    return;
}

if (preg_match('~^/species-photo/([1-9][0-9]{0,8})$~D', $path, $match)) {
    $id = (int) $match[1];
    $taxon = getTaxon($id)[0] ?? null;
    $entry = ($taxon['rank'] ?? null) === 'species' ? speciesEntry($taxon) : null;
    $photo = $entry ? (speciesPhotos($entry, $taxon, 1)[0] ?? null) : null;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, max-age=' . ($photo ? '1800' : '60'));
    echo json_encode($photo, JSON_INVALID_UTF8_SUBSTITUTE);
    return;
}

if ($path === '/index.html') {
    header('Location: /', true, 301);
    return;
}

$isHome = $path === '/' || $path === '/index.php';
$entry = null;
$photos = [];
$wiki = null;
$intro = [];
$sections = [];
$conservation = null;
$errorTitle = 'Page not found';
$errorText = 'This page may have moved. You can find species in the library.';

if ($isHome) {
    $heroPhotos = [
        ['src' => '/images/hero/tree-frog.webp', 'label' => 'Red-eyed tree frog', 'credit' => 'https://unsplash.com/photos/a-red-eyed-tree-frog-sitting-on-a-leaf-qYa0HX0wbtg'],
        ['src' => '/images/hero/fox.webp', 'label' => 'Fox in woodland', 'credit' => 'https://unsplash.com/photos/brown-fox-in-green-leaves-moTZ7fmlSIw'],
        ['src' => '/images/hero/sea-turtle.webp', 'label' => 'Sea turtle', 'credit' => 'https://unsplash.com/photos/tortoise-of-water-N8xh55lGXqI'],
        ['src' => '/images/hero/forest-ferns.webp', 'label' => 'Forest ferns', 'credit' => 'https://unsplash.com/photos/a-lush-green-forest-filled-with-lots-of-trees-JKneiL6qGKU'],
        ['src' => '/images/hero/monarch.webp', 'label' => 'Monarch butterfly', 'credit' => 'https://unsplash.com/photos/a-close-up-of-a-butterfly-on-a-flower-LeFJCmwdadE'],
        ['src' => '/images/hero/fly-agaric.webp', 'label' => 'Fly agaric', 'credit' => 'https://unsplash.com/photos/amanita-muscaria-mushroom-on-a-forest-floor-Q2qKVSGy5Lk'],
        ['src' => '/images/hero/wildflowers.webp', 'label' => 'Lupine meadow', 'credit' => 'https://unsplash.com/photos/purple-lupine-flowers-in-a-mountain-meadow-at-sunset-7N6kp1u41hw'],
        ['src' => '/images/hero/ducks.webp', 'label' => 'Ducks on a lake', 'credit' => 'https://unsplash.com/photos/a-couple-of-ducks-floating-on-top-of-a-lake-KQfDxuXVPgI'],
        ['src' => '/images/hero/redwoods.webp', 'label' => 'Redwood canopy', 'credit' => 'https://unsplash.com/photos/tall-redwood-trees-reaching-towards-the-sky-FiqrJVEsr08'],
        ['src' => '/images/hero/jellyfish.webp', 'label' => 'Jellyfish', 'credit' => 'https://unsplash.com/photos/a-group-of-jellyfish-swimming-in-a-tank-rkWBwIxzYaQ'],
    ];
    $heroPhoto = $heroPhotos[0];
    [$query, $group] = searchCriteria($_GET);
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
    $search = searchSpecies($query, $group, $page);
    $entries = $search['entries'] ?? [];
    $total = $search['total'] ?? 0;
    if ($search && $entries) {
        $start = ($page - 1) * PAGE_SIZE + 1;
        $end = $start + count($entries) - 1;
        $resultText = 'Showing ' . number_format($start) . '–' . number_format($end) . ' of ' . number_format($total) . ' species';
    } elseif ($search) {
        $resultText = 'No species found.';
    } else {
        $resultText = 'Live species data is unavailable.';
    }
} elseif (preg_match('~^/species/[a-z0-9-]+-([1-9][0-9]{0,8})/?$~D', $path, $match)) {
    $id = (int) $match[1];
    $result = getTaxon($id);
    $taxon = $result[0] ?? null;
    if (($taxon['rank'] ?? null) === 'species') {
        $entry = speciesEntry($taxon);
        $canonical = speciesUrl($entry);
        if ($path !== $canonical) {
            header('Location: ' . $canonical, true, 301);
            return;
        }
        $wikiUrl = preg_replace('~^http://~i', 'https://', $taxon['wikipedia_url'] ?? '');
        $wikiUrl = httpsUrl($wikiUrl, ['en.wikipedia.org']);
        $article = wikipediaArticle($wikiUrl);
        $sections = $article['sections'] ?? [];
        if ($article['lead'] ?? []) {
            $intro = $article['lead'];
            $wiki = $article['url'];
        } elseif ($wikiUrl && !empty($taxon['wikipedia_summary'])) {
            $intro = [plainText($taxon['wikipedia_summary'])];
            $wiki = $wikiUrl;
        }
        if ($sections) {
            $wiki = $article['url'];
        }

        $entry['facts'] = [];
        foreach ($taxon['ancestors'] ?? [] as $ancestor) {
            if (in_array($ancestor['rank'], ['kingdom', 'phylum', 'class', 'order', 'family', 'genus'], true)) {
                $entry['facts'][ucfirst($ancestor['rank'])] = $ancestor['name'];
            }
        }
        $conservation = globalConservationStatus($taxon['conservation_statuses'] ?? []);
        if (isset($taxon['observations_count'])) {
            $entry['facts']['iNaturalist observations'] = number_format((int) $taxon['observations_count']);
        }
        $photos = speciesPhotos($entry, $taxon, GALLERY_SIZE);
    } elseif ($result === null) {
        http_response_code(503);
        $errorTitle = 'Species data is temporarily unavailable';
        $errorText = 'Try reloading the page in a moment.';
    }
}

if (!$isHome && !$entry && http_response_code() !== 503) {
    http_response_code(404);
}

$title = $isHome ? 'Life Encyclopedia' : ($entry['name'] ?? $errorTitle) . ' | Life Encyclopedia';
$description = $entry ? ($entry['summary'] ?: $entry['scientific']) : 'A searchable field guide to remarkable animals, plants, and fungi.';
$mainPhoto = $photos[0] ?? null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= escape($description) ?>">
  <title><?= escape($title) ?></title>
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon.png" media="(prefers-reduced-motion: reduce)">
  <link rel="icon" type="image/gif" sizes="32x32" href="/favicon.gif" media="(prefers-reduced-motion: no-preference)" data-animated-favicon>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;1,500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/style.css">
  <script src="/app.js" defer></script>
</head>
<body id="top"<?= $isHome ? ' class="home"' : '' ?>>
  <header class="site-header">
    <div class="wrap">
      <a class="brand" href="/"><span class="mark" aria-hidden="true">❧</span> Life Encyclopedia</a>
      <nav aria-label="Main navigation"><a href="/#species">Explore</a><a href="#about">About</a></nav>
    </div>
  </header>
  <main class="<?= $isHome ? 'home-main' : 'wrap' ?>">
    <?php if ($isHome): ?>
      <section class="hero" aria-labelledby="hero-title" data-hero-photos="<?= escape(json_encode($heroPhotos)) ?>">
        <div class="hero-slides" aria-hidden="true">
          <img class="hero-slide is-active" src="<?= escape($heroPhoto['src']) ?>" width="1920" height="1080" alt="" fetchpriority="high">
          <img class="hero-slide" width="1920" height="1080" alt="">
        </div>
        <div class="hero-frame wrap">
          <div class="hero-content">
            <p class="eyebrow">A field guide to life on Earth</p>
            <h1 id="hero-title">Explore the<br><em>living world.</em></h1>
            <p class="intro">Get to know the animals, plants, and fungi that share our planet.</p>
            <form class="search" role="search" action="/#species" method="get">
              <span aria-hidden="true">⌕</span>
              <input type="search" name="q" aria-label="Search species" autocomplete="off" placeholder="Search by common or scientific name" maxlength="100" value="<?= escape($query) ?>">
              <input type="hidden" name="group" value="<?= escape($group === 'All' ? '' : $group) ?>">
              <button>Search</button>
              <div class="search-suggestions" hidden>
                <p class="suggestion-status" role="status"></p>
                <ul id="species-suggestions" role="listbox" aria-label="Species suggestions"></ul>
              </div>
            </form>
          </div>
        </div>
        <div class="hero-meta wrap">
          <a class="caption" href="<?= escape($heroPhoto['credit']) ?>" target="_blank" rel="noopener"><?= escape($heroPhoto['label']) ?> · Unsplash</a>
          <div class="hero-controls" role="group" aria-label="Banner slideshow" hidden>
            <span class="hero-count" aria-hidden="true">1 / <?= count($heroPhotos) ?></span>
            <button type="button" data-hero-prev>Previous</button>
            <button type="button" data-hero-pause>Pause</button>
            <button type="button" data-hero-next>Next</button>
          </div>
        </div>
      </section>
      <section class="collection wrap" id="species" aria-labelledby="collection-title">
        <div class="section-head">
          <div><p class="eyebrow">Species library</p><h2 id="collection-title">Meet the species</h2></div>
          <nav class="filters" aria-label="Filter species">
            <?php foreach (['All', ...array_keys(GROUP_IDS)] as $category): ?>
              <a href="<?= escape(browseUrl($query, $category)) ?>#species" data-group="<?= escape($category) ?>"<?= $group === $category ? ' aria-current="true"' : '' ?>><?= escape($category === 'All' ? 'All species' : $category) ?></a>
            <?php endforeach; ?>
          </nav>
        </div>
        <p class="results" role="status"><?= escape($resultText) ?></p>
        <div class="grid" id="species-grid" data-total="<?= escape($total) ?>" data-start="<?= escape($start ?? 1) ?>">
          <?php foreach ($entries as $species): ?>
            <article class="card">
              <?php $photo = $species['photo']; ?>
              <figure class="species-photo"<?= !$photo ? ' data-photo-taxon="' . escape($species['id']) . '"' : '' ?>>
                <img alt="" loading="lazy"<?= $photo ? ' src="' . escape($photo['thumb']) . '"' : ' hidden' ?>>
                <span class="photo-placeholder" aria-hidden="true"<?= $photo ? ' hidden' : '' ?>></span>
                <figcaption<?= $photo ? '' : ' hidden' ?>>
                  <a class="photo-credit" href="<?= escape($photo['source'] ?? '') ?>" target="_blank" rel="noopener"><?= escape($photo['credit'] ?? '') ?></a>
                  <span class="photo-platform" hidden> on <a href="https://unsplash.com/?utm_source=life_encyclopedia&amp;utm_medium=referral" target="_blank" rel="noopener">Unsplash</a></span>
                </figcaption>
              </figure>
              <div class="card-body">
                <span class="tag <?= escape(strtolower($species['group'])) ?>"><?= escape($species['group']) ?></span>
                <h3><a class="species-link" href="<?= escape(speciesUrl($species)) ?>"><?= escape($species['name']) ?></a></h3>
                <p class="latin"><i><?= escape($species['scientific']) ?></i></p>
                <?php if ($species['summary']): ?><p class="summary"><?= escape($species['summary']) ?></p><?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if (!$entries): ?>
            <p class="empty"><?= $search ? 'Try another name or choose a different category.' : 'Retry to search iNaturalist again.' ?></p>
          <?php endif; ?>
        </div>
        <div class="page-loading" aria-hidden="true"><span class="page-spinner" hidden></span></div>
        <nav class="pagination" aria-label="Species pages">
          <?php if ($page > 1): ?><a href="<?= escape(browseUrl($query, $group, $page - 1)) ?>#species">Previous page</a><?php endif; ?>
          <?php if ($search && $entries && $page * PAGE_SIZE < $total): ?>
            <a class="action" data-more href="<?= escape(browseUrl($query, $group, $page + 1)) ?>#species" hidden>Next page</a>
            <noscript><a href="<?= escape(browseUrl($query, $group, $page + 1)) ?>#species">Next page</a></noscript>
          <?php elseif (!$search): ?>
            <a class="action" data-retry href="<?= escape(browseUrl($query, $group, $page)) ?>#species">Retry</a>
          <?php endif; ?>
        </nav>
      </section>
    <?php elseif ($entry): ?>
      <article class="species-detail">
        <a class="back" href="/#species">Explore species</a>
        <header class="detail-heading">
          <span class="tag <?= escape(strtolower($entry['group'])) ?>"><?= escape($entry['group']) ?></span>
          <h1><?= escape($entry['name']) ?></h1>
          <p class="latin"><i><?= escape($entry['scientific']) ?></i></p>
        </header>
        <div class="detail-layout">
          <div class="detail-story">
          <section class="species-media" aria-label="Species photos">
            <figure class="species-photo main-photo">
              <img alt="<?= escape($entry['name']) ?>"<?= $mainPhoto ? ' src="' . escape($mainPhoto['url']) . '"' : ' hidden' ?>>
              <span class="photo-placeholder" aria-hidden="true"<?= $mainPhoto ? ' hidden' : '' ?>></span>
              <figcaption aria-live="polite"<?= $mainPhoto ? '' : ' hidden' ?>>
                <a class="photo-credit" href="<?= escape($mainPhoto['source'] ?? '') ?>" target="_blank" rel="noopener"><?= escape($mainPhoto['credit'] ?? '') ?></a>
                <span class="photo-platform"<?= empty($mainPhoto['platform']) ? ' hidden' : '' ?>> on <a href="<?= escape($mainPhoto['platform'] ?? 'https://unsplash.com/?utm_source=life_encyclopedia&utm_medium=referral') ?>" target="_blank" rel="noopener">Unsplash</a></span>
              </figcaption>
            </figure>
            <?php if ($photos): ?>
              <div class="gallery">
                <div class="gallery-header">
                  <h2>Photo gallery</h2>
                  <div class="gallery-controls" hidden>
                    <button type="button" data-step="-1" aria-controls="species-thumbnails">Previous</button>
                    <button type="button" data-step="1" aria-controls="species-thumbnails">Next</button>
                  </div>
                </div>
                <div class="thumbnails" id="species-thumbnails">
                  <?php foreach ($photos as $index => $photo): ?>
                    <div class="thumbnail-item">
                      <a class="thumbnail" href="<?= escape($photo['url']) ?>" target="_blank" rel="noopener" aria-label="<?= escape($entry['name']) ?>, photo <?= $index + 1 ?>"
                         data-credit="<?= escape($photo['credit']) ?>" data-source="<?= escape($photo['source']) ?>"
                         data-platform="<?= escape($photo['platform'] ?? '') ?>"<?= $index === 0 ? ' aria-current="true"' : '' ?>>
                        <img loading="lazy" src="<?= escape($photo['thumb']) ?>" alt="">
                      </a>
                      <?php if (!empty($photo['platform'])): ?>
                        <span class="thumbnail-credit"><a href="<?= escape($photo['source']) ?>" target="_blank" rel="noopener"><?= escape($photo['credit']) ?></a> on <a href="<?= escape($photo['platform']) ?>" target="_blank" rel="noopener">Unsplash</a></span>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </section>
            <?php if ($intro || $sections): ?>
            <div class="species-article">
              <?php if ($sections): ?>
                <nav class="article-contents" aria-label="Article sections">
                  <?php if ($intro): ?><a href="#overview">Overview</a><?php endif; ?>
                  <?php foreach ($sections as $anchor => $section): ?>
                    <a href="#<?= escape($anchor) ?>"><?= escape($section['title']) ?></a>
                  <?php endforeach; ?>
                </nav>
              <?php endif; ?>
              <?php if ($intro): ?>
                <section aria-labelledby="overview">
                  <h2 id="overview">Overview</h2>
                  <?php foreach ($intro as $paragraph): ?><p><?= escape($paragraph) ?></p><?php endforeach; ?>
                </section>
              <?php endif; ?>
              <?php foreach ($sections as $anchor => $section): ?>
                <section aria-labelledby="<?= escape($anchor) ?>">
                  <h2 id="<?= escape($anchor) ?>"><?= escape($section['title']) ?></h2>
                  <?php foreach ($section['paragraphs'] as $paragraph): ?><p><?= escape($paragraph) ?></p><?php endforeach; ?>
                </section>
              <?php endforeach; ?>
              <?php if ($wiki): ?>
                <p class="article-source">Abridged from <a href="<?= escape($wiki) ?>" target="_blank" rel="noopener">Wikipedia contributors</a> under <a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener">CC BY-SA 4.0</a>.</p>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
          <aside class="species-facts" aria-labelledby="facts">
            <h2 id="facts">At a glance</h2>
            <?php if ($entry['facts'] || $conservation): ?>
              <dl>
                <?php if ($conservation): ?>
                  <dt>Global conservation status</dt>
                  <dd><?= escape($conservation['label']) ?> · <?php if ($conservation['url']): ?><a href="<?= escape($conservation['url']) ?>" target="_blank" rel="noopener">IUCN Red List</a><?php else: ?>IUCN Red List<?php endif; ?></dd>
                <?php endif; ?>
                <?php foreach ($entry['facts'] as $label => $value): ?>
                  <dt><?= escape($label) ?></dt><dd><?= escape($value) ?></dd>
                <?php endforeach; ?>
              </dl>
            <?php endif; ?>
            <a href="https://www.inaturalist.org/taxa/<?= escape($entry['id']) ?>" target="_blank" rel="noopener">View species on iNaturalist</a>
          </aside>
        </div>
      </article>
    <?php else: ?>
      <section class="error-page">
        <h1><?= escape($errorTitle) ?></h1>
        <p><?= escape($errorText) ?></p>
        <a href="/#species">Explore species</a>
      </section>
    <?php endif; ?>
  </main>
  <footer id="about">
    <div class="wrap"><span>Life Encyclopedia · Species data from <a href="https://www.inaturalist.org/" target="_blank" rel="noopener">iNaturalist</a></span><a href="#top">Back to top</a></div>
  </footer>
</body>
</html>
